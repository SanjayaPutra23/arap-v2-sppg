<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\AttendanceCalculationService;
use App\Services\AttendanceRecapService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class UserRecapController extends Controller
{
    public function __construct(
        protected AttendanceRecapService $recapService,
        protected AttendanceCalculationService $calculationService
    ) {}

    /**
     * Tampilkan halaman Rekapitulasi Kehadiran Saya (Harian) & Rekap Divisi Saya.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $peserta = $user?->peserta;

        $filter = $this->resolvePeriodFilter($request);
        $mode = $filter['mode'];
        $date = $filter['date'];
        $year = $filter['year'];
        $month = $filter['month'];

        $activeTab = (string) $request->input('tab', 'personal');
        if (! in_array($activeTab, ['personal', 'divisi'], true)) {
            $activeTab = 'personal';
        }

        $prevMonthCarbon = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta')->subMonth();
        $nextMonthCarbon = Carbon::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta')->addMonth();
        $prevWeekDate = Carbon::parse($date, 'Asia/Jakarta')->subWeek()->toDateString();
        $nextWeekDate = Carbon::parse($date, 'Asia/Jakarta')->addWeek()->toDateString();

        if (! $peserta) {
            return view('rekap-saya.index', [
                'peserta' => null,
                'divisionLabel' => null,
                'workingHours' => null,
                'personalRecord' => null,
                'divisionRecap' => null,
                'holidaysInPeriod' => [],
                'mode' => $mode,
                'date' => $date,
                'year' => $year,
                'month' => $month,
                'activeTab' => $activeTab,
                'prevMonth' => ['year' => $prevMonthCarbon->year, 'month' => $prevMonthCarbon->month],
                'nextMonth' => ['year' => $nextMonthCarbon->year, 'month' => $nextMonthCarbon->month],
                'prevWeekDate' => $prevWeekDate,
                'nextWeekDate' => $nextWeekDate,
            ]);
        }

        $workingHours = $this->calculationService->resolveWorkingHours($peserta);

        // Kunci divisi murni dari profil peserta di database (abaikan query param jabatan/divisi dari request)
        $rawDivisi = trim((string) ($peserta->jabatan ?? ''));
        $hasValidDivision = $rawDivisi !== '' && strtolower($rawDivisi) !== 'all';
        $divisionLabel = $this->formatDivisionLabel($rawDivisi);

        if ($hasValidDivision) {
            $divisionRecap = $this->recapService->generateRecap(
                $year,
                $month,
                $rawDivisi,
                null,
                $mode,
                $date
            );

            $personalRecord = collect($divisionRecap['records'])->firstWhere('peserta.id', $peserta->id);

            // Fallback aman apabila peserta yang login berstatus nonaktif sehingga tidak masuk daftar aktif divisi
            if ($personalRecord === null) {
                $personalRecap = $this->recapService->getRecapForPeserta($peserta, $year, $month, $mode, $date);
                $personalRecord = $personalRecap['record'];
            }
        } else {
            // Cegah kebocoran seluruh divisi apabila kolom jabatan peserta kosong atau bernilai 'all'
            $personalRecap = $this->recapService->getRecapForPeserta($peserta, $year, $month, $mode, $date);
            $personalRecord = $personalRecap['record'];
            $divisionRecap = [
                'period' => $personalRecap['period'],
                'dates' => $personalRecap['dates'],
                'records' => $personalRecord ? [$personalRecord] : [],
                'summary' => $personalRecap['summary'],
            ];
        }

        $holidaysInPeriod = collect($divisionRecap['dates'])
            ->where('is_libur', true)
            ->values()
            ->all();

        return view('rekap-saya.index', [
            'peserta' => $peserta,
            'divisionLabel' => $divisionLabel,
            'workingHours' => $workingHours,
            'personalRecord' => $personalRecord,
            'divisionRecap' => $divisionRecap,
            'holidaysInPeriod' => $holidaysInPeriod,
            'mode' => $mode,
            'date' => $date,
            'year' => $year,
            'month' => $month,
            'activeTab' => $activeTab,
            'prevMonth' => ['year' => $prevMonthCarbon->year, 'month' => $prevMonthCarbon->month],
            'nextMonth' => ['year' => $nextMonthCarbon->year, 'month' => $nextMonthCarbon->month],
            'prevWeekDate' => $prevWeekDate,
            'nextWeekDate' => $nextWeekDate,
        ]);
    }

    /**
     * Unduh PDF rincian kehadiran harian pribadi milik user yang sedang login (anti-IDOR).
     */
    public function exportPdf(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $peserta = $user?->peserta;

        if (! $peserta) {
            return redirect()->route('rekap-saya.index')
                ->with('error', 'Akun Anda belum tertaut ke data profil Relawan / Officer SPPG sehingga PDF rekap pribadi belum dapat diunduh.');
        }

        $filter = $this->resolvePeriodFilter($request);
        $mode = $filter['mode'];
        $date = $filter['date'];
        $year = $filter['year'];
        $month = $filter['month'];

        $personalRecap = $this->recapService->getRecapForPeserta(
            $peserta,
            $year,
            $month,
            $mode,
            $date
        );
        $pesertaRecord = $personalRecap['record'];

        if (! $pesertaRecord) {
            return redirect()->route('rekap-saya.index')
                ->with('error', 'Data rekapitulasi kehadiran tidak ditemukan untuk periode ini.');
        }

        $identifier = $peserta->nik
            ? preg_replace('/[^A-Za-z0-9_-]/', '', $peserta->nik)
            : Str::slug($peserta->name);

        $periodSuffix = $mode === 'mingguan'
            ? 'Mingguan_'.$personalRecap['period']['start']->format('Ymd').'_'.$personalRecap['period']['end']->format('Ymd')
            : $year.'_'.str_pad((string) $month, 2, '0', STR_PAD_LEFT);

        $fileName = "Rekap_Presensi_Saya_{$identifier}_{$periodSuffix}.pdf";

        $pdf = Pdf::loadView('admin.rekap.individual-pdf', [
            'peserta' => $peserta,
            'record' => $pesertaRecord,
            'recap' => $personalRecap,
            'mode' => $mode,
            'printedAt' => Carbon::now('Asia/Jakarta'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download($fileName);
    }

    /**
     * Normalisasi parameter filter periode (bulanan 20-19 atau mingguan Senin-Minggu).
     *
     * @return array{mode: string, date: string, year: int, month: int}
     */
    private function resolvePeriodFilter(Request $request): array
    {
        $now = Carbon::now('Asia/Jakarta');

        $defaultMode = (string) Setting::getValue('relawan_recap_period_mode', 'bulanan');
        if (! in_array($defaultMode, ['bulanan', 'mingguan'], true)) {
            $defaultMode = 'bulanan';
        }

        $mode = (string) $request->input('mode', $defaultMode);
        if (! in_array($mode, ['bulanan', 'mingguan'], true)) {
            $mode = 'bulanan';
        }

        $date = $this->resolveSafeReferenceDate($request->input('date'), $now);

        $year = (int) $request->input('year', $now->year);
        if ($year < 2000 || $year > 2100) {
            $year = $now->year;
        }

        $month = (int) $request->input('month', $now->month);
        if ($month < 1 || $month > 12) {
            $month = $now->month;
        }

        if ($mode === 'mingguan' && $request->filled('date')) {
            $parsedDate = Carbon::parse($date, 'Asia/Jakarta');
            $year = $parsedDate->year;
            $month = $parsedDate->month;
        }

        return [
            'mode' => $mode,
            'date' => $date,
            'year' => $year,
            'month' => $month,
        ];
    }

    /**
     * Validasi string tanggal acuan agar input tidak valid tidak memicu exception 500.
     */
    private function resolveSafeReferenceDate(mixed $rawDate, Carbon $fallback): string
    {
        if (! is_string($rawDate) || trim($rawDate) === '') {
            return $fallback->toDateString();
        }

        try {
            return Carbon::parse($rawDate, 'Asia/Jakarta')->toDateString();
        } catch (Throwable) {
            return $fallback->toDateString();
        }
    }

    /**
     * Normalisasi label tampilan nama divisi (termasuk alias legacy 'scurity' -> 'Security').
     */
    private function formatDivisionLabel(string $rawJabatan): string
    {
        $normalized = strtolower(trim($rawJabatan));

        if ($normalized === '' || $normalized === 'all') {
            return 'Belum Ditentukan';
        }

        return match ($normalized) {
            'scurity', 'security' => 'Security',
            'officer' => 'Officer',
            default => ucwords($normalized),
        };
    }
}
