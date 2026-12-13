<?php

namespace Tests\Feature;

use App\Models\Libur;
use App\Models\PermohonanIzin;
use App\Models\Peserta;
use App\Models\Pool;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AttendanceRecapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRecapAndExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $relawanUser;

    protected User $staffUser;

    protected Peserta $pesertaOfficer;

    protected Peserta $pesertaRelawan;

    protected function setUp(): void
    {
        parent::setUp();

        $roleUser = Role::create(['name' => 'User']);
        $roleOfficer = Role::create(['name' => 'Officer']);

        // Settings jam kerja
        Setting::create(['name' => 'jam_datang_officer', 'value' => '08:00:00']);
        Setting::create(['name' => 'jam_pulang_officer', 'value' => '17:00:00']);
        Setting::create(['name' => 'jam_datang_persiapan', 'value' => '08:00:00']);
        Setting::create(['name' => 'jam_pulang_persiapan', 'value' => '17:00:00']);

        $this->pesertaOfficer = Peserta::create([
            'name' => 'Kapten Aslap',
            'nik' => '9999000000000001',
            'uid' => 8888,
            'jabatan' => 'Officer',
            'type' => 'officer',
        ]);

        $this->pesertaRelawan = Peserta::create([
            'name' => 'Relawan Dapur Soni',
            'nik' => '9999000000000002',
            'uid' => 8889,
            'jabatan' => 'Persiapan',
            'type' => 'relawan',
        ]);

        $this->relawanUser = User::factory()->create([
            'peserta_id' => $this->pesertaRelawan->id,
            'email' => 'soni@arap.local',
        ]);
        $this->relawanUser->roles()->attach($roleUser);

        $this->staffUser = User::factory()->create([
            'peserta_id' => $this->pesertaOfficer->id,
            'email' => 'aslap@arap.local',
        ]);
        $this->staffUser->roles()->attach($roleOfficer);
    }

    public function test_recap_service_accurately_combines_pools_izin_and_libur_for_period_20_to_19(): void
    {
        // Periode berjalan: Bulan November 2026 (20 Oktober 2026 s.d. 19 November 2026)
        $year = 2026;
        $month = 11;

        // 1. Hari Libur Nasional pada 24 Oktober 2026
        Libur::create([
            'tanggal' => '2026-10-24',
            'ket' => 'Hari Libur Nasional Contoh',
        ]);

        // 2. Presensi Mesin Pools untuk Officer pada 2026-10-21: Tepat Waktu (Skor 1.00)
        Pool::create([
            'iduser' => 8888,
            'date' => '2026-10-21',
            'time' => '07:50:00',
        ]);
        Pool::create([
            'iduser' => 8888,
            'date' => '2026-10-21',
            'time' => '17:05:00',
        ]);

        // 3. Presensi Historis Pools Mesin untuk Officer pada 2026-10-22:
        // Check-in 07:45 (Tepat waktu) & Check-out 17:15 -> Skor 1.00
        Pool::create([
            'iduser' => 8888,
            'date' => '2026-10-22',
            'time' => '07:45:00',
        ]);
        Pool::create([
            'iduser' => 8888,
            'date' => '2026-10-22',
            'time' => '17:15:00',
        ]);

        // 4. Presensi Historis Pools Mesin untuk Officer pada 2026-10-23:
        // Check-in 08:30 (Terlambat) -> Skor 0.80
        Pool::create([
            'iduser' => 8888,
            'date' => '2026-10-23',
            'time' => '08:30:00',
        ]);

        // 5. Permohonan Izin Disetujui untuk Officer pada 2026-10-26 s.d. 2026-10-27 (2 hari)
        PermohonanIzin::create([
            'user_id' => $this->staffUser->id,
            'peserta_id' => $this->pesertaOfficer->id,
            'jenis' => 'izin',
            'tgl_mulai' => '2026-10-26',
            'tgl_selesai' => '2026-10-27',
            'alasan' => 'Pelatihan Dinas',
            'status' => 'disetujui',
        ]);

        // Jalankan Engine Rekapitulasi
        $service = app(AttendanceRecapService::class);
        $recap = $service->generateRecap($year, $month, 'officer');

        $this->assertEquals(2026, $recap['period']['year']);
        $this->assertEquals(11, $recap['period']['month']);
        $this->assertEquals('2026-10-20', $recap['period']['start']->toDateString());
        $this->assertEquals('2026-11-19', $recap['period']['end']->toDateString());

        $officerRecord = collect($recap['records'])->firstWhere('peserta.id', $this->pesertaOfficer->id);
        $this->assertNotNull($officerRecord);

        // Hadir Tepat Waktu = 2 (Pools 21 Okt & Pools 22 Okt)
        $this->assertEquals(2, $officerRecord['hadir_tepat_waktu']);

        // Hadir Terlambat/Early = 1 (Pools 23 Okt)
        $this->assertEquals(1, $officerRecord['hadir_terlambat_early']);

        // Izin = 2 (26 & 27 Okt)
        $this->assertEquals(2, $officerRecord['izin']);

        // Total Poin = (2 * 1.0) + (1 * 0.8) = 2.80
        $this->assertEquals(2.80, $officerRecord['total_points']);

        // Komposisi sumber mesin
        $this->assertEquals(3, $officerRecord['sources']['fingerprint']);
    }

    public function test_non_staff_gets_403_on_recap_and_export_routes(): void
    {
        $this->actingAs($this->relawanUser)->get('/admin/rekap')->assertForbidden();
        $this->actingAs($this->relawanUser)->get('/admin/rekap/export/excel')->assertForbidden();
        $this->actingAs($this->relawanUser)->get('/admin/rekap/export/pdf')->assertForbidden();
        $this->actingAs($this->relawanUser)->get("/admin/rekap/{$this->pesertaRelawan->id}")->assertForbidden();
    }

    public function test_staff_can_view_recap_page(): void
    {
        $response = $this->actingAs($this->staffUser)->get('/admin/rekap?year=2026&month=11');

        $response->assertOk();
        $response->assertViewIs('admin.rekap.index');
        $response->assertSee('Rekapitulasi Kehadiran Gabungan');
        $response->assertSee('Kapten Aslap');
        $response->assertSee('Relawan Dapur Soni');
    }

    public function test_staff_can_view_single_peserta_daily_breakdown(): void
    {
        $response = $this->actingAs($this->staffUser)->get("/admin/rekap/{$this->pesertaOfficer->id}?year=2026&month=11");

        $response->assertOk();
        $response->assertViewIs('admin.rekap.show');
        $response->assertSee('Rincian Kehadiran: Kapten Aslap');
        $response->assertSee('Total Poin Terkumpul');
    }

    public function test_staff_can_export_excel(): void
    {
        $response = $this->actingAs($this->staffUser)->get('/admin/rekap/export/excel?year=2026&month=11');

        $response->assertOk();
        // Memastikan header download excel valid
        $this->assertTrue(
            str_contains($response->headers->get('content-type'), 'spreadsheet') ||
            str_contains($response->headers->get('content-type'), 'octet-stream') ||
            str_contains($response->headers->get('content-disposition'), 'Rekap_Presensi_SPPG_2026_11.xlsx')
        );
    }

    public function test_staff_can_export_pdf(): void
    {
        $response = $this->actingAs($this->staffUser)->get('/admin/rekap/export/pdf?year=2026&month=11');

        $response->assertOk();
        $this->assertEquals('application/pdf', $response->headers->get('content-type'));
        // Verifikasi magic byte PDF (%PDF)
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_overnight_persiapan_shift_pairs_checkin_and_checkout_without_inversion_in_monthly_mode(): void
    {
        // Konfigurasi jam kerja aktual Divisi Persiapan: Masuk 19:00:00, Pulang 03:00:00 (lintas tengah malam)
        Setting::updateOrCreate(['name' => 'jam_datang_persiapan'], ['value' => '19:00:00']);
        Setting::updateOrCreate(['name' => 'jam_pulang_persiapan'], ['value' => '03:00:00']);
        Setting::clearRuntimeCache();

        // Tap pulang sisa shift 19 Okt (sebelum periode 20 Okt - 19 Nov) pada 2026-10-20 03:01:00
        // Tidak boleh bocor menjadi Jam Masuk tanggal 20 Okt
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-10-20',
            'time' => '03:01:00',
        ]);

        // Hari D (2026-11-10): tap masuk 18:55:00 (D), tap pulang 03:05:00 (D+1) -> Tepat Waktu (1.00)
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-10',
            'time' => '18:55:00',
        ]);
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-11',
            'time' => '03:05:00',
        ]);

        // Hari D+1 (2026-11-11): malamnya tap masuk lagi 19:02:00 (D+1) dan pulang 03:00:00 (D+2) -> Terlambat (0.80)
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-11',
            'time' => '19:02:00',
        ]);
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-12',
            'time' => '03:00:00',
        ]);

        // Hari terakhir periode bulanan (tgl 19, 2026-11-19): masuk 18:50:00, pulang di luar batas tanggal periode (2026-11-20 03:04:00)
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-19',
            'time' => '18:50:00',
        ]);
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-20',
            'time' => '03:04:00',
        ]);

        $service = app(AttendanceRecapService::class);
        $recap = $service->generateRecap(2026, 11, 'persiapan', null, 'bulanan');

        $record = collect($recap['records'])->firstWhere('peserta.id', $this->pesertaRelawan->id);
        $this->assertNotNull($record);

        // 20 Okt tidak boleh mengambil tap pulang 03:01:00 milik shift 19 Okt
        $this->assertSame('alpha', $record['daily']['2026-10-20']['status']);
        $this->assertSame('-', $record['daily']['2026-10-20']['check_in']);
        $this->assertSame('-', $record['daily']['2026-10-20']['check_out']);

        // Verifikasi Hari D (2026-11-10): TIDAK terbalik (masuk 18:55:00, pulang 03:05:00, skor 1.00)
        $dayD = $record['daily']['2026-11-10'];
        $this->assertSame('18:55:00', $dayD['check_in']);
        $this->assertSame('03:05:00', $dayD['check_out']);
        $this->assertTrue($dayD['check_out_next_day']);
        $this->assertSame('hadir', $dayD['status']);
        $this->assertSame(1.0, $dayD['score']);

        // Verifikasi Hari D+1 (2026-11-11): TIDAK terbalik (masuk 19:02:00, pulang 03:00:00, skor 0.80)
        $dayDPlus1 = $record['daily']['2026-11-11'];
        $this->assertSame('19:02:00', $dayDPlus1['check_in']);
        $this->assertSame('03:00:00', $dayDPlus1['check_out']);
        $this->assertTrue($dayDPlus1['check_out_next_day']);
        $this->assertSame('terlambat', $dayDPlus1['status']);
        $this->assertSame(0.8, $dayDPlus1['score']);

        // 12 Nov tidak ada shift malam baru -> Alpha (03:00:00 sudah dipasangkan ke 11 Nov)
        $this->assertSame('alpha', $record['daily']['2026-11-12']['status']);
        $this->assertSame('-', $record['daily']['2026-11-12']['check_in']);

        // Verifikasi tanggal terakhir periode (19 Nov): berhasil mengambil jam pulang 20 Nov 03:04:00 berkat buffer D+1
        $lastDay = $record['daily']['2026-11-19'];
        $this->assertSame('18:50:00', $lastDay['check_in']);
        $this->assertSame('03:04:00', $lastDay['check_out']);
        $this->assertTrue($lastDay['check_out_next_day']);
        $this->assertSame('hadir', $lastDay['status']);
        $this->assertSame(1.0, $lastDay['score']);

        // Verifikasi ringkasan poin peserta: 2 Tepat Waktu (2.00) + 1 Terlambat (0.80) = 2.80
        $this->assertSame(2, $record['hadir_tepat_waktu']);
        $this->assertSame(1, $record['hadir_terlambat_early']);
        $this->assertSame(3, $record['total_hadir']);
        $this->assertSame(2.8, $record['total_points']);

        // Verifikasi rendering tampilan Detail Harian (/admin/rekap/{peserta}) urutan kolom Masuk lalu Pulang tanpa indikator (+1)
        $showResponse = $this->actingAs($this->staffUser)
            ->get("/admin/rekap/{$this->pesertaRelawan->id}?mode=bulanan&year=2026&month=11");

        $showResponse->assertOk();
        $showResponse->assertSeeInOrder(['Jam Masuk (IN)', 'Jam Pulang (OUT)']);
        $showResponse->assertSeeInOrder(['18:55:00', '03:05:00']);
        $showResponse->assertSeeInOrder(['19:02:00', '03:00:00']);
        $showResponse->assertSeeInOrder(['18:50:00', '03:04:00']);
        $showResponse->assertDontSee('(+1)');
    }

    public function test_overnight_persiapan_shift_pairs_accurately_in_weekly_mode_including_sunday_boundary(): void
    {
        Setting::updateOrCreate(['name' => 'jam_datang_persiapan'], ['value' => '19:00:00']);
        Setting::updateOrCreate(['name' => 'jam_pulang_persiapan'], ['value' => '03:00:00']);
        Setting::clearRuntimeCache();

        // Minggu berjalan: Senin 2026-11-09 s.d. Minggu 2026-11-15
        // Tap pulang shift Minggu sebelumnya (2026-11-08) pada Senin 2026-11-09 03:02:00
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-09',
            'time' => '03:02:00',
        ]);

        // Senin 2026-11-09: masuk 18:55:00, pulang Selasa 2026-11-10 03:05:00 -> Tepat Waktu (1.00)
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-09',
            'time' => '18:55:00',
        ]);
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-10',
            'time' => '03:05:00',
        ]);

        // Selasa 2026-11-10: hanya tap masuk 1x pukul 18:58:00 (tanpa tap pulang) -> Terlambat/Awal (0.80)
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-10',
            'time' => '18:58:00',
        ]);

        // Minggu 2026-11-15 (hari terakhir periode mingguan): masuk 18:48:00, pulang Senin 2026-11-16 03:03:00 -> Tepat Waktu (1.00)
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-15',
            'time' => '18:48:00',
        ]);
        Pool::create([
            'iduser' => 8889,
            'date' => '2026-11-16',
            'time' => '03:03:00',
        ]);

        $service = app(AttendanceRecapService::class);
        $recap = $service->generateRecap(2026, 11, 'persiapan', null, 'mingguan', '2026-11-11');

        $this->assertSame('2026-11-09', $recap['period']['start']->toDateString());
        $this->assertSame('2026-11-15', $recap['period']['end']->toDateString());

        $record = collect($recap['records'])->firstWhere('peserta.id', $this->pesertaRelawan->id);
        $this->assertNotNull($record);

        // Senin 09 Nov: masuk 18:55:00, pulang 03:05:00 (BUKAN 03:02:00 / 18:55:00!)
        $this->assertSame('18:55:00', $record['daily']['2026-11-09']['check_in']);
        $this->assertSame('03:05:00', $record['daily']['2026-11-09']['check_out']);
        $this->assertSame(1.0, $record['daily']['2026-11-09']['score']);

        // Selasa 10 Nov: hanya tap 1x -> skor 0.80 dan masuk kategori Terlambat/Awal
        $this->assertSame('18:58:00', $record['daily']['2026-11-10']['check_in']);
        $this->assertSame('-', $record['daily']['2026-11-10']['check_out']);
        $this->assertSame(0.8, $record['daily']['2026-11-10']['score']);

        // Minggu 15 Nov (batas akhir minggu): tetap mendapatkan jam pulang Senin 16 Nov 03:03:00
        $this->assertSame('18:48:00', $record['daily']['2026-11-15']['check_in']);
        $this->assertSame('03:03:00', $record['daily']['2026-11-15']['check_out']);
        $this->assertSame(1.0, $record['daily']['2026-11-15']['score']);

        $this->assertSame(2, $record['hadir_tepat_waktu']);
        $this->assertSame(1, $record['hadir_terlambat_early']);
        $this->assertSame(2.8, $record['total_points']);

        $showResponse = $this->actingAs($this->staffUser)
            ->get("/admin/rekap/{$this->pesertaRelawan->id}?mode=mingguan&date=2026-11-11");

        $showResponse->assertOk();
        $showResponse->assertSeeInOrder(['18:55:00', '03:05:00']);
        $showResponse->assertSeeInOrder(['18:48:00', '03:03:00']);
        $showResponse->assertDontSee('(+1)');
    }

    public function test_overnight_pengolahan_shift_23_to_07_pairs_without_inversion_and_preserves_normal_shifts(): void
    {
        Setting::updateOrCreate(['name' => 'jam_datang_pengolahan'], ['value' => '23:00:00']);
        Setting::updateOrCreate(['name' => 'jam_pulang_pengolahan'], ['value' => '07:00:00']);
        Setting::clearRuntimeCache();

        $pesertaPengolahan = Peserta::create([
            'name' => 'Relawan Pengolahan Budi',
            'nik' => '9999000000000003',
            'uid' => 8890,
            'jabatan' => 'Pengolahan',
            'type' => 'relawan',
        ]);

        // Shift Pengolahan 10 Nov: masuk 22:50:00 (10 Nov), pulang 07:05:00 (11 Nov) -> Tepat Waktu (1.00)
        Pool::create(['iduser' => 8890, 'date' => '2026-11-10', 'time' => '22:50:00']);
        Pool::create(['iduser' => 8890, 'date' => '2026-11-11', 'time' => '07:05:00']);

        // Shift Pengolahan 11 Nov: masuk 22:55:00 (11 Nov), pulang 06:50:00 (12 Nov, pulang awal < 07:00) -> 0.80
        Pool::create(['iduser' => 8890, 'date' => '2026-11-11', 'time' => '22:55:00']);
        Pool::create(['iduser' => 8890, 'date' => '2026-11-12', 'time' => '06:50:00']);

        // Shift Normal Officer 11 Nov (08:00 - 17:00): masuk 07:52:00, pulang 17:04:00 -> Tepat Waktu (1.00)
        Pool::create(['iduser' => 8888, 'date' => '2026-11-11', 'time' => '07:52:00']);
        Pool::create(['iduser' => 8888, 'date' => '2026-11-11', 'time' => '17:04:00']);

        $service = app(AttendanceRecapService::class);
        $recap = $service->generateRecap(2026, 11, null, null, 'mingguan', '2026-11-11');

        $pengolahanRecord = collect($recap['records'])->firstWhere('peserta.id', $pesertaPengolahan->id);
        $this->assertNotNull($pengolahanRecord);

        $this->assertSame('22:50:00', $pengolahanRecord['daily']['2026-11-10']['check_in']);
        $this->assertSame('07:05:00', $pengolahanRecord['daily']['2026-11-10']['check_out']);
        $this->assertTrue($pengolahanRecord['daily']['2026-11-10']['check_out_next_day']);
        $this->assertSame(1.0, $pengolahanRecord['daily']['2026-11-10']['score']);

        $this->assertSame('22:55:00', $pengolahanRecord['daily']['2026-11-11']['check_in']);
        $this->assertSame('06:50:00', $pengolahanRecord['daily']['2026-11-11']['check_out']);
        $this->assertSame('pulang_awal', $pengolahanRecord['daily']['2026-11-11']['status']);
        $this->assertSame(0.8, $pengolahanRecord['daily']['2026-11-11']['score']);

        // Pastikan shift normal Officer tidak terpengaruh sama sekali
        $officerRecord = collect($recap['records'])->firstWhere('peserta.id', $this->pesertaOfficer->id);
        $this->assertNotNull($officerRecord);
        $this->assertSame('07:52:00', $officerRecord['daily']['2026-11-11']['check_in']);
        $this->assertSame('17:04:00', $officerRecord['daily']['2026-11-11']['check_out']);
        $this->assertFalse($officerRecord['daily']['2026-11-11']['check_out_next_day']);
        $this->assertSame(1.0, $officerRecord['daily']['2026-11-11']['score']);
    }
}
