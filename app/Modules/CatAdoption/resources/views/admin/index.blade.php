@php
    $L = \App\Modules\CatAdoption\Controllers\AdminAdoptionWebController::class;
    $tz = 'Asia/Jakarta';
    $fmt = fn ($date) => $date ? $date->copy()->setTimezone($tz)->format('d M Y H:i') : '-';
    $titles = [
        'applications' => ['Pengajuan kelayakan', 'Periksa form kelayakan calon adopter. Persetujuan hanya membuka izin mengambil kucing, belum membuat adopsi aktif.'],
        'returns' => ['Pengembalian kucing', 'Putuskan permohonan pengembalian, lalu periksa bukti serah terima sebelum adopsi ditutup.'],
        'issues' => ['Kendala adopsi', 'Laporan sakit, hilang, meninggal, atau kalung rusak dari adopter. Permintaan tiket darurat tampil paling atas.'],
        'followups' => ['Laporan kondisi', 'Laporan berkala tiga bulan pertama dan adopter yang perlu dihubungi manual.'],
        'cats' => ['Kesiapan kucing', 'Kucing baru atau yang baru dikembalikan tidak otomatis masuk katalog. Tetapkan siap adopsi dengan alasan.'],
    ];
    $paginate = function ($page, string $noun) {
        return view('cat-adoption::admin.partials.pagination', ['page' => $page, 'noun' => $noun])->render();
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('cat-adoption::admin.partials.head', ['pageTitle' => $titles[$tab][0]])
</head>
<body>
@include('admin.partials.sidebar', ['activeNav' => 'adoption-' . $tab])

<div class="main-wrapper">
    <main class="page-content">
        <section class="bento-hero bento-hero--adoption">
            <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
            </svg>
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">{{ $titles[$tab][0] }}</h1>
                <p class="bento-hero-sub">{{ $titles[$tab][1] }}</p>
            </div>
        </section>

        @include('cat-adoption::admin.partials.alerts')

        <section class="stats-grid stats-grid-4" style="margin-bottom: 18px;">
            @if($stats['applications'] !== null)
                <a href="/admin/adoption?tab=applications" class="stat-item stat-card-orange" style="text-decoration:none;">
                    <div class="stat-top"><span class="stat-label">Kelayakan menunggu</span></div>
                    <div class="stat-body">
                        <div class="stat-value">{{ number_format($stats['applications']) }}</div>
                        <div class="stat-label">Pengajuan belum diputuskan</div>
                    </div>
                </a>
            @endif
            @if($stats['returns'] !== null)
                <a href="/admin/adoption?tab=returns" class="stat-item stat-card-rose" style="text-decoration:none;">
                    <div class="stat-top"><span class="stat-label">Pengembalian</span></div>
                    <div class="stat-body">
                        <div class="stat-value">{{ number_format($stats['returns']) }}</div>
                        <div class="stat-label">Menunggu keputusan atau bukti</div>
                    </div>
                </a>
            @endif
            @if($stats['issues'] !== null)
                <a href="/admin/adoption?tab=issues" class="stat-item stat-card-amber" style="text-decoration:none;">
                    <div class="stat-top"><span class="stat-label">Kendala terbuka</span></div>
                    <div class="stat-body">
                        <div class="stat-value">{{ number_format($stats['issues']) }}</div>
                        <div class="stat-label">Belum selesai ditangani</div>
                    </div>
                </a>
            @endif
            @if($stats['overdue'] !== null)
                <a href="/admin/adoption?tab=followups" class="stat-item stat-card-violet" style="text-decoration:none;">
                    <div class="stat-top"><span class="stat-label">Perlu dihubungi</span></div>
                    <div class="stat-body">
                        <div class="stat-value">{{ number_format($stats['overdue']) }}</div>
                        <div class="stat-label">Laporan terlambat 7 hari atau lebih</div>
                    </div>
                </a>
            @endif
        </section>

        @if($tab === 'applications')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Antrean pengajuan</h2>
                        <p class="panel-sub">Terlama lebih dulu. Buka pengajuan untuk melihat jawaban dan foto tempat tinggal.</p>
                    </div>
                    <form method="GET" action="/admin/adoption">
                        <input type="hidden" name="tab" value="applications">
                        <select name="status" class="filter-select" onchange="this.form.submit()" aria-label="Status pengajuan">
                            @foreach($statusOptions as $option)
                                <option value="{{ $option }}" @selected($status === $option)>{{ $L::label('application', $option) }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                @if($applications->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Pemohon</th>
                                <th>Dikirim (WIB)</th>
                                <th>Cek otomatis</th>
                                <th>Status</th>
                                <th style="width: 120px;"></th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($applications as $application)
                                <tr>
                                    <td>
                                        <a class="adp-row-link" href="/admin/adoption/applications/{{ $application->id }}">{{ $application->applicant?->name ?? 'Pengguna' }}</a><br>
                                        <span class="panel-sub">{{ $application->applicant?->email ?? '-' }}</span>
                                    </td>
                                    <td>{{ $fmt($application->submitted_at) }}</td>
                                    <td>
                                        @if($application->precheck_passed)
                                            <span class="badge badge-success">Lolos</span>
                                        @else
                                            <span class="badge badge-warning">Perlu dicek</span>
                                        @endif
                                    </td>
                                    <td><span class="badge {{ $L::badge('application', $application->status) }}">{{ $L::label('application', $application->status) }}</span></td>
                                    <td><a href="/admin/adoption/applications/{{ $application->id }}" class="btn btn-neutral btn-sm">Periksa</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {!! $paginate($applications, 'pengajuan') !!}
                @else
                    <div class="empty-state">Tidak ada pengajuan dengan status ini.</div>
                @endif
            </section>
        @elseif($tab === 'returns')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Antrean pengembalian</h2>
                        <p class="panel-sub">Bawaan: menunggu keputusan dan menunggu bukti. Lokasi pengembalian tidak ditampilkan.</p>
                    </div>
                    <form method="GET" action="/admin/adoption">
                        <input type="hidden" name="tab" value="returns">
                        <select name="status" class="filter-select" onchange="this.form.submit()" aria-label="Status pengembalian">
                            <option value="">Perlu tindakan</option>
                            @foreach($statusOptions as $option)
                                <option value="{{ $option }}" @selected($status === $option)>{{ $L::label('return', $option) }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                @if($returns->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Kucing</th>
                                <th>Adopter</th>
                                <th>Jenis</th>
                                <th>Diajukan (WIB)</th>
                                <th>Tahap</th>
                                <th style="width: 120px;"></th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($returns as $return)
                                @php
                                    $needsVerify = $return->status === 'APPROVED' && $return->adoption?->status === 'RETURN_EVIDENCE_PENDING';
                                @endphp
                                <tr>
                                    <td><a class="adp-row-link" href="/admin/adoption/returns/{{ $return->id }}">{{ $return->adoption?->cat?->name ?? 'Kucing' }}</a></td>
                                    <td>
                                        <strong>{{ $return->adoption?->adopter?->name ?? 'Pengguna' }}</strong><br>
                                        <span class="panel-sub">{{ $return->adoption?->adopter?->email ?? '-' }}</span>
                                    </td>
                                    <td><span class="badge {{ $L::badge('return_type', $return->type) }}">{{ $L::label('return_type', $return->type) }}</span></td>
                                    <td>{{ $fmt($return->created_at) }}</td>
                                    <td>
                                        @if($needsVerify)
                                            <span class="badge badge-warning">Bukti masuk, perlu diperiksa</span>
                                        @elseif($return->status === 'APPROVED')
                                            <span class="badge badge-info">Menunggu bukti adopter</span>
                                        @else
                                            <span class="badge {{ $L::badge('return', $return->status) }}">{{ $L::label('return', $return->status) }}</span>
                                        @endif
                                    </td>
                                    <td><a href="/admin/adoption/returns/{{ $return->id }}" class="btn btn-neutral btn-sm">Buka</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {!! $paginate($returns, 'pengembalian') !!}
                @else
                    <div class="empty-state">Tidak ada pengembalian yang perlu ditindaklanjuti.</div>
                @endif
            </section>
        @elseif($tab === 'issues')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Antrean kendala</h2>
                        <p class="panel-sub">Kendala tidak menutup adopsi. Tiket darurat dari kucing teradopsi ditangani admin, bukan relawan kampus.</p>
                    </div>
                    <form method="GET" action="/admin/adoption">
                        <input type="hidden" name="tab" value="issues">
                        <select name="status" class="filter-select" onchange="this.form.submit()" aria-label="Status kendala">
                            <option value="">Belum selesai</option>
                            @foreach($statusOptions as $option)
                                <option value="{{ $option }}" @selected($status === $option)>{{ $L::label('issue', $option) }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                @if($issues->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Kucing</th>
                                <th>Kendala</th>
                                <th>Adopter</th>
                                <th>Dilaporkan (WIB)</th>
                                <th>Status</th>
                                <th style="width: 120px;"></th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($issues as $issue)
                                <tr>
                                    <td><a class="adp-row-link" href="/admin/adoption/issues/{{ $issue->id }}">{{ $issue->adoption?->cat?->name ?? 'Kucing' }}</a></td>
                                    <td>
                                        <span class="badge {{ $L::badge('issue_type', $issue->type) }}">{{ $L::label('issue_type', $issue->type) }}</span>
                                        @if($issue->incident_requested)
                                            <span class="badge badge-danger">Minta tiket darurat</span>
                                        @endif
                                    </td>
                                    <td>{{ $issue->adoption?->adopter?->name ?? 'Pengguna' }}</td>
                                    <td>{{ $fmt($issue->created_at) }}</td>
                                    <td><span class="badge {{ $L::badge('issue', $issue->status) }}">{{ $L::label('issue', $issue->status) }}</span></td>
                                    <td><a href="/admin/adoption/issues/{{ $issue->id }}" class="btn btn-neutral btn-sm">Tangani</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {!! $paginate($issues, 'kendala') !!}
                @else
                    <div class="empty-state">Tidak ada kendala dengan status ini.</div>
                @endif
            </section>
        @elseif($tab === 'followups')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Perlu dihubungi manual</h2>
                        <p class="panel-sub">Laporan kondisi terlambat 7 hari atau lebih. Membuka WhatsApp tidak dicatat sebagai pesan terkirim.</p>
                    </div>
                </div>
                @if($overdue->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Kucing</th>
                                <th>Adopter</th>
                                <th>Laporan</th>
                                <th>Terlambat</th>
                                <th style="width: 140px;"></th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($overdue as $row)
                                @php $followup = $row['followup']; @endphp
                                <tr>
                                    <td><strong>{{ $followup->adoption?->cat?->name ?? 'Kucing' }}</strong></td>
                                    <td>
                                        <strong>{{ $followup->adoption?->adopter?->name ?? 'Pengguna' }}</strong><br>
                                        <span class="panel-sub">{{ $followup->adoption?->adopter?->email ?? '-' }}</span>
                                    </td>
                                    <td>Ke-{{ $followup->period_no }}, batas {{ $followup->due_at?->copy()->setTimezone($tz)->format('d M Y') }}</td>
                                    <td><span class="badge badge-danger">{{ $row['days_overdue'] }} hari</span></td>
                                    <td>
                                        @if($row['whatsapp_url'])
                                            <a href="{{ $row['whatsapp_url'] }}" target="_blank" rel="noopener" class="btn btn-emerald btn-sm">WhatsApp</a>
                                        @else
                                            <span class="panel-sub">Nomor belum ada</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state">Tidak ada adopter yang perlu dihubungi manual.</div>
                @endif
            </section>

            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Laporan kondisi masuk</h2>
                        <p class="panel-sub">Terbaru lebih dulu. Laporan terlambat tetap diterima.</p>
                    </div>
                </div>
                @if($followups->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Kucing</th>
                                <th>Laporan</th>
                                <th>Kondisi</th>
                                <th>Dikirim (WIB)</th>
                                <th>Foto</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($followups as $followup)
                                <tr>
                                    <td>
                                        <strong>{{ $followup->adoption?->cat?->name ?? 'Kucing' }}</strong><br>
                                        <span class="panel-sub">{{ $followup->adoption?->adopter?->name ?? 'Pengguna' }}</span>
                                    </td>
                                    <td>
                                        Ke-{{ $followup->period_no }}
                                        <span class="badge {{ $L::badge('followup', $followup->status) }}" style="margin-left:4px;">{{ $L::label('followup', $followup->status) }}</span>
                                    </td>
                                    <td style="max-width: 360px;">
                                        {{ \Illuminate\Support\Str::limit($followup->condition_note ?? '-', 140) }}
                                        @if($followup->issue_note)
                                            <br><span class="panel-sub">Kendala: {{ \Illuminate\Support\Str::limit($followup->issue_note, 100) }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $fmt($followup->submitted_at) }}</td>
                                    <td>
                                        @if($followup->media_id)
                                            <a href="/admin/adoption/media/{{ $followup->media_id }}" target="_blank" rel="noopener" class="btn btn-neutral btn-sm">Lihat</a>
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {!! $paginate($followups, 'laporan') !!}
                @else
                    <div class="empty-state">Belum ada laporan kondisi yang masuk.</div>
                @endif
            </section>
        @elseif($tab === 'cats')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Kucing menunggu penetapan</h2>
                        <p class="panel-sub">Hanya kucing yang berada di kampus. Alasan tercatat di riwayat status kucing.</p>
                    </div>
                </div>
                @if($cats->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Kucing</th>
                                <th>Status adopsi</th>
                                <th style="width: 46%;">Tetapkan siap adopsi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($cats as $cat)
                                <tr>
                                    <td>
                                        <strong>{{ $cat->name }}</strong><br>
                                        <span class="badge badge-neutral mono-code">{{ $cat->unique_code ?? '-' }}</span>
                                    </td>
                                    <td><span class="badge {{ $L::badge('cat', $cat->adoption_status) }}">{{ $L::label('cat', $cat->adoption_status) }}</span></td>
                                    <td>
                                        <form method="POST" action="/admin/adoption/cats/{{ $cat->id }}/set-ready" style="display:flex; gap:8px; align-items:center;">
                                            @csrf
                                            <input type="text" name="reason" required maxlength="1000" class="input-control" placeholder="Alasan, mis. sudah steril dan sehat" style="flex:1; min-width: 180px;" aria-label="Alasan untuk {{ $cat->name }}">
                                            <button type="submit" class="btn btn-success btn-sm">Siap adopsi</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {!! $paginate($cats, 'kucing') !!}
                @else
                    <div class="empty-state">Tidak ada kucing yang menunggu penetapan.</div>
                @endif
            </section>
        @endif
    </main>
</div>
</body>
</html>
