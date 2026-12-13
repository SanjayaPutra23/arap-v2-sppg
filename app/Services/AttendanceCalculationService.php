<?php

namespace App\Services;

use App\Models\Peserta;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class AttendanceCalculationService
{
    /**
     * Default jam kerja standar jika jabatan belum memiliki setting khusus.
     */
    public const DEFAULT_JAM_DATANG = '08:00:00';

    public const DEFAULT_JAM_PULANG = '17:00:00';

    public const STATUS_HADIR = 'hadir';

    public const STATUS_TEPAT_WAKTU = 'tepat_waktu';

    public const STATUS_TERLAMBAT = 'terlambat';

    public const STATUS_PULANG_AWAL = 'pulang_awal';

    public const STATUS_TERLAMBAT_PULANG_AWAL = 'terlambat_pulang_awal';

    public const STATUS_IZIN = 'izin';

    public const STATUS_SAKIT = 'sakit';

    public const STATUS_ALPHA = 'alpha';

    /**
     * Seluruh status yang dianggap hadir tepat waktu (skor 1.00).
     *
     * @return list<string>
     */
    public static function onTimeStatuses(): array
    {
        return [self::STATUS_HADIR, self::STATUS_TEPAT_WAKTU];
    }

    /**
     * Poin presensi SPPG Kalisapu.
     */
    public const SCORE_TEPAT_WAKTU = 1.00;

    public const SCORE_TERLAMBAT_PULANG_AWAL = 0.80;

    public const SCORE_ALPHA = 0.00;

    /**
     * Menentukan jam kerja (datang & pulang) per jabatan/divisi dari tabel settings.
     *
     * @param  Peserta  $peserta  Data profil peserta
     * @return array{jam_datang: string, jam_pulang: string, key_used: string}
     */
    public function resolveWorkingHours(Peserta $peserta): array
    {
        $rawJabatan = strtolower(trim((string) $peserta->jabatan));

        // Normalisasi alias penamaan (contoh: 'scurity' di tabel pesertas -> 'security' di tabel settings)
        $normalizedKey = match ($rawJabatan) {
            'scurity' => 'security',
            default => str_replace([' ', '-'], '_', $rawJabatan),
        };

        // 1. Coba baca setting berdasarkan key jabatan ternormalisasi
        $jamDatang = Setting::getValue("jam_datang_{$normalizedKey}");
        $jamPulang = Setting::getValue("jam_pulang_{$normalizedKey}");

        // 2. Jika tidak ditemukan dan peserta adalah officer, coba key officer
        if (($jamDatang === null || $jamPulang === null) && $peserta->isOfficer()) {
            $jamDatang = Setting::getValue('jam_datang_officer') ?? $jamDatang;
            $jamPulang = Setting::getValue('jam_pulang_officer') ?? $jamPulang;
            $normalizedKey = 'officer';
        }

        // 3. Fallback jika masih belum ditemukan
        return [
            'jam_datang' => $jamDatang ?? self::DEFAULT_JAM_DATANG,
            'jam_pulang' => $jamPulang ?? self::DEFAULT_JAM_PULANG,
            'key_used' => $normalizedKey,
        ];
    }

    /**
     * Deteksi apakah jadwal jam kerja melintasi tengah malam (contoh: 19:00-03:00 atau 23:00-07:00).
     */
    public function isOvernightShift(string $jamDatang, string $jamPulang): bool
    {
        $datang = Carbon::parse("2000-01-01 {$jamDatang}", 'Asia/Jakarta');
        $pulang = Carbon::parse("2000-01-01 {$jamPulang}", 'Asia/Jakarta');

        return $pulang->lt($datang);
    }

    /**
     * Menentukan jendela waktu log presensi (shift window) untuk tanggal shift D.
     *
     * - Shift normal (jam_pulang >= jam_datang): D 00:00:00 s.d. D 23:59:59.
     * - Shift lintas tengah malam (jam_pulang < jam_datang): D {midpoint} s.d. (D+1) {midpoint - 1 detik},
     *   di mana midpoint adalah titik tengah jeda istirahat antara jam_pulang dan jam_datang.
     *
     * @return array{start: Carbon, end: Carbon, is_overnight: bool}
     */
    public function resolveShiftWindow(string $dateStr, string $jamDatang, string $jamPulang): array
    {
        $baseDate = Carbon::parse($dateStr, 'Asia/Jakarta')->startOfDay();

        if (! $this->isOvernightShift($jamDatang, $jamPulang)) {
            return [
                'start' => $baseDate->copy()->startOfDay(),
                'end' => $baseDate->copy()->endOfDay(),
                'is_overnight' => false,
            ];
        }

        $pulangRef = Carbon::parse("2000-01-01 {$jamPulang}", 'Asia/Jakarta');
        $datangRef = Carbon::parse("2000-01-01 {$jamDatang}", 'Asia/Jakarta');

        $pulangSeconds = ($pulangRef->hour * 3600) + ($pulangRef->minute * 60) + $pulangRef->second;
        $datangSeconds = ($datangRef->hour * 3600) + ($datangRef->minute * 60) + $datangRef->second;
        $midpointSeconds = intdiv($pulangSeconds + $datangSeconds, 2);

        $windowStart = $baseDate->copy()->addSeconds($midpointSeconds);
        $windowEnd = $windowStart->copy()->addDay()->subSecond();

        return [
            'start' => $windowStart,
            'end' => $windowEnd,
            'is_overnight' => true,
        ];
    }

    /**
     * Evaluasi status kehadiran dan skor poin harian sesuai aturan bisnis SPPG Kalisapu.
     *
     * @param  Peserta  $peserta  Data peserta
     * @param  CarbonInterface|string  $checkInAt  Waktu check-in
     * @param  CarbonInterface|string|null  $checkOutAt  Waktu check-out (null jika baru check-in)
     * @param  array{jam_datang: string, jam_pulang: string}|null  $workingHours  Jam kerja yang telah di-resolve (opsional)
     * @param  string|null  $shiftDate  Tanggal referensi shift Y-m-d (opsional, default tanggal dari checkInAt)
     * @return array{
     *     status: string,
     *     score: float,
     *     jam_datang: string,
     *     jam_pulang: string,
     *     is_late: bool,
     *     is_early_leave: bool
     * }
     */
    public function evaluateAttendance(
        Peserta $peserta,
        CarbonInterface|string $checkInAt,
        CarbonInterface|string|null $checkOutAt = null,
        ?array $workingHours = null,
        ?string $shiftDate = null
    ): array {
        $hours = $workingHours ?? $this->resolveWorkingHours($peserta);
        $jamDatangStr = $hours['jam_datang'];
        $jamPulangStr = $hours['jam_pulang'];

        $checkIn = $checkInAt instanceof CarbonInterface
            ? $checkInAt->copy()->setTimezone('Asia/Jakarta')
            : Carbon::parse($checkInAt, 'Asia/Jakarta');

        $checkOut = $checkOutAt !== null
            ? ($checkOutAt instanceof CarbonInterface
                ? $checkOutAt->copy()->setTimezone('Asia/Jakarta')
                : Carbon::parse($checkOutAt, 'Asia/Jakarta'))
            : null;

        $dateStr = $shiftDate ?? $checkIn->format('Y-m-d');

        // Susun threshold waktu referensi berdasarkan tanggal shift D
        $thresholdDatang = Carbon::parse("{$dateStr} {$jamDatangStr}", 'Asia/Jakarta');

        // Deteksi apakah jam kerja shift melintasi tengah malam (misal 19:00 s.d 03:00 atau 23:00 s.d 07:00)
        $crossesMidnight = $this->isOvernightShift($jamDatangStr, $jamPulangStr);
        $thresholdPulang = Carbon::parse("{$dateStr} {$jamPulangStr}", 'Asia/Jakarta');
        if ($crossesMidnight) {
            $thresholdPulang->addDay();
        }

        // Cek keterlambatan datang
        $isLate = $checkIn->gt($thresholdDatang);

        // Jika baru Check-in saja (belum Check-out):
        if ($checkOut === null) {
            $status = $isLate ? 'terlambat' : 'hadir';
            // Nilai sementara check-in baru tap 1x adalah 0.80
            $score = self::SCORE_TERLAMBAT_PULANG_AWAL;

            return [
                'status' => $status,
                'score' => $score,
                'jam_datang' => $jamDatangStr,
                'jam_pulang' => $jamPulangStr,
                'is_late' => $isLate,
                'is_early_leave' => false,
            ];
        }

        // Jika sudah Check-out (in + out lengkap):
        $isEarlyLeave = $checkOut->lt($thresholdPulang);

        if ($isLate) {
            $status = 'terlambat';
            $score = self::SCORE_TERLAMBAT_PULANG_AWAL;
        } elseif ($isEarlyLeave) {
            $status = 'pulang_awal';
            $score = self::SCORE_TERLAMBAT_PULANG_AWAL;
        } else {
            // Check-in <= jam_datang DAN Check-out >= jam_pulang -> Hadir Tepat Waktu (1.00)
            $status = 'hadir';
            $score = self::SCORE_TEPAT_WAKTU;
        }

        return [
            'status' => $status,
            'score' => $score,
            'jam_datang' => $jamDatangStr,
            'jam_pulang' => $jamPulangStr,
            'is_late' => $isLate,
            'is_early_leave' => $isEarlyLeave,
        ];
    }

    /**
     * Mengambil rentang tanggal periode bulanan operasional SPPG:
     * Tanggal 20 bulan sebelumnya (M-1) s.d. tanggal 19 bulan berjalan (M).
     *
     * @param  int  $year  Tahun periode (misal 2026)
     * @param  int  $month  Bulan periode (1 - 12)
     * @return array{start: Carbon, end: Carbon}
     */
    public function getMonthlyPeriodRange(int $year, int $month): array
    {
        $currentMonthBase = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');

        $start = $currentMonthBase->copy()->subMonth()->setDay(20)->startOfDay();
        $end = $currentMonthBase->copy()->setDay(19)->endOfDay();

        return [
            'start' => $start,
            'end' => $end,
        ];
    }

    /**
     * Mengambil rentang tanggal periode mingguan operasional SPPG:
     * Hari Senin s.d. hari Minggu (WIB).
     *
     * @param  string|null  $referenceDate  Tanggal acuan (Y-m-d), default hari ini
     * @return array{start: Carbon, end: Carbon, label: string}
     */
    public function getWeeklyPeriodRange(?string $referenceDate = null): array
    {
        $date = $referenceDate
            ? Carbon::parse($referenceDate, 'Asia/Jakarta')
            : Carbon::now('Asia/Jakarta');

        $start = $date->copy()->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
        $end = $date->copy()->endOfWeek(CarbonInterface::SUNDAY)->endOfDay();
        $label = $start->translatedFormat('d M Y').' - '.$end->translatedFormat('d M Y');

        return [
            'start' => $start,
            'end' => $end,
            'label' => $label,
        ];
    }
}
