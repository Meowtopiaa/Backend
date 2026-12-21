@php
    use App\Modules\IncidentReport\Controllers\AdminIncidentWebController as UI;
    $titles = [
        'queue' => ['Antrean Insiden', 'Laporan kucing sakit, terluka, agresif, dan meninggal dari sivitas akademika. Urgensi tinggi tampil paling atas.'],
        'caretakers' => ['Relawan Penanganan', 'Daftar relawan yang dapat ditawari tugas penanganan insiden, beserta ketersediaan dan beban tugasnya.'],
        'vets' => ['Kontak Dokter Hewan', 'Klinik atau dokter hewan mitra yang tampil di aplikasi. Isi hanya dengan data mitra yang benar.'],
        'hotspots' => ['Hotspot Insiden', 'Sebaran lokasi insiden per petak sekitar 110 meter untuk melihat area yang paling sering bermasalah.'],
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Meowtopia Admin — CatCare</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&display=swap" rel="stylesheet">
    @if($tab === 'hotspots')
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    @endif
    @include('admin.partials.theme')
    <style>
        .panel + .panel { margin-top: 18px; }
        .panel-sub { font-size: 13px; color: var(--text-muted); margin-top: 2px; }
        .cell-sub { font-size: 12px; color: var(--text-muted); }
        .inline-form { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
        .inline-form .input, .inline-form .select { height: 34px; font-size: 13px; }
        .pagination-wrap { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 14px 20px; border-top: 1px solid var(--border); font-size: 13px; color: var(--text-muted); }
        .pagination-links { display: flex; gap: 6px; flex-wrap: wrap; }
        #hotspotMap { height: 420px; border-radius: 14px; border: 1px solid var(--border); margin: 0 20px 20px; }
        .chip-list { display: flex; gap: 4px; flex-wrap: wrap; }
    </style>
</head>
<body>
@include('admin.partials.sidebar', ['activeNav' => 'incidents-' . $tab])

<div class="main-wrapper">
    <main class="page-content">
        <section class="bento-hero bento-hero--reviews">
            <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3Z"/>
            </svg>
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">CatCare — {{ $titles[$tab][0] }}</h1>
                <p class="bento-hero-sub">{{ $titles[$tab][1] }}</p>
            </div>
        </section>

        @if(request()->filled('notice'))
            <div class="alert alert-success">
                <span>{{ request()->query('notice') }}</span>
                <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
            </div>
        @endif
        @if(request()->filled('error'))
            <div class="alert alert-danger">
                <span>{{ request()->query('error') }}</span>
                <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
            </div>
        @endif

        <section class="stats-grid stats-grid-4" style="margin-bottom: 18px;">
            <a href="/admin/incidents?tab=queue&status=RECEIVED" class="stat-item stat-card-blue" style="text-decoration:none;">
                <div class="stat-top"><span class="stat-label">Menunggu Verifikasi</span></div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['received']) }}</div>
                    <div class="stat-label">Laporan baru masuk</div>
                </div>
            </a>
            <a href="/admin/incidents?tab=queue&status=WAITING_ASSIGNMENT" class="stat-item stat-card-amber" style="text-decoration:none;">
                <div class="stat-top"><span class="stat-label">Menunggu Petugas</span></div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['waiting']) }}</div>
                    <div class="stat-label">Belum ada relawan yang menerima</div>
                </div>
            </a>
            <div class="stat-item stat-card-teal">
                <div class="stat-top"><span class="stat-label">Sedang Ditangani</span></div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['handling']) }}</div>
                    <div class="stat-label">Ditugaskan atau di lapangan</div>
                </div>
            </div>
            <div class="stat-item stat-card-rose">
                <div class="stat-top"><span class="stat-label">Urgensi Tinggi Aktif</span></div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['high_open']) }}</div>
                    <div class="stat-label">{{ number_format($stats['resolved']) }} selesai, menunggu ditutup</div>
                </div>
            </div>
        </section>

        {{-- ============================================================ ANTREAN --}}
        @if($tab === 'queue')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Antrean Tiket</h2>
                        <p class="panel-sub">Default menampilkan tiket yang belum final. Pilih "Semua status" untuk melihat tiket yang sudah ditutup, ditolak, atau duplikat.</p>
                    </div>
                </div>
                <form method="GET" action="/admin/incidents" class="toolbar" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <input type="hidden" name="tab" value="queue">
                    <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Cari kode tiket (INC-...)" class="input" style="max-width: 220px;">
                    <select name="status" class="select" style="max-width: 200px;">
                        <option value="">Belum final</option>
                        <option value="ALL" @selected($filters['status'] === 'ALL')>Semua status</option>
                        @foreach(\App\Modules\IncidentReport\Models\IncidentReport::STATUSES as $s)
                            <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ UI::statusLabel($s) }}</option>
                        @endforeach
                    </select>
                    <select name="urgency" class="select" style="max-width: 160px;">
                        <option value="">Semua urgensi</option>
                        @foreach(\App\Modules\IncidentReport\Models\IncidentReport::URGENCIES as $u)
                            <option value="{{ $u }}" @selected($filters['urgency'] === $u)>{{ UI::urgencyLabel($u) }}</option>
                        @endforeach
                    </select>
                    <select name="category" class="select" style="max-width: 170px;">
                        <option value="">Semua kategori</option>
                        @foreach(\App\Modules\IncidentReport\Models\IncidentReport::REPORTABLE_CATEGORIES as $c)
                            <option value="{{ $c }}" @selected($filters['category'] === $c)>{{ UI::categoryLabel($c) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                    @if($filters['q'] !== '' || $filters['status'] !== '' || $filters['urgency'] !== '' || $filters['category'] !== '')
                        <a href="/admin/incidents?tab=queue" class="btn btn-neutral btn-sm">Reset</a>
                    @endif
                </form>

                @if($incidents->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Tiket</th>
                                <th>Kategori</th>
                                <th>Urgensi</th>
                                <th>Status</th>
                                <th>Kucing</th>
                                <th>Penanggung Jawab</th>
                                <th>Masuk (WIB)</th>
                                <th style="width: 90px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($incidents as $inc)
                                <tr>
                                    <td>
                                        <strong class="mono-code">{{ $inc->ticket_code }}</strong><br>
                                        <span class="cell-sub">Pelapor: {{ $inc->reporter?->name ?? '-' }}</span>
                                        @if($inc->possible_duplicate_of)
                                            <br><span class="badge badge-warning">Potensi duplikat</span>
                                        @endif
                                    </td>
                                    <td>{{ UI::categoryLabel($inc->category) }}</td>
                                    <td><span class="badge {{ UI::urgencyBadge($inc->urgency) }}">{{ UI::urgencyLabel($inc->urgency) }}</span></td>
                                    <td><span class="badge {{ UI::statusBadge($inc->status) }}">{{ UI::statusLabel($inc->status) }}</span></td>
                                    <td>{{ $inc->cat ? $inc->cat->name . ' (' . $inc->cat->unique_code . ')' : '—' }}</td>
                                    <td>
                                        @if($inc->assignee)
                                            {{ $inc->assignee->name }}
                                        @elseif($inc->activeAssignment)
                                            <span class="cell-sub">Ditawarkan ke {{ $inc->activeAssignment->caretaker?->name }}</span>
                                        @else
                                            <span class="cell-sub">Belum ada</span>
                                        @endif
                                    </td>
                                    <td>{{ $inc->created_at?->copy()->setTimezone($tz)->format('d M Y H:i') }}</td>
                                    <td><a href="/admin/incidents/{{ $inc->id }}" class="btn btn-primary btn-sm">Detail</a></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination-wrap">
                        <span>Menampilkan {{ $incidents->firstItem() }}–{{ $incidents->lastItem() }} dari {{ $incidents->total() }} tiket</span>
                        <div class="pagination-links">
                            @if($incidents->onFirstPage())
                                <span class="page-btn disabled">Sebelumnya</span>
                            @else
                                <a href="{{ $incidents->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
                            @endif
                            @if($incidents->hasMorePages())
                                <a href="{{ $incidents->nextPageUrl() }}" class="page-btn">Berikutnya</a>
                            @else
                                <span class="page-btn disabled">Berikutnya</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="empty-state">
                        <div class="empty-state-title">Tidak ada tiket.</div>
                        <p class="empty-state-desc">Belum ada laporan yang sesuai dengan filter saat ini.</p>
                    </div>
                @endif
            </section>

        {{-- ============================================================ RELAWAN --}}
        @elseif($tab === 'caretakers')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Daftarkan Relawan</h2>
                        <p class="panel-sub">Masukkan email akun Meowtopia yang akan menjadi relawan. Ini tidak mengubah role akun; hanya menambahkannya ke daftar penerima tugas.</p>
                    </div>
                </div>
                <form method="POST" action="/admin/incidents/caretakers" class="panel-body">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="c_email">Email akun *</label>
                            <input id="c_email" name="email" type="email" class="input" required placeholder="nama@student.telkomuniversity.ac.id">
                        </div>
                        <div class="field">
                            <label for="c_phone">Nomor telepon</label>
                            <input id="c_phone" name="phone" type="text" class="input" maxlength="30" placeholder="0812...">
                            <span class="field-hint">Hanya terlihat oleh admin.</span>
                        </div>
                        <div class="field">
                            <label for="c_lat">Lokasi biasa (lintang)</label>
                            <input id="c_lat" name="lat" type="number" step="any" class="input" placeholder="-6.9733">
                        </div>
                        <div class="field">
                            <label for="c_lng">Lokasi biasa (bujur)</label>
                            <input id="c_lng" name="lng" type="number" step="any" class="input" placeholder="107.6304">
                            <span class="field-hint">Dipakai untuk mengurutkan kandidat terdekat.</span>
                        </div>
                    </div>
                    @if($territories->isNotEmpty())
                        <div class="field" style="margin-top: 10px;">
                            <label>Wilayah tugas</label>
                            <div class="chip-list">
                                @foreach($territories as $t)
                                    <label class="badge badge-neutral" style="cursor:pointer;">
                                        <input type="checkbox" name="territory_ids[]" value="{{ $t->id }}"> {{ $t->name }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div style="margin-top: 14px;">
                        <button type="submit" class="btn btn-primary btn-sm">Daftarkan Relawan</button>
                    </div>
                </form>
            </section>

            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Relawan Terdaftar</h2>
                        <p class="panel-sub">Relawan yang tidak tersedia tetap bisa ditugaskan, tetapi admin wajib mengisi alasan override.</p>
                    </div>
                </div>
                @if($caretakers->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Relawan</th>
                                <th>Ketersediaan &amp; Telepon</th>
                                <th>Tugas Aktif</th>
                                <th style="width: 120px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($caretakers as $c)
                                <tr>
                                    <td>
                                        <strong>{{ $c['name'] ?? '-' }}</strong><br>
                                        <span class="cell-sub">{{ $c['email'] ?? '-' }}</span>
                                    </td>
                                    <td>
                                        <form method="POST" action="/admin/incidents/caretakers/{{ $c['user_id'] }}/update" class="inline-form">
                                            @csrf
                                            <select name="is_available" class="select" style="max-width: 150px;">
                                                <option value="1" @selected($c['is_available'])>Tersedia</option>
                                                <option value="0" @selected(!$c['is_available'])>Tidak tersedia</option>
                                            </select>
                                            <input type="text" name="phone" value="{{ $c['phone'] }}" class="input" style="max-width: 150px;" placeholder="Telepon">
                                            <button type="submit" class="btn btn-neutral btn-sm">Simpan</button>
                                        </form>
                                    </td>
                                    <td><span class="badge {{ $c['active_task_count'] > 0 ? 'badge-warning' : 'badge-neutral' }}">{{ $c['active_task_count'] }} tugas</span></td>
                                    <td>
                                        <form method="POST" action="/admin/incidents/caretakers/{{ $c['user_id'] }}/delete" onsubmit="return confirm('Hapus {{ addslashes($c['name'] ?? 'relawan') }} dari daftar relawan? Riwayat penugasannya tetap tersimpan.');">
                                            @csrf
                                            <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state">
                        <div class="empty-state-title">Belum ada relawan.</div>
                        <p class="empty-state-desc">Tanpa relawan, tiket tetap berada di antrean dan dapat ditangani langsung oleh admin.</p>
                    </div>
                @endif
            </section>

        {{-- ============================================================ DOKTER HEWAN --}}
        @elseif($tab === 'vets')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Tambah Kontak Dokter Hewan</h2>
                        <p class="panel-sub">Kontak aktif langsung tampil di menu Kontak Dokter Hewan pada aplikasi.</p>
                    </div>
                </div>
                <form method="POST" action="/admin/incidents/vets" class="panel-body">
                    @csrf
                    <div class="form-grid">
                        <div class="field"><label for="v_name">Nama klinik / dokter *</label><input id="v_name" name="name" type="text" class="input" required maxlength="150"></div>
                        <div class="field"><label for="v_address">Alamat</label><input id="v_address" name="address" type="text" class="input" maxlength="255"></div>
                        <div class="field"><label for="v_phone">Telepon</label><input id="v_phone" name="phone" type="text" class="input" maxlength="30"></div>
                        <div class="field"><label for="v_wa">WhatsApp</label><input id="v_wa" name="whatsapp" type="text" class="input" maxlength="30"></div>
                        <div class="field"><label for="v_hours">Jam buka</label><input id="v_hours" name="open_hours" type="text" class="input" maxlength="150" placeholder="Senin–Sabtu 08.00–17.00"></div>
                        <div class="field"><label for="v_lat">Lintang</label><input id="v_lat" name="lat" type="number" step="any" class="input"></div>
                        <div class="field"><label for="v_lng">Bujur</label><input id="v_lng" name="lng" type="number" step="any" class="input"></div>
                    </div>
                    <div style="margin-top: 14px;"><button type="submit" class="btn btn-primary btn-sm">Simpan Kontak</button></div>
                </form>
            </section>

            <section class="panel">
                <div class="panel-header"><div><h2 class="panel-title">Kontak Terdaftar</h2></div></div>
                @if($vets->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr><th>Nama</th><th>Kontak</th><th>Jam Buka</th><th>Status</th><th style="width: 200px;">Aksi</th></tr>
                            </thead>
                            <tbody>
                            @foreach($vets as $v)
                                <tr>
                                    <td><strong>{{ $v->name }}</strong><br><span class="cell-sub">{{ $v->address ?? '-' }}</span></td>
                                    <td>{{ $v->phone ?? '-' }}<br><span class="cell-sub">WA: {{ $v->whatsapp ?? '-' }}</span></td>
                                    <td>{{ $v->open_hours ?? '-' }}</td>
                                    <td><span class="badge {{ $v->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $v->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                    <td>
                                        <div class="inline-form">
                                            <form method="POST" action="/admin/incidents/vets/{{ $v->id }}/update">
                                                @csrf
                                                <input type="hidden" name="is_active" value="{{ $v->is_active ? 0 : 1 }}">
                                                <button type="submit" class="btn btn-neutral btn-sm">{{ $v->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                            </form>
                                            <form method="POST" action="/admin/incidents/vets/{{ $v->id }}/delete" onsubmit="return confirm('Hapus kontak {{ addslashes($v->name) }}?');">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state">
                        <div class="empty-state-title">Belum ada kontak dokter hewan.</div>
                        <p class="empty-state-desc">Aplikasi menampilkan daftar kosong sampai ada data mitra yang benar.</p>
                    </div>
                @endif
            </section>

        {{-- ============================================================ HOTSPOT --}}
        @else
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Sebaran Insiden {{ $filters['days'] }} Hari Terakhir</h2>
                        <p class="panel-sub">{{ number_format($hotspots['total']) }} insiden (tanpa yang ditolak atau duplikat). Lingkaran makin besar berarti makin banyak insiden di petak itu.</p>
                    </div>
                    <form method="GET" action="/admin/incidents" class="inline-form">
                        <input type="hidden" name="tab" value="hotspots">
                        <select name="days" class="select" onchange="this.form.submit()">
                            @foreach([7, 30, 90, 365] as $d)
                                <option value="{{ $d }}" @selected($filters['days'] === $d)>{{ $d }} hari</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                <div id="hotspotMap"></div>
                @if(count($hotspots['cells']) > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead><tr><th>Titik Tengah Petak</th><th>Total</th><th>Belum Selesai</th><th>Kategori</th></tr></thead>
                            <tbody>
                            @foreach($hotspots['cells'] as $cell)
                                <tr>
                                    <td class="mono-code">{{ $cell['lat'] }}, {{ $cell['lng'] }}</td>
                                    <td><span class="badge badge-info">{{ $cell['count'] }}</span></td>
                                    <td>{{ $cell['open_count'] }}</td>
                                    <td>
                                        <div class="chip-list">
                                            @foreach($cell['categories'] as $cat => $n)
                                                <span class="badge badge-neutral">{{ UI::categoryLabel($cat) }}: {{ $n }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state"><div class="empty-state-title">Belum ada insiden pada periode ini.</div></div>
                @endif
            </section>
            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
            <script>
                (function () {
                    const cells = @json($hotspots['cells']);
                    const map = L.map('hotspotMap').setView([-6.9733, 107.6304], 16);
                    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        maxZoom: 19, attribution: '&copy; OpenStreetMap'
                    }).addTo(map);
                    const bounds = [];
                    cells.forEach(function (c) {
                        L.circle([c.lat, c.lng], {
                            radius: 25 + c.count * 12,
                            color: c.open_count > 0 ? '#dc2626' : '#16a34a',
                            fillOpacity: 0.35
                        }).bindPopup(c.count + ' insiden, ' + c.open_count + ' belum selesai').addTo(map);
                        bounds.push([c.lat, c.lng]);
                    });
                    if (bounds.length > 1) { map.fitBounds(bounds, { padding: [40, 40], maxZoom: 17 }); }
                    else if (bounds.length === 1) { map.setView(bounds[0], 17); }
                })();
            </script>
        @endif
    </main>
</div>
</body>
</html>
