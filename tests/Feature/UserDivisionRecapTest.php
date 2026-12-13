<?php

namespace Tests\Feature;

use App\Models\Libur;
use App\Models\Peserta;
use App\Models\Pool;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AttendanceRecapService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserDivisionRecapTest extends TestCase
{
    use RefreshDatabase;

    protected Role $roleUser;

    protected Role $roleOfficer;

    protected Role $roleUltraman;

    protected Peserta $pesertaPersiapanA;

    protected Peserta $pesertaPersiapanB;

    protected Peserta $pesertaPengolahan;

    protected Peserta $pesertaOfficerA;

    protected Peserta $pesertaOfficerB;

    protected User $userPersiapan;

    protected User $userOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->roleUser = Role::create(['name' => 'User']);
        $this->roleOfficer = Role::create(['name' => 'Officer']);
        $this->roleUltraman = Role::create(['name' => 'Ultraman']);

        Setting::create(['name' => 'jam_datang_officer', 'value' => '08:00:00']);
        Setting::create(['name' => 'jam_pulang_officer', 'value' => '17:00:00']);
        Setting::create(['name' => 'jam_datang_persiapan', 'value' => '19:00:00']);
        Setting::create(['name' => 'jam_pulang_persiapan', 'value' => '03:00:00']);
        Setting::create(['name' => 'jam_datang_pengolahan', 'value' => '23:00:00']);
        Setting::create(['name' => 'jam_pulang_pengolahan', 'value' => '07:00:00']);
        Setting::create(['name' => 'jam_datang_security', 'value' => '07:00:00']);
        Setting::create(['name' => 'jam_pulang_security', 'value' => '19:00:00']);
        Setting::clearRuntimeCache();

        $this->pesertaPersiapanA = Peserta::create([
            'name' => 'Relawan Persiapan Soni',
            'nik' => '3328010101900011',
            'uid' => 4101,
            'jabatan' => 'persiapan',
            'type' => 'relawan',
            'is_active' => true,
        ]);

        $this->pesertaPersiapanB = Peserta::create([
            'name' => 'Rekan Persiapan Rina',
            'nik' => '3328010101900012',
            'uid' => 4102,
            'jabatan' => 'Persiapan',
            'type' => 'relawan',
            'is_active' => true,
        ]);

        $this->pesertaPengolahan = Peserta::create([
            'name' => 'Relawan Pengolahan Dedi',
            'nik' => '3328010101900021',
            'uid' => 4201,
            'jabatan' => 'Pengolahan',
            'type' => 'relawan',
            'is_active' => true,
        ]);

        $this->pesertaOfficerA = Peserta::create([
            'name' => 'Kapten Officer Aslap',
            'nik' => '3328010101900031',
            'uid' => 4301,
            'jabatan' => 'Officer',
            'type' => 'officer',
            'is_active' => true,
        ]);

        $this->pesertaOfficerB = Peserta::create([
            'name' => 'Rekan Officer Bima',
            'nik' => '3328010101900032',
            'uid' => 4302,
            'jabatan' => 'Officer',
            'type' => 'officer',
            'is_active' => true,
        ]);

        $this->userPersiapan = User::factory()->create([
            'name' => 'Relawan Persiapan Soni',
            'email' => 'soni.persiapan@arap.local',
            'nik' => $this->pesertaPersiapanA->nik,
            'peserta_id' => $this->pesertaPersiapanA->id,
        ]);
        $this->userPersiapan->roles()->attach($this->roleUser);

        $this->userOfficer = User::factory()->create([
            'name' => 'Kapten Officer Aslap',
            'email' => 'aslap.officer@arap.local',
            'nik' => $this->pesertaOfficerA->nik,
            'peserta_id' => $this->pesertaOfficerA->id,
        ]);
        $this->userOfficer->roles()->attach($this->roleOfficer);
    }

    public function test_guest_and_user_without_role_are_blocked_on_rekap_saya_routes(): void
    {
        $this->get('/rekap-saya')->assertRedirect('/login');
        $this->get('/rekap-saya/pdf')->assertRedirect('/login');

        $userWithoutRole = User::factory()->create(['email' => 'norole@arap.local']);
        $this->actingAs($userWithoutRole)->get('/rekap-saya')->assertForbidden();
        $this->actingAs($userWithoutRole)->get('/rekap-saya/pdf')->assertForbidden();
    }

    public function test_user_role_can_view_personal_overnight_attendance_and_locked_division_tab_without_plus_one(): void
    {
        Libur::create([
            'tanggal' => '2026-11-10',
            'ket' => 'Hari Pahlawan Nasional',
        ]);

        // Shift malam berturut-turut untuk Soni (Persiapan 19:00 - 03:00)
        // 11 Nov: masuk 18:55:00 (11 Nov), pulang 03:05:00 (12 Nov) -> Tepat Waktu (1.00)
        Pool::create(['iduser' => 4101, 'date' => '2026-11-11', 'time' => '18:55:00']);
        Pool::create(['iduser' => 4101, 'date' => '2026-11-12', 'time' => '03:05:00']);

        // 12 Nov: masuk 19:04:00 (12 Nov, telat), pulang 03:01:00 (13 Nov) -> Terlambat (0.80)
        Pool::create(['iduser' => 4101, 'date' => '2026-11-12', 'time' => '19:04:00']);
        Pool::create(['iduser' => 4101, 'date' => '2026-11-13', 'time' => '03:01:00']);

        // Log rekan satu divisi (Rina - Persiapan)
        Pool::create(['iduser' => 4102, 'date' => '2026-11-11', 'time' => '18:50:00']);
        Pool::create(['iduser' => 4102, 'date' => '2026-11-12', 'time' => '03:02:00']);

        $response = $this->actingAs($this->userPersiapan)
            ->get('/rekap-saya?mode=bulanan&year=2026&month=11');

        $response->assertOk();
        $response->assertViewIs('rekap-saya.index');

        // Sidebar menu & kedua tab tampil
        $response->assertSee('Rekapitulasi Saya');
        $response->assertSee('Kehadiran Saya (Harian)');
        $response->assertSee('Rekap Divisi Saya (Persiapan)');
        $response->assertSee('Hari Pahlawan Nasional');

        // Jam masuk & jam pulang shift malam tampil berurutan dengan benar TANPA indikator (+1)
        $response->assertSeeInOrder(['18:55:00', '03:05:00']);
        $response->assertSeeInOrder(['19:04:00', '03:01:00']);
        $response->assertDontSee('(+1)');

        // Tab Rekap Divisi hanya memuat anggota Divisi Persiapan (termasuk badge Anda), bukan divisi lain
        $response->assertSee('Relawan Persiapan Soni');
        $response->assertSee('Anda');
        $response->assertSee('Rekan Persiapan Rina');
        $response->assertDontSee('Relawan Pengolahan Dedi');
        $response->assertDontSee('Kapten Officer Aslap');
        $response->assertDontSee("/admin/rekap/{$this->pesertaPersiapanB->id}");

        // Mode Mingguan juga berjalan konsisten
        $weeklyResponse = $this->actingAs($this->userPersiapan)
            ->get('/rekap-saya?mode=mingguan&date=2026-11-12&tab=divisi');

        $weeklyResponse->assertOk();
        $weeklyResponse->assertSeeInOrder(['18:55:00', '03:05:00']);
        $weeklyResponse->assertDontSee('(+1)');
        $weeklyResponse->assertSee('Rekan Persiapan Rina');
        $weeklyResponse->assertDontSee('Relawan Pengolahan Dedi');
    }

    public function test_officer_role_can_view_own_officer_division_recap_and_retains_admin_recap_access(): void
    {
        Pool::create(['iduser' => 4301, 'date' => '2026-11-11', 'time' => '07:52:00']);
        Pool::create(['iduser' => 4301, 'date' => '2026-11-11', 'time' => '17:05:00']);

        $response = $this->actingAs($this->userOfficer)
            ->get('/rekap-saya?mode=bulanan&year=2026&month=11');

        $response->assertOk();
        $response->assertSee('Rekap Divisi Saya (Officer)');
        $response->assertSee('Kapten Officer Aslap');
        $response->assertSee('Rekan Officer Bima');
        $response->assertSeeInOrder(['07:52:00', '17:05:00']);
        $response->assertDontSee('Relawan Persiapan Soni');
        $response->assertDontSee('Relawan Pengolahan Dedi');

        // Pastikan akses staff-access Officer ke /admin/rekap tetap berfungsi penuh
        $adminRecapResponse = $this->actingAs($this->userOfficer)
            ->get('/admin/rekap?mode=bulanan&year=2026&month=11');

        $adminRecapResponse->assertOk();
        $adminRecapResponse->assertSee('Relawan Persiapan Soni');
        $adminRecapResponse->assertSee('Kapten Officer Aslap');
    }

    public function test_parameter_tampering_and_empty_or_legacy_jabatan_cannot_bypass_division_isolation(): void
    {
        // 1. Percobaan bypass via query parameter ?jabatan=, ?divisi=, ?peserta_id=
        $tamperedResponse = $this->actingAs($this->userPersiapan)
            ->get('/rekap-saya?jabatan=Officer&divisi=Pengolahan&peserta_id='.$this->pesertaOfficerA->id);

        $tamperedResponse->assertOk();
        $tamperedResponse->assertSee('Rekap Divisi Saya (Persiapan)');
        $tamperedResponse->assertSee('Rekan Persiapan Rina');
        $tamperedResponse->assertDontSee('Kapten Officer Aslap');
        $tamperedResponse->assertDontSee('Relawan Pengolahan Dedi');

        // 2. Normalisasi jabatan legacy 'scurity' <-> 'Security'
        $pesertaScurity = Peserta::create([
            'name' => 'Petugas Scurity Wahyu',
            'nik' => '3328010101900041',
            'uid' => 4401,
            'jabatan' => 'scurity',
            'type' => 'relawan',
            'is_active' => true,
        ]);
        Peserta::create([
            'name' => 'Rekan Securityendra',
            'nik' => '3328010101900042',
            'uid' => 4402,
            'jabatan' => 'Security',
            'type' => 'relawan',
            'is_active' => true,
        ]);
        $userScurity = User::factory()->create([
            'email' => 'wahyu.scurity@arap.local',
            'peserta_id' => $pesertaScurity->id,
        ]);
        $userScurity->roles()->attach($this->roleUser);

        $scurityResponse = $this->actingAs($userScurity)->get('/rekap-saya?year=2026&month=11');
        $scurityResponse->assertOk();
        $scurityResponse->assertSee('Rekap Divisi Saya (Security)');
        $scurityResponse->assertSee('07:00');
        $scurityResponse->assertSee('19:00');
        $scurityResponse->assertSee('Petugas Scurity Wahyu');
        $scurityResponse->assertSee('Rekan Securityendra');
        $scurityResponse->assertDontSee('Relawan Persiapan Soni');

        // 3. Peserta dengan jabatan kosong tidak boleh membocorkan seluruh divisi
        $pesertaNoDiv = Peserta::create([
            'name' => 'Relawan Tanpa Divisi',
            'nik' => '3328010101900051',
            'uid' => 4501,
            'jabatan' => '',
            'type' => 'relawan',
            'is_active' => true,
        ]);
        $userNoDiv = User::factory()->create([
            'email' => 'nodiv@arap.local',
            'peserta_id' => $pesertaNoDiv->id,
        ]);
        $userNoDiv->roles()->attach($this->roleUser);

        $noDivResponse = $this->actingAs($userNoDiv)->get('/rekap-saya?divisi=all&jabatan=Officer');
        $noDivResponse->assertOk();
        $noDivResponse->assertSee('Belum Ditentukan');
        $noDivResponse->assertSee('Relawan Tanpa Divisi');
        $noDivResponse->assertDontSee('Kapten Officer Aslap');
        $noDivResponse->assertDontSee('Relawan Persiapan Soni');
    }

    public function test_personal_pdf_export_enforces_anti_idor_and_renders_overnight_shift_without_plus_one(): void
    {
        // Shift malam Pengolahan (23:00 - 07:00) untuk Dedi
        $userPengolahan = User::factory()->create([
            'name' => 'Relawan Pengolahan Dedi',
            'email' => 'dedi.pengolahan@arap.local',
            'nik' => $this->pesertaPengolahan->nik,
            'peserta_id' => $this->pesertaPengolahan->id,
        ]);
        $userPengolahan->roles()->attach($this->roleUser);

        Pool::create(['iduser' => 4201, 'date' => '2026-11-11', 'time' => '22:50:00']);
        Pool::create(['iduser' => 4201, 'date' => '2026-11-12', 'time' => '07:04:00']);

        // Coba manipulasi query parameter peserta_id & id milik Officer lain
        $pdfResponse = $this->actingAs($userPengolahan)
            ->get('/rekap-saya/pdf?mode=bulanan&year=2026&month=11&peserta_id='.$this->pesertaOfficerA->id.'&id='.$this->pesertaOfficerA->id);

        $pdfResponse->assertOk();
        $pdfResponse->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdfResponse->getContent());

        // Nama file unduhan wajib berisi NIK milik Dedi sendiri, bukan NIK Officer lain
        $disposition = (string) $pdfResponse->headers->get('content-disposition');
        $this->assertStringContainsString($this->pesertaPengolahan->nik, $disposition);
        $this->assertStringNotContainsString($this->pesertaOfficerA->nik, $disposition);

        // Verifikasi HTML template PDF untuk shift malam Pengolahan tidak memuat teks (+1) dan urutan jam benar
        $recap = app(AttendanceRecapService::class)->getRecapForPeserta(
            $this->pesertaPengolahan,
            2026,
            11,
            'bulanan'
        );
        $renderedPdfHtml = view('admin.rekap.individual-pdf', [
            'peserta' => $this->pesertaPengolahan,
            'record' => $recap['record'],
            'recap' => $recap,
            'mode' => 'bulanan',
            'printedAt' => Carbon::parse('2026-11-20 08:00:00', 'Asia/Jakarta'),
        ])->render();

        $this->assertStringContainsString('Relawan Pengolahan Dedi', $renderedPdfHtml);
        $this->assertStringNotContainsString('Kapten Officer Aslap', $renderedPdfHtml);
        $this->assertStringNotContainsString('(+1)', $renderedPdfHtml);
        $this->assertLessThan(
            strpos($renderedPdfHtml, '07:04:00'),
            strpos($renderedPdfHtml, '22:50:00')
        );
    }

    public function test_accounts_without_linked_peserta_do_not_crash_on_view_or_pdf(): void
    {
        $unlinkedUser = User::factory()->create([
            'name' => 'Relawan Baru Belum Tertaut',
            'email' => 'unlinked.user@arap.local',
            'peserta_id' => null,
        ]);
        $unlinkedUser->roles()->attach($this->roleUser);

        $unlinkedOfficer = User::factory()->create([
            'name' => 'Officer Baru Belum Tertaut',
            'email' => 'unlinked.officer@arap.local',
            'peserta_id' => null,
        ]);
        $unlinkedOfficer->roles()->attach($this->roleOfficer);

        // Halaman utama /rekap-saya tidak error 500 dan menampilkan info ramah
        $resUser = $this->actingAs($unlinkedUser)->get('/rekap-saya');
        $resUser->assertOk();
        $resUser->assertSee('Profil Relawan / Pegawai Belum Tertaut');
        $resUser->assertDontSee('Buka Rekapitulasi Admin');

        $resOfficer = $this->actingAs($unlinkedOfficer)->get('/rekap-saya');
        $resOfficer->assertOk();
        $resOfficer->assertSee('Profil Relawan / Pegawai Belum Tertaut');
        $resOfficer->assertSee('Buka Rekapitulasi Admin');

        // Unduh PDF pribadi tidak error 500 melainkan redirect aman dengan pesan error
        $pdfRedirect = $this->actingAs($unlinkedUser)->get('/rekap-saya/pdf');
        $pdfRedirect->assertRedirect('/rekap-saya');
        $pdfRedirect->assertSessionHas('error');
    }

    public function test_rekap_saya_respects_admin_default_period_mode_and_has_bounded_queries(): void
    {
        Setting::updateOrCreate(['name' => 'relawan_recap_period_mode'], ['value' => 'mingguan']);
        Setting::clearRuntimeCache();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($this->userPersiapan)->get('/rekap-saya?date=2026-11-12');
        $response->assertOk();
        $response->assertSee('Pilih Tanggal Acuan Minggu');

        $queryCount = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(
            15,
            $queryCount,
            "Halaman /rekap-saya mengeksekusi terlalu banyak query ({$queryCount} > 15)."
        );
    }
}
