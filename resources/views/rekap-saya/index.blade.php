@extends('layouts.app')

@section('title', 'Rekapitulasi Kehadiran Saya & Divisi')
@section('page_title', 'Rekapitulasi Kehadiran Saya')

@section('content')
<div class="container-fluid p-0">
    <!-- Header Page Info -->
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-primary-arap">
                <i class="bi bi-calendar2-check-fill me-2"></i>Rekapitulasi Kehadiran Saya & Divisi
            </h4>
            @if($peserta)
                <p class="text-muted small mb-0">
                    Nama: <strong>{{ $peserta->name }}</strong>
                    &bull; Divisi: <span class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ $divisionLabel }}</span>
                    @if($workingHours)
                        &bull; Jam Kerja: <strong>{{ substr($workingHours['jam_datang'], 0, 5) }} &ndash; {{ substr($workingHours['jam_pulang'], 0, 5) }} WIB</strong>
                    @endif
                    &bull; UID Mesin: <strong>{{ $peserta->uid ?? '-' }}</strong>
                </p>
            @else
                <p class="text-muted small mb-0">
                    Pemantauan rincian kehadiran harian pribadi dari mesin fingerprint & rekapitulasi anggota satu divisi.
                </p>
            @endif
        </div>

        @if($peserta && $personalRecord)
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('rekap-saya.pdf', ['mode' => $mode, 'date' => $date, 'year' => $year, 'month' => $month]) }}"
                   class="btn btn-sm btn-danger fw-semibold">
                    <i class="bi bi-file-earmark-pdf-fill me-1"></i> Unduh PDF Pribadi
                </a>
            </div>
        @endif
    </div>

    @if(!$peserta)
        <!-- Penanganan Aman Ketika Akun User / Officer Belum Tertaut ke Profil Peserta -->
        <div class="card border-0 shadow-sm bg-white border-start border-warning border-4 mb-4">
            <div class="card-body p-4">
                <div class="d-flex flex-column flex-md-row align-items-md-center gap-3">
                    <div class="bg-warning-subtle text-warning rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 52px; height: 52px;">
                        <i class="bi bi-person-exclamation fs-3"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="fw-bold text-dark mb-1">Profil Relawan / Pegawai Belum Tertaut</h5>
                        <p class="text-muted mb-0">
                            Akun login Anda (<strong>{{ auth()->user()->name }}</strong>) saat ini belum ditautkan ke data profil pegawai pada Master Pegawai SPPG Kalisapu.
                            Silakan hubungi Admin / Tata Usaha agar akun Anda dihubungkan dengan UID mesin fingerprint dan divisi kerja Anda.
                        </p>
                    </div>
                    @can('staff-access')
                        <div class="flex-shrink-0">
                            <a href="{{ route('admin.rekap.index') }}" class="btn btn-sm btn-primary-arap fw-semibold">
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Buka Rekapitulasi Admin
                            </a>
                        </div>
                    @endcan
                </div>
            </div>
        </div>
    @else
        <!-- Mode Selector: Bulanan (Cut-off 20-19) vs Mingguan (Senin-Minggu) -->
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
            <div class="btn-group" role="group" aria-label="Mode Periode Rekapitulasi">
                <a href="{{ route('rekap-saya.index', ['mode' => 'bulanan', 'year' => $year, 'month' => $month, 'tab' => $activeTab]) }}"
                   class="btn btn-sm {{ $mode === 'bulanan' ? 'btn-primary-arap fw-bold' : 'btn-outline-secondary' }}">
                    <i class="bi bi-calendar-month me-1"></i> Mode Bulanan (Cut-off 20 &ndash; 19)
                </a>
                <a href="{{ route('rekap-saya.index', ['mode' => 'mingguan', 'date' => $date, 'tab' => $activeTab]) }}"
                   class="btn btn-sm {{ $mode === 'mingguan' ? 'btn-primary-arap fw-bold' : 'btn-outline-secondary' }}">
                    <i class="bi bi-calendar-week me-1"></i> Mode Mingguan (Senin &ndash; Minggu)
                </a>
            </div>

            <span class="badge bg-white text-dark border px-3 py-2 shadow-sm">
                <i class="bi bi-lock-fill text-primary me-1"></i> Divisi Terkunci: <strong>{{ $divisionLabel }}</strong>
            </span>
        </div>

        <!-- Filter Periode Bulan/Tahun atau Navigasi Minggu -->
        <div class="card border-0 shadow-sm bg-white mb-4">
            <div class="card-body p-3">
                <form method="GET" action="{{ route('rekap-saya.index') }}" id="filterUserRecapForm">
                    <input type="hidden" name="mode" value="{{ $mode }}">
                    <input type="hidden" name="tab" id="inputActiveTab" value="{{ $activeTab }}">

                    <div class="row g-3 align-items-end">
                        @if($mode === 'bulanan')
                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="form-label small fw-semibold text-muted mb-1">Bulan Periode Berjalan</label>
                                <div class="input-group input-group-sm">
                                    <a href="{{ route('rekap-saya.index', ['mode' => 'bulanan', 'year' => $prevMonth['year'], 'month' => $prevMonth['month'], 'tab' => $activeTab]) }}"
                                       class="btn btn-outline-secondary" title="Bulan Sebelumnya">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                    <select name="month" class="form-select form-select-sm" onchange="this.form.submit()">
                                        @for($m = 1; $m <= 12; $m++)
                                            <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>
                                                {{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F') }}
                                            </option>
                                        @endfor
                                    </select>
                                    <a href="{{ route('rekap-saya.index', ['mode' => 'bulanan', 'year' => $nextMonth['year'], 'month' => $nextMonth['month'], 'tab' => $activeTab]) }}"
                                       class="btn btn-outline-secondary" title="Bulan Berikutnya">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </div>
                            </div>

                            <div class="col-12 col-sm-6 col-md-3">
                                <label class="form-label small fw-semibold text-muted mb-1">Tahun</label>
                                <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
                                    @for($y = date('Y') + 1; $y >= 2023; $y--)
                                        <option value="{{ $y }}" {{ $year === $y ? 'selected' : '' }}>{{ $y }}</option>
                                    @endfor
                                </select>
                            </div>
                        @else
                            <div class="col-12 col-md-7">
                                <label class="form-label small fw-semibold text-muted mb-1">Pilih Tanggal Acuan Minggu (Senin &ndash; Minggu)</label>
                                <div class="input-group input-group-sm">
                                    <a href="{{ route('rekap-saya.index', ['mode' => 'mingguan', 'date' => $prevWeekDate, 'tab' => $activeTab]) }}"
                                       class="btn btn-outline-secondary" title="Minggu Sebelumnya">
                                        <i class="bi bi-chevron-left me-1"></i> Minggu Lalu
                                    </a>
                                    <input type="date" name="date" class="form-control" value="{{ $date }}" onchange="this.form.submit()">
                                    <a href="{{ route('rekap-saya.index', ['mode' => 'mingguan', 'date' => $nextWeekDate, 'tab' => $activeTab]) }}"
                                       class="btn btn-outline-secondary" title="Minggu Berikutnya">
                                        Minggu Depan <i class="bi bi-chevron-right ms-1"></i>
                                    </a>
                                </div>
                            </div>
                        @endif

                        <div class="col-12 col-md-5">
                            <div class="p-2 border rounded bg-light text-center small">
                                <i class="bi bi-calendar3 me-1 text-primary"></i>
                                Periode Aktif: <strong>{{ $divisionRecap['period']['label'] }}</strong>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Navigasi Tab: Tab 1 Kehadiran Saya (Harian) & Tab 2 Rekap Divisi Saya -->
        <ul class="nav nav-tabs mb-3 border-bottom-0 gap-1" id="userRecapTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold rounded-top border {{ $activeTab === 'personal' ? 'active bg-white text-primary-arap' : 'bg-light text-secondary' }}"
                        id="personal-tab-btn"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-personal"
                        data-tab-name="personal"
                        type="button"
                        role="tab"
                        aria-controls="pane-personal"
                        aria-selected="{{ $activeTab === 'personal' ? 'true' : 'false' }}">
                    <i class="bi bi-person-check-fill me-1"></i> Kehadiran Saya (Harian)
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link fw-semibold rounded-top border {{ $activeTab === 'divisi' ? 'active bg-white text-primary-arap' : 'bg-light text-secondary' }}"
                        id="divisi-tab-btn"
                        data-bs-toggle="tab"
                        data-bs-target="#pane-divisi"
                        data-tab-name="divisi"
                        type="button"
                        role="tab"
                        aria-controls="pane-divisi"
                        aria-selected="{{ $activeTab === 'divisi' ? 'true' : 'false' }}">
                    <i class="bi bi-people-fill me-1"></i> Rekap Divisi Saya ({{ $divisionLabel }})
                    <span class="badge bg-primary-subtle text-primary ms-1">{{ count($divisionRecap['records']) }}</span>
                </button>
            </li>
        </ul>

        <div class="tab-content" id="userRecapTabsContent">
            <!-- TAB 1: KEHADIRAN SAYA (HARIAN) -->
            <div class="tab-pane fade {{ $activeTab === 'personal' ? 'show active' : '' }}"
                 id="pane-personal"
                 role="tabpanel"
                 aria-labelledby="personal-tab-btn">

                @if($personalRecord)
                    <!-- Ringkasan Skor & Status Kehadiran Pribadi -->
                    <div class="row g-3 mb-4">
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="card border-0 shadow-sm bg-white h-100 border-start border-success border-4">
                                <div class="card-body p-3">
                                    <span class="text-muted small fw-semibold">Tepat Waktu (1.00)</span>
                                    <div class="h3 fw-bold text-success my-1">{{ $personalRecord['hadir_tepat_waktu'] }} Hari</div>
                                    <small class="text-success"><i class="bi bi-check-circle me-1"></i> Poin Penuh</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="card border-0 shadow-sm bg-white h-100 border-start border-warning border-4">
                                <div class="card-body p-3">
                                    <span class="text-muted small fw-semibold">Telat/Awal/1x Tap (0.80)</span>
                                    <div class="h3 fw-bold text-warning my-1">{{ $personalRecord['hadir_terlambat_early'] }} Hari</div>
                                    <small class="text-warning"><i class="bi bi-exclamation-circle me-1"></i> Skor 0.80</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="card border-0 shadow-sm bg-white h-100 border-start border-info border-4">
                                <div class="card-body p-3">
                                    <span class="text-muted small fw-semibold">Izin & Sakit (0.00)</span>
                                    <div class="h3 fw-bold text-info my-1">{{ $personalRecord['izin'] + $personalRecord['sakit'] }} Hari</div>
                                    <small class="text-info">{{ $personalRecord['izin'] }} Izin &bull; {{ $personalRecord['sakit'] }} Sakit</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="card border-0 shadow-sm bg-white h-100 border-start border-danger border-4">
                                <div class="card-body p-3">
                                    <span class="text-muted small fw-semibold">Alpha (0.00)</span>
                                    <div class="h3 fw-bold text-danger my-1">{{ $personalRecord['alpha'] }} Hari</div>
                                    <small class="text-danger"><i class="bi bi-x-circle me-1"></i> Tanpa Keterangan</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="card border-0 shadow-sm bg-white h-100 border-start border-secondary border-4">
                                <div class="card-body p-3">
                                    <span class="text-muted small fw-semibold">Hari Libur Nasional</span>
                                    <div class="h3 fw-bold text-secondary my-1">{{ count($holidaysInPeriod) }} Hari</div>
                                    <small class="text-muted"><i class="bi bi-calendar-event me-1"></i> Kalender Libur</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="card border-0 shadow-sm bg-white h-100 border-start border-primary border-4">
                                <div class="card-body p-3">
                                    <span class="text-muted small fw-semibold">Total Poin Saya</span>
                                    <div class="h3 fw-bold text-primary my-1">{{ number_format($personalRecord['total_points'], 2) }}</div>
                                    <small class="text-muted">
                                        <i class="bi bi-fingerprint text-success me-1"></i> {{ $personalRecord['sources']['fingerprint'] }} Tap Mesin
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(count($holidaysInPeriod) > 0)
                        <div class="alert alert-light border shadow-sm py-2 px-3 mb-3 small d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold text-secondary">
                                <i class="bi bi-calendar-event text-danger me-1"></i> Hari Libur Nasional Periode Ini:
                            </span>
                            @foreach($holidaysInPeriod as $holiday)
                                <span class="badge bg-warning-subtle text-dark border">
                                    {{ \Carbon\Carbon::parse($holiday['date'])->translatedFormat('d M Y') }}: {{ $holiday['libur_ket'] }}
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <!-- Tabel Rincian Harian Pribadi -->
                    <div class="card border-0 shadow-sm bg-white">
                        <div class="card-header bg-white border-bottom py-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                            <h6 class="fw-bold mb-0 text-primary-arap">
                                <i class="bi bi-calendar3 me-2"></i>Rincian Kehadiran Harian Saya ({{ $divisionRecap['period']['label'] }})
                            </h6>
                            <a href="{{ route('rekap-saya.pdf', ['mode' => $mode, 'date' => $date, 'year' => $year, 'month' => $month]) }}"
                               class="btn btn-sm btn-outline-danger fw-semibold">
                                <i class="bi bi-file-earmark-pdf me-1"></i> Cetak PDF Pribadi
                            </a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.875rem;">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 40px;">#</th>
                                        <th>Tanggal</th>
                                        <th>Hari</th>
                                        <th>Jam Masuk (IN)</th>
                                        <th>Jam Pulang (OUT)</th>
                                        <th>Status</th>
                                        <th class="text-center">Skor</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($divisionRecap['dates'] as $index => $pDate)
                                        @php
                                            $dStr = $pDate['date'];
                                            $dayDetail = $personalRecord['daily'][$dStr] ?? null;
                                            $status = $dayDetail['status'] ?? 'alpha';
                                            $score = $dayDetail['score'] ?? 0.0;
                                            $source = $dayDetail['source'] ?? '-';
                                            $checkIn = $dayDetail['check_in'] ?? '-';
                                            $checkOut = $dayDetail['check_out'] ?? '-';
                                            $isHoliday = $pDate['is_libur'];
                                            $holidayDesc = $pDate['libur_ket'];
                                            $carbonDate = \Carbon\Carbon::parse($dStr);
                                        @endphp
                                        <tr class="{{ $isHoliday ? 'table-warning' : '' }}">
                                            <td class="text-muted">{{ $index + 1 }}</td>
                                            <td class="fw-semibold text-dark">
                                                {{ $carbonDate->translatedFormat('d M Y') }}
                                            </td>
                                            <td>
                                                {{ $carbonDate->translatedFormat('l') }}
                                            </td>
                                            <td>
                                                @if($checkIn !== '-')
                                                    <span class="badge bg-light text-dark border"><i class="bi bi-clock me-1"></i>{{ $checkIn }}</span>
                                                @else
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($checkOut !== '-')
                                                    <span class="badge bg-light text-dark border"><i class="bi bi-clock-fill me-1"></i>{{ $checkOut }}</span>
                                                @else
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if(($status === 'tepat_waktu' || $status === 'hadir') && $checkOut !== '-')
                                                    <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                        <i class="bi bi-check-circle me-1"></i> Tepat Waktu
                                                    </span>
                                                @elseif($status === 'tepat_waktu' || $status === 'hadir')
                                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                        <i class="bi bi-exclamation-circle me-1"></i> Belum Tap Pulang
                                                    </span>
                                                @elseif($status === 'terlambat')
                                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                        <i class="bi bi-clock-history me-1"></i> Terlambat
                                                    </span>
                                                @elseif($status === 'pulang_awal')
                                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                        <i class="bi bi-box-arrow-right me-1"></i> Pulang Cepat
                                                    </span>
                                                @elseif($status === 'terlambat_pulang_awal')
                                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                                        <i class="bi bi-exclamation-triangle me-1"></i> Terlambat & Awal
                                                    </span>
                                                @elseif($status === 'izin')
                                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                                        <i class="bi bi-calendar2-minus me-1"></i> Izin Resmi
                                                    </span>
                                                @elseif($status === 'sakit')
                                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                                        <i class="bi bi-heart-pulse me-1"></i> Sakit
                                                    </span>
                                                @elseif($status === 'libur')
                                                    <span class="badge bg-secondary-subtle text-secondary border">
                                                        <i class="bi bi-moon-stars me-1"></i> Libur Nasional
                                                    </span>
                                                @else
                                                    <span class="badge bg-danger text-white">
                                                        <i class="bi bi-x-circle me-1"></i> Alpha
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="text-center fw-bold {{ $score >= 1.0 ? 'text-success' : ($score > 0 ? 'text-warning' : 'text-muted') }}">
                                                {{ number_format($score, 2) }}
                                            </td>
                                            <td>
                                                @if(!empty($dayDetail['notes']))
                                                    <small class="text-dark">{{ $dayDetail['notes'] }}</small>
                                                @elseif($isHoliday)
                                                    <small class="text-danger fw-semibold">{{ $holidayDesc }}</small>
                                                @elseif($source === 'Fingerprint')
                                                    <small class="text-success"><i class="bi bi-fingerprint me-1"></i>Mesin Fisik</small>
                                                @else
                                                    <small class="text-muted">-</small>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>

            <!-- TAB 2: REKAP DIVISI SAYA -->
            <div class="tab-pane fade {{ $activeTab === 'divisi' ? 'show active' : '' }}"
                 id="pane-divisi"
                 role="tabpanel"
                 aria-labelledby="divisi-tab-btn">

                <div class="card border-0 shadow-sm bg-white">
                    <div class="card-header bg-white border-bottom py-3 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
                        <div>
                            <h6 class="fw-bold mb-0 text-primary-arap">
                                <i class="bi bi-people-fill me-2"></i>Rekapitulasi Kehadiran Divisi {{ $divisionLabel }} ({{ count($divisionRecap['records']) }} Anggota)
                            </h6>
                            <small class="text-muted">
                                Data divisi dikunci sesuai penugasan Anda di SPPG Kalisapu pada periode {{ $divisionRecap['period']['label'] }}.
                            </small>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="font-size: 0.875rem;">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 40px;">#</th>
                                    <th>Nama Anggota</th>
                                    <th>Divisi</th>
                                    <th class="text-center">Tepat Waktu (1.00)</th>
                                    <th class="text-center">Telat/Awal (0.80)</th>
                                    <th class="text-center">Total Hadir</th>
                                    <th class="text-center">Izin / Sakit</th>
                                    <th class="text-center">Alpha</th>
                                    <th class="text-center">Total Poin</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($divisionRecap['records'] as $index => $row)
                                    @php
                                        $isCurrentUser = $row['peserta']->id === $peserta->id;
                                    @endphp
                                    <tr class="{{ $isCurrentUser ? 'table-primary' : '' }}">
                                        <td class="text-muted">{{ $index + 1 }}</td>
                                        <td>
                                            <div class="fw-bold text-dark d-flex align-items-center gap-2 flex-wrap">
                                                <span>{{ $row['peserta']->name }}</span>
                                                @if($isCurrentUser)
                                                    <span class="badge bg-primary">Anda</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            @if(strtolower((string) $row['peserta']->jabatan) === 'officer')
                                                <span class="badge bg-primary px-2 py-1">
                                                    <i class="bi bi-star-fill text-warning me-1"></i> Officer
                                                </span>
                                            @else
                                                <span class="badge bg-light text-secondary border px-2 py-1">
                                                    {{ $divisionLabel }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="text-center text-success fw-bold">{{ $row['hadir_tepat_waktu'] }}</td>
                                        <td class="text-center text-warning fw-semibold">{{ $row['hadir_terlambat_early'] }}</td>
                                        <td class="text-center fw-bold">{{ $row['total_hadir'] }}</td>
                                        <td class="text-center">
                                            <span class="badge bg-light text-dark border">
                                                {{ $row['izin'] }} Izin / {{ $row['sakit'] }} Sakit
                                            </span>
                                        </td>
                                        <td class="text-center text-danger fw-bold">{{ $row['alpha'] }}</td>
                                        <td class="text-center fw-bold text-primary fs-6">
                                            {{ number_format($row['total_points'], 2) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-5">
                                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                                            Belum ada data rekapitulasi anggota pada divisi ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const tabInput = document.getElementById('inputActiveTab');
        document.querySelectorAll('#userRecapTabs button[data-bs-toggle="tab"]').forEach((tabBtn) => {
            tabBtn.addEventListener('shown.bs.tab', (event) => {
                const selectedTab = event.target.getAttribute('data-tab-name');
                if (tabInput && selectedTab) {
                    tabInput.value = selectedTab;
                }
            });
        });
    });
</script>
@endpush
