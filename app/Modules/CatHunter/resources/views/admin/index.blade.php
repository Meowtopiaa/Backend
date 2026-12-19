<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Meowtopia Admin — CatHunter</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&display=swap" rel="stylesheet">
    @include('admin.partials.theme')
    <style>
        .panel + .panel {
            margin-top: 18px;
        }
        .panel-sub {
            font-size: 13px;
            color: var(--text-muted);
            margin-top: 2px;
        }
        .filter-input, .filter-select {
            height: 38px;
            padding: 0 12px;
            border-radius: 10px;
            border: 1px solid var(--border-strong);
            background: var(--surface);
            color: var(--text-primary);
            font-size: 13px;
        }
        .empty-state {
            text-align: center;
            padding: 36px 16px;
            color: var(--text-muted);
            font-size: 14px;
        }
        .pagination-wrap {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding: 14px 20px;
            border-top: 1px solid var(--border);
            font-size: 13px;
            color: var(--text-muted);
        }
        .pagination-links {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
        }
    </style>
</head>
<body>
@include('admin.partials.sidebar', [
    'activeNav' => 'cathunter-' . $tab,
])

<div class="main-wrapper">
    <main class="page-content">
        <section class="bento-hero bento-hero--cats">
            <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
            </svg>
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">CatHunter — Meowtopia Game</h1>
                <p class="bento-hero-sub">Pantau aktivitas permainan, keaktifan populasi kucing di 4 zona kampus, log pertemuan, dan moderasi nama permanen.</p>
            </div>
        </section>

        @if(request()->filled('notice'))
            <div class="alert alert-success">
                <span>{{ request()->query('notice') }}</span>
                <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
            </div>
        @endif

        {{-- KPI CARDS --}}
        <section class="stats-grid stats-grid-4" style="margin-bottom: 18px;">
            <div class="stat-item stat-card-orange">
                <div class="stat-top">
                    <span class="stat-label">Total Pertemuan</span>
                </div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['total_encounters']) }}</div>
                    <div class="stat-label">Hari ini (WIB): {{ number_format($stats['today_encounters']) }}</div>
                </div>
            </div>
            <div class="stat-item stat-card-teal">
                <div class="stat-top">
                    <span class="stat-label">Pemain Aktif</span>
                </div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['active_players']) }}</div>
                    <div class="stat-label">Memiliki koleksi Cat-Dex</div>
                </div>
            </div>
            <div class="stat-item stat-card-violet">
                <div class="stat-top">
                    <span class="stat-label">Nama Permanen</span>
                </div>
                <div class="stat-body">
                    <div class="stat-value">{{ number_format($stats['named_cats']) }} / {{ number_format($stats['total_cats']) }}</div>
                    <div class="stat-label">Kucing sudah dinamai pemain</div>
                </div>
            </div>
            <div class="stat-item stat-card-amber">
                <div class="stat-top">
                    <span class="stat-label">Zona Teraktif</span>
                </div>
                <div class="stat-body">
                    <div class="stat-value" style="font-size: 20px;">{{ $mostActiveZone['name'] ?? '-' }}</div>
                    <div class="stat-label">{{ number_format($mostActiveZone['encounters_count'] ?? 0) }} pertemuan tercatat</div>
                </div>
            </div>
        </section>

        @if($tab === 'overview')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Statistik 4 Zona Kampus</h2>
                        <p class="panel-sub">Sebaran kucing, total pertemuan, dan pemain unik pada masing-masing zona Telkom University.</p>
                    </div>
                </div>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Zona</th>
                            <th>Landmark</th>
                            <th>Jumlah Kucing</th>
                            <th>Total Pertemuan</th>
                            <th>Pemain Unik</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($zoneStats as $zone)
                            <tr>
                                <td>
                                    <strong>{{ $zone['name'] }}</strong>
                                    <span class="badge badge-neutral" style="margin-left: 6px;">{{ $zone['code'] }}</span>
                                </td>
                                <td>{{ $zone['landmark'] }}</td>
                                <td>{{ number_format($zone['cats_count']) }}</td>
                                <td><span class="badge badge-info">{{ number_format($zone['encounters_count']) }}x</span></td>
                                <td>{{ number_format($zone['players_count']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @elseif($tab === 'encounters')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Log Pertemuan Kucing (WIB)</h2>
                        <p class="panel-sub">Riwayat sesi mengelus 2 fase yang selesai untuk memantau keaktifan populasi kucing.</p>
                    </div>
                </div>

                <div class="toolbar">
                    <form method="GET" action="/admin/cat-hunter" class="filter-row" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
                        <input type="hidden" name="tab" value="encounters">
                        <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Cari nama kucing, kode QR, atau pemain..." class="filter-input" style="min-width: 240px;">
                        <select name="zone" class="filter-select">
                            <option value="">Semua Zona</option>
                            @foreach($zones as $zCode => $zData)
                                <option value="{{ $zCode }}" {{ $filters['zone'] === $zCode ? 'selected' : '' }}>{{ $zData['name'] }}</option>
                            @endforeach
                        </select>
                        <input type="date" name="date" value="{{ $filters['date'] }}" class="filter-input">
                        <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                        @if($filters['search'] !== '' || $filters['zone'] !== '' || $filters['date'] !== '')
                            <a href="/admin/cat-hunter?tab=encounters" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                @if($encounters && $encounters->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Waktu (WIB)</th>
                                <th>Pemain</th>
                                <th>Kucing</th>
                                <th>Kode QR</th>
                                <th>Teritori</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($encounters as $enc)
                                <tr>
                                    <td>{{ $enc->scanned_at?->copy()->setTimezone($timezone)->format('d M Y H:i:s') }}</td>
                                    <td>
                                        <strong>{{ $enc->user?->name ?? 'Pengguna' }}</strong><br>
                                        <span class="panel-sub">{{ $enc->user?->email ?? '-' }}</span>
                                    </td>
                                    <td>{{ $enc->cat?->name ?? '-' }}</td>
                                    <td><span class="badge badge-neutral mono-code">{{ $enc->cat?->unique_code ?? '-' }}</span></td>
                                    <td>{{ $enc->cat?->territory?->name ?? '-' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination-wrap">
                        <span>Menampilkan {{ $encounters->firstItem() }}–{{ $encounters->lastItem() }} dari {{ $encounters->total() }} pertemuan</span>
                        <div class="pagination-links">
                            @if($encounters->onFirstPage())
                                <span class="page-btn disabled">Sebelumnya</span>
                            @else
                                <a href="{{ $encounters->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
                            @endif

                            @if($encounters->hasMorePages())
                                <a href="{{ $encounters->nextPageUrl() }}" class="page-btn">Berikutnya</a>
                            @else
                                <span class="page-btn disabled">Berikutnya</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="empty-state">Belum ada log pertemuan yang sesuai dengan filter.</div>
                @endif
            </section>
        @elseif($tab === 'dex')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Kucing dengan Nama Permanen</h2>
                        <p class="panel-sub">Kucing yang sudah dinamai permanen setelah 5x pertemuan. Admin dapat me-reset nama jika melanggar aturan.</p>
                    </div>
                </div>

                <div class="toolbar">
                    <form method="GET" action="/admin/cat-hunter" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                        <input type="hidden" name="tab" value="dex">
                        <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Cari nama / kode kucing..." class="filter-input" style="min-width: 240px;">
                        <button type="submit" class="btn btn-primary btn-sm">Cari</button>
                        @if($filters['search'] !== '')
                            <a href="/admin/cat-hunter?tab=dex" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                @if($namedCats->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Nama Permanen</th>
                                <th>Kode QR</th>
                                <th>Teritori</th>
                                <th>Status</th>
                                <th style="width: 140px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($namedCats as $cat)
                                <tr>
                                    <td><strong>{{ $cat->name }}</strong></td>
                                    <td><span class="badge badge-neutral mono-code">{{ $cat->unique_code }}</span></td>
                                    <td>{{ $cat->territory?->name ?? '-' }}</td>
                                    <td><span class="badge badge-success">Terkunci Permanen</span></td>
                                    <td>
                                        <form method="POST" action="/admin/cat-hunter/cats/{{ $cat->id }}/reset-name" onsubmit="return confirm('Reset nama permanen kucing {{ addslashes($cat->name) }} kembali ke kode default?');">
                                            @csrf
                                            <button type="submit" class="btn btn-danger btn-sm">Reset Nama</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state">Belum ada kucing yang memiliki nama permanen.</div>
                @endif
            </section>

            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Statistik &amp; Gelar Pemain (Top 50)</h2>
                        <p class="panel-sub">Ringkasan koleksi Cat-Dex, total pertemuan, avatar favorit, dan gelar pemain.</p>
                    </div>
                </div>

                @if($playerStats->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Pemain</th>
                                <th>Kucing Dikoleksi</th>
                                <th>Total Pertemuan</th>
                                <th>Gelar</th>
                                <th>Avatar Favorit</th>
                                <th>Aktivitas Terakhir (WIB)</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($playerStats as $player)
                                <tr>
                                    <td>
                                        <strong>{{ $player['user_name'] }}</strong><br>
                                        <span class="panel-sub">{{ $player['user_email'] }}</span>
                                    </td>
                                    <td>{{ number_format($player['cats_collected']) }}</td>
                                    <td><span class="badge badge-info">{{ number_format($player['total_encounters']) }}x</span></td>
                                    <td><span class="badge badge-warning">{{ $player['title'] }}</span></td>
                                    <td>{{ $player['avatar_cat'] }}</td>
                                    <td>{{ $player['last_active'] }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="empty-state">Belum ada pemain yang tercatat di Cat-Dex.</div>
                @endif
            </section>
        @endif
    </main>
</div>
</body>
</html>
