<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Meowtopia Admin: CatSocial</title>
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
        .post-content-preview {
            max-width: 380px;
            white-space: pre-line;
            line-height: 1.45;
            color: var(--text-primary);
        }
        .post-thumb {
            width: 68px;
            height: 68px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid var(--border);
            display: block;
            margin-top: 6px;
        }
        .media-picker-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .media-preview-box {
            margin-top: 10px;
            display: none;
            align-items: center;
            gap: 12px;
            padding: 10px;
            border-radius: 12px;
            border: 1px solid var(--border);
            background: var(--surface-subtle);
            width: fit-content;
        }
        .media-preview-box img {
            width: 76px;
            height: 76px;
            object-fit: cover;
            border-radius: 8px;
        }
        .action-stack {
            display: flex;
            flex-direction: column;
            gap: 6px;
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
        .nav-stat-card {
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            min-height: 58px;
            padding: 14px 16px;
            text-decoration: none;
            color: var(--text-primary);
            font-weight: 700;
            font-size: 14.5px;
            cursor: pointer;
            transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease, background 0.15s ease;
        }
        .nav-stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(28, 25, 23, 0.08);
        }
        .nav-stat-card.is-active {
            background: var(--primary);
            border-color: var(--primary);
            color: #FFFFFF;
            box-shadow: 0 8px 22px rgba(234, 88, 12, 0.22);
        }
    </style>
</head>
<body>
@include('admin.partials.sidebar', [
    'activeNav' => 'social',
])

<div class="main-wrapper">
    <main class="page-content">
        <section class="bento-hero bento-hero--cats">
            <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
            </svg>
            <div class="bento-hero-left">
                <h1 class="bento-hero-title">CatSocial Komunitas &amp; Moderasi</h1>
                <p class="bento-hero-sub">Buat postingan lengkap dengan foto, lokasi, dan tag kucing, serta moderasi postingan, komentar, ulasan katalog, dan akun pengguna.</p>
            </div>
        </section>

        @if(session('notice'))
            <div class="alert alert-success">
                <span>{{ session('notice') }}</span>
                <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
            </div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                <span>{{ $errors->first() }}</span>
                <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
            </div>
        @endif

        {{-- KARTU NAVIGASI MODUL SOCIAL --}}
        <section class="stats-grid stats-grid-4" style="margin-bottom: 18px;">
            <a href="/admin/social?tab=posts" class="stat-item stat-card-orange nav-stat-card {{ $tab === 'posts' ? 'is-active' : '' }}">
                Postingan Timeline
            </a>
            <a href="/admin/social?tab=post-comments" class="stat-item stat-card-orange nav-stat-card {{ $tab === 'post-comments' ? 'is-active' : '' }}">
                Komentar &amp; Balasan
            </a>
            <a href="/admin/social?tab=cat-comments" class="stat-item stat-card-orange nav-stat-card {{ $tab === 'cat-comments' ? 'is-active' : '' }}">
                Ulasan Katalog
            </a>
            <a href="/admin/social?tab=users" class="stat-item stat-card-orange nav-stat-card {{ $tab === 'users' ? 'is-active' : '' }}">
                Moderasi User
            </a>
        </section>

        @if($tab === 'posts')
            {{-- FORM BUAT POSTINGAN / PENGUMUMAN LENGKAP --}}
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Buat Postingan / Pengumuman Komunitas</h2>
                        <p class="panel-sub">Mendukung foto (galeri / kamera), tag lokasi kampus, tag kucing, dan opsi promosi di timeline.</p>
                    </div>
                </div>
                <div class="panel-body">
                    <form method="POST" action="{{ route('admin.social.posts.store') }}" enctype="multipart/form-data">
                        @csrf
                        <div class="form-grid" style="margin-bottom: 14px;">
                            <div class="field">
                                <label class="field-label" for="spot_text">Tag Lokasi / Spot</label>
                                <input
                                    id="spot_text"
                                    type="text"
                                    name="spot_text"
                                    list="campus-spots"
                                    value="{{ old('spot_text', 'Telkom University') }}"
                                    maxlength="120"
                                    placeholder="Pilih atau ketik lokasi (mis. TULT, GKU, Kantin)..."
                                    class="input"
                                >
                                <datalist id="campus-spots">
                                    <option value="Telkom University">
                                    @foreach($territories as $t)
                                        <option value="{{ $t->code }} — {{ $t->name }}">
                                    @endforeach
                                </datalist>
                            </div>

                            <div class="field">
                                <label class="field-label" for="cat_tag">Tag Kucing</label>
                                <select id="cat_tag" name="cat_tag" class="select">
                                    <option value="">Umum / Tanpa Tag Kucing</option>
                                    <option value="unregistered" {{ old('cat_tag') === 'unregistered' ? 'selected' : '' }}>
                                        Tanpa Kalung · Belum Terdaftar
                                    </option>
                                    @foreach($cats as $cat)
                                        <option value="{{ $cat->id }}" {{ old('cat_tag') === $cat->id ? 'selected' : '' }}>
                                            {{ $cat->name }} ({{ $cat->unique_code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="field" style="margin-bottom: 14px;">
                            <label class="field-label">Foto Postingan (Opsional · Maks. 5MB)</label>
                            <input id="media_file_input" type="file" name="media_file" accept="image/*" style="display: none;">
                            <input id="media_camera_input" type="file" accept="image/*" capture="environment" style="display: none;">
                            <div class="media-picker-row">
                                <button type="button" class="btn btn-neutral btn-sm" onclick="document.getElementById('media_file_input').click()">
                                    Pilih dari Galeri
                                </button>
                                <button type="button" class="btn btn-edit btn-sm" onclick="openCameraCapture()">
                                    Ambil dari Kamera
                                </button>
                                <span id="media_file_name" class="field-hint">Belum ada foto dipilih.</span>
                            </div>
                            <div id="webcam_box" style="display:none; margin-top:10px; padding:12px; border-radius:12px; border:1px solid var(--border); background:var(--surface-subtle); max-width:360px;">
                                <video id="webcam_video" autoplay playsinline style="width:100%; border-radius:8px; background:#000; display:block;"></video>
                                <canvas id="webcam_canvas" style="display:none;"></canvas>
                                <div style="display:flex; gap:8px; margin-top:8px;">
                                    <button type="button" class="btn btn-primary btn-sm" onclick="captureWebcamPhoto()">Ambil Foto</button>
                                    <button type="button" class="btn btn-neutral btn-sm" onclick="closeWebcam()">Tutup Kamera</button>
                                </div>
                            </div>
                            <div id="media_preview_box" class="media-preview-box">
                                <img id="media_preview_img" src="" alt="Preview foto">
                                <div>
                                    <div style="font-size: 12.5px; font-weight: 600;" id="media_preview_label">Foto siap diunggah</div>
                                    <button type="button" class="btn btn-danger btn-sm" style="margin-top: 6px;" onclick="clearSelectedMedia()">Hapus Foto</button>
                                </div>
                            </div>
                        </div>

                        <div class="field" style="margin-bottom: 14px;">
                            <label class="field-label" for="content">Isi Postingan / Pengumuman</label>
                            <textarea
                                id="content"
                                name="content"
                                rows="3"
                                maxlength="2000"
                                required
                                placeholder="Tulis cerita, update kondisi kucing, atau pengumuman untuk komunitas Meowtopia..."
                                class="textarea"
                            >{{ old('content') }}</textarea>
                        </div>

                        <div class="field" style="margin-bottom: 16px;">
                            <label style="display:flex; align-items:center; gap:8px; font-size:13px; font-weight:600; color:var(--text-primary); cursor:pointer;">
                                <input type="hidden" name="is_promoted" value="0">
                                <input type="checkbox" name="is_promoted" value="1" {{ old('is_promoted', '1') ? 'checked' : '' }}>
                                Promosikan (selipkan sebagai pengumuman di feed komunitas)
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary">Terbitkan Postingan</button>
                    </form>
                </div>
            </section>

            {{-- DAFTAR POSTINGAN KOMUNITAS --}}
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Moderasi Postingan Timeline</h2>
                        <p class="panel-sub">Kelola status promosi dan moderasi (hapus / pulihkan) seluruh postingan timeline.</p>
                    </div>
                </div>

                <div class="toolbar">
                    <form method="GET" action="/admin/social" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
                        <input type="hidden" name="tab" value="posts">
                        <input
                            type="text"
                            name="search"
                            value="{{ $filters['search'] }}"
                            placeholder="Cari isi postingan, lokasi, atau penulis..."
                            class="filter-input"
                            style="min-width: 240px;"
                        >
                        <select name="promoted" class="filter-select">
                            <option value="">Semua Promosi</option>
                            <option value="1" {{ $filters['promoted'] === '1' ? 'selected' : '' }}>Dipromosikan</option>
                            <option value="0" {{ $filters['promoted'] === '0' ? 'selected' : '' }}>Reguler</option>
                        </select>
                        <select name="status" class="filter-select">
                            <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Aktif</option>
                            <option value="trashed" {{ $filters['status'] === 'trashed' ? 'selected' : '' }}>Dihapus (Arsip)</option>
                            <option value="all" {{ $filters['status'] === 'all' ? 'selected' : '' }}>Semua</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                        @if($filters['search'] !== '' || $filters['promoted'] !== '' || $filters['status'] !== 'active')
                            <a href="/admin/social?tab=posts" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                @if($posts && $posts->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Penulis</th>
                                <th>Konten &amp; Foto</th>
                                <th>Kucing / Lokasi</th>
                                <th>Interaksi</th>
                                <th>Status</th>
                                <th>Waktu (WIB)</th>
                                <th style="width: 175px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($posts as $post)
                                @php
                                    $photoUrl = $post->media_id ? $mediaService->getUrl($post->media_id) : null;
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $post->author?->name ?? 'Pengguna' }}</strong><br>
                                        <span class="panel-sub">{{ $post->author?->email ?? '-' }}</span>
                                        @if($post->author && !$post->author->is_active)
                                            <div style="margin-top: 4px;"><span class="badge badge-danger">User Nonaktif</span></div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="post-content-preview">{{ \Illuminate\Support\Str::limit($post->content, 180) }}</div>
                                        @if($photoUrl)
                                            <img src="{{ $photoUrl }}" alt="Foto postingan" class="post-thumb">
                                        @endif
                                    </td>
                                    <td>
                                        @if($post->cat)
                                            <strong>{{ $post->cat->name }}</strong><br>
                                            <span class="badge badge-neutral mono-code">{{ $post->cat->unique_code }}</span>
                                        @elseif($post->is_unregistered_cat)
                                            <span class="badge badge-warning">Tanpa Kalung</span>
                                        @else
                                            <span class="panel-sub">Umum</span>
                                        @endif
                                        @if($post->spot_text)
                                            <div class="panel-sub" style="margin-top: 4px;">{{ $post->spot_text }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="badge-group">
                                            <span class="badge badge-neutral">{{ number_format($post->likes_count) }} suka</span>
                                            <span class="badge badge-neutral">{{ number_format($post->comments_count) }} komentar</span>
                                            <span class="badge badge-neutral">{{ number_format($post->shares_count) }} share</span>
                                        </div>
                                    </td>
                                    <td>
                                        @if($post->trashed())
                                            <span class="badge badge-danger">Dihapus</span>
                                        @elseif($post->is_promoted)
                                            <span class="badge badge-success">Dipromosikan</span>
                                        @else
                                            <span class="badge badge-neutral">Reguler</span>
                                        @endif
                                    </td>
                                    <td>{{ $post->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                                    <td>
                                        <div class="action-stack">
                                            @if($post->trashed())
                                                <form method="POST" action="{{ route('admin.social.posts.restore', $post->id) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-success btn-sm">Pulihkan</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('admin.social.posts.toggle-promote', $post->id) }}">
                                                    @csrf
                                                    @if($post->is_promoted)
                                                        <button type="submit" class="btn btn-neutral btn-sm">Batalkan Promosi</button>
                                                    @else
                                                        <button type="submit" class="btn btn-edit btn-sm">Promosikan</button>
                                                    @endif
                                                </form>
                                                <form method="POST" action="{{ route('admin.social.posts.delete', $post->id) }}" onsubmit="return confirm('Hapus postingan ini dari feed?');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination-wrap">
                        <span>Menampilkan {{ $posts->firstItem() }}–{{ $posts->lastItem() }} dari {{ $posts->total() }} postingan</span>
                        <div class="pagination-links">
                            @if($posts->onFirstPage())
                                <span class="page-btn disabled">Sebelumnya</span>
                            @else
                                <a href="{{ $posts->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
                            @endif

                            @if($posts->hasMorePages())
                                <a href="{{ $posts->nextPageUrl() }}" class="page-btn">Berikutnya</a>
                            @else
                                <span class="page-btn disabled">Berikutnya</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="empty-state">Belum ada postingan komunitas yang sesuai dengan filter.</div>
                @endif
            </section>
        @elseif($tab === 'post-comments')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Moderasi Komentar &amp; Balasan Timeline</h2>
                        <p class="panel-sub">Pantau dan moderasi komentar maupun balasan pada postingan feed komunitas.</p>
                    </div>
                </div>

                <div class="toolbar">
                    <form method="GET" action="/admin/social" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
                        <input type="hidden" name="tab" value="post-comments">
                        <input
                            type="text"
                            name="search"
                            value="{{ $filters['search'] }}"
                            placeholder="Cari isi komentar atau penulis..."
                            class="filter-input"
                            style="min-width: 260px;"
                        >
                        <select name="status" class="filter-select">
                            <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Aktif</option>
                            <option value="trashed" {{ $filters['status'] === 'trashed' ? 'selected' : '' }}>Dihapus (Arsip)</option>
                            <option value="all" {{ $filters['status'] === 'all' ? 'selected' : '' }}>Semua</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                        @if($filters['search'] !== '' || $filters['status'] !== 'active')
                            <a href="/admin/social?tab=post-comments" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                @if($postComments && $postComments->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Penulis</th>
                                <th>Tipe</th>
                                <th>Isi Komentar / Balasan</th>
                                <th>Postingan Induk</th>
                                <th>Waktu (WIB)</th>
                                <th style="width: 140px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($postComments as $comment)
                                <tr>
                                    <td>
                                        <strong>{{ $comment->author?->name ?? 'Pengguna' }}</strong><br>
                                        <span class="panel-sub">{{ $comment->author?->email ?? '-' }}</span>
                                    </td>
                                    <td>
                                        @if($comment->parent_id)
                                            <span class="badge badge-info">Balasan</span>
                                        @else
                                            <span class="badge badge-neutral">Komentar</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="post-content-preview">{{ $comment->content }}</div>
                                        @if($comment->parent)
                                            <div class="panel-sub" style="margin-top: 4px;">Membalas: "{{ \Illuminate\Support\Str::limit($comment->parent->content, 70) }}"</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="panel-sub">{{ \Illuminate\Support\Str::limit($comment->post?->content ?? '-', 80) }}</span>
                                    </td>
                                    <td>{{ $comment->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                                    <td>
                                        @if($comment->trashed())
                                            <form method="POST" action="{{ route('admin.social.post-comments.restore', $comment->id) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-sm">Pulihkan</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.social.post-comments.delete', $comment->id) }}" onsubmit="return confirm('Hapus komentar ini?');">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination-wrap">
                        <span>Menampilkan {{ $postComments->firstItem() }}–{{ $postComments->lastItem() }} dari {{ $postComments->total() }} komentar</span>
                        <div class="pagination-links">
                            @if($postComments->onFirstPage())
                                <span class="page-btn disabled">Sebelumnya</span>
                            @else
                                <a href="{{ $postComments->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
                            @endif
                            @if($postComments->hasMorePages())
                                <a href="{{ $postComments->nextPageUrl() }}" class="page-btn">Berikutnya</a>
                            @else
                                <span class="page-btn disabled">Berikutnya</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="empty-state">Belum ada komentar atau balasan timeline yang sesuai dengan filter.</div>
                @endif
            </section>
        @elseif($tab === 'cat-comments')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Moderasi Ulasan &amp; Balasan Katalog Kucing</h2>
                        <p class="panel-sub">Menghapus atau memulihkan ulasan utama akan otomatis memperbarui ringkasan AI Overview kucing terkait.</p>
                    </div>
                </div>

                <div class="toolbar">
                    <form method="GET" action="/admin/social" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
                        <input type="hidden" name="tab" value="cat-comments">
                        <input
                            type="text"
                            name="search"
                            value="{{ $filters['search'] }}"
                            placeholder="Cari isi ulasan, nama kucing, atau penulis..."
                            class="filter-input"
                            style="min-width: 260px;"
                        >
                        <select name="status" class="filter-select">
                            <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Aktif</option>
                            <option value="trashed" {{ $filters['status'] === 'trashed' ? 'selected' : '' }}>Dihapus (Arsip)</option>
                            <option value="all" {{ $filters['status'] === 'all' ? 'selected' : '' }}>Semua</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                        @if($filters['search'] !== '' || $filters['status'] !== 'active')
                            <a href="/admin/social?tab=cat-comments" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                @if($catComments && $catComments->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Penulis</th>
                                <th>Kucing</th>
                                <th>Tipe</th>
                                <th>Isi Ulasan / Balasan</th>
                                <th>Waktu (WIB)</th>
                                <th style="width: 140px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($catComments as $comment)
                                <tr>
                                    <td>
                                        <strong>{{ $comment->author?->name ?? 'Pengguna' }}</strong><br>
                                        <span class="panel-sub">{{ $comment->author?->email ?? '-' }}</span>
                                    </td>
                                    <td>
                                        <strong>{{ $comment->cat?->name ?? '-' }}</strong><br>
                                        @if($comment->cat?->unique_code)
                                            <span class="badge badge-neutral mono-code">{{ $comment->cat->unique_code }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($comment->parent_id)
                                            <span class="badge badge-info">Balasan Katalog</span>
                                        @else
                                            <span class="badge badge-neutral">Ulasan Katalog</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="post-content-preview">{{ $comment->content }}</div>
                                        @if($comment->parent)
                                            <div class="panel-sub" style="margin-top: 4px;">Membalas: "{{ \Illuminate\Support\Str::limit($comment->parent->content, 70) }}"</div>
                                        @endif
                                    </td>
                                    <td>{{ $comment->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                                    <td>
                                        @if($comment->trashed())
                                            <form method="POST" action="{{ route('admin.social.cat-comments.restore', $comment->id) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-sm">Pulihkan</button>
                                            </form>
                                        @else
                                            <form method="POST" action="{{ route('admin.social.cat-comments.delete', $comment->id) }}" onsubmit="return confirm('Hapus ulasan katalog ini?');">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination-wrap">
                        <span>Menampilkan {{ $catComments->firstItem() }}–{{ $catComments->lastItem() }} dari {{ $catComments->total() }} ulasan</span>
                        <div class="pagination-links">
                            @if($catComments->onFirstPage())
                                <span class="page-btn disabled">Sebelumnya</span>
                            @else
                                <a href="{{ $catComments->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
                            @endif
                            @if($catComments->hasMorePages())
                                <a href="{{ $catComments->nextPageUrl() }}" class="page-btn">Berikutnya</a>
                            @else
                                <span class="page-btn disabled">Berikutnya</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="empty-state">Belum ada ulasan atau balasan katalog yang sesuai dengan filter.</div>
                @endif
            </section>
        @elseif($tab === 'users')
            <section class="panel">
                <div class="panel-header">
                    <div>
                        <h2 class="panel-title">Moderasi Akun Pengguna</h2>
                        <p class="panel-sub">Nonaktifkan pengguna yang melanggar aturan komunitas (token login aktif langsung dicabut).</p>
                    </div>
                </div>

                <div class="toolbar">
                    <form method="GET" action="/admin/social" style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; width:100%;">
                        <input type="hidden" name="tab" value="users">
                        <input
                            type="text"
                            name="search"
                            value="{{ $filters['search'] }}"
                            placeholder="Cari nama atau email pengguna..."
                            class="filter-input"
                            style="min-width: 260px;"
                        >
                        <select name="status" class="filter-select">
                            <option value="active" {{ $filters['status'] === 'active' ? 'selected' : '' }}>Semua Akun</option>
                            <option value="active_only" {{ $filters['status'] === 'active_only' ? 'selected' : '' }}>Aktif</option>
                            <option value="inactive" {{ $filters['status'] === 'inactive' ? 'selected' : '' }}>Dinonaktifkan</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                        @if($filters['search'] !== '' || $filters['status'] !== 'active')
                            <a href="/admin/social?tab=users" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </form>
                </div>

                @if($users && $users->count() > 0)
                    <div class="table-scroll">
                        <table class="data-table">
                            <thead>
                            <tr>
                                <th>Pengguna</th>
                                <th>Role / Tipe</th>
                                <th>Aktivitas Sosial</th>
                                <th>Status Akun</th>
                                <th style="width: 170px;">Aksi</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($users as $u)
                                @php
                                    $isSelf = auth('web')->id() === $u->id;
                                    $isSuperAdmin = $u->hasRole('super_admin');
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $u->name }}</strong><br>
                                        <span class="panel-sub">{{ $u->email }}</span>
                                    </td>
                                    <td>
                                        <div class="badge-group">
                                            <span class="badge badge-neutral">{{ $u->user_type ?? 'UMUM' }}</span>
                                            @foreach($u->getRoleNames() as $roleName)
                                                <span class="badge badge-info">{{ $roleName }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td>
                                        <div class="badge-group">
                                            <span class="badge badge-neutral">{{ number_format((int) $u->social_posts_count) }} post</span>
                                            <span class="badge badge-neutral">{{ number_format((int) $u->social_post_comments_count) }} komentar</span>
                                            <span class="badge badge-neutral">{{ number_format((int) $u->social_cat_comments_count) }} ulasan</span>
                                        </div>
                                    </td>
                                    <td>
                                        @if($u->is_active)
                                            <span class="badge badge-success">Aktif</span>
                                        @else
                                            <span class="badge badge-danger">Dinonaktifkan</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($isSelf || $isSuperAdmin)
                                            <span class="panel-sub">Dilindungi</span>
                                        @else
                                            <form method="POST" action="{{ route('admin.social.users.toggle-status', $u->id) }}" onsubmit="return confirm('{{ $u->is_active ? 'Nonaktifkan akun ini dan cabut sesi login-nya?' : 'Aktifkan kembali akun ini?' }}');">
                                                @csrf
                                                @if($u->is_active)
                                                    <button type="submit" class="btn btn-danger btn-sm">Nonaktifkan</button>
                                                @else
                                                    <button type="submit" class="btn btn-success btn-sm">Aktifkan</button>
                                                @endif
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination-wrap">
                        <span>Menampilkan {{ $users->firstItem() }}–{{ $users->lastItem() }} dari {{ $users->total() }} pengguna</span>
                        <div class="pagination-links">
                            @if($users->onFirstPage())
                                <span class="page-btn disabled">Sebelumnya</span>
                            @else
                                <a href="{{ $users->previousPageUrl() }}" class="page-btn">Sebelumnya</a>
                            @endif
                            @if($users->hasMorePages())
                                <a href="{{ $users->nextPageUrl() }}" class="page-btn">Berikutnya</a>
                            @else
                                <span class="page-btn disabled">Berikutnya</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="empty-state">Belum ada pengguna yang sesuai dengan filter.</div>
                @endif
            </section>
        @endif
    </main>
</div>

<script>
    (function () {
        const galleryInput = document.getElementById('media_file_input');
        const cameraInput = document.getElementById('media_camera_input');
        const fileNameLabel = document.getElementById('media_file_name');
        const previewBox = document.getElementById('media_preview_box');
        const previewImg = document.getElementById('media_preview_img');
        const previewLabel = document.getElementById('media_preview_label');

        if (!galleryInput || !cameraInput) return;

        function showPreview(file) {
            if (!file) {
                clearSelectedMedia();
                return;
            }
            fileNameLabel.textContent = file.name;
            previewLabel.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
            const reader = new FileReader();
            reader.onload = function (e) {
                previewImg.src = e.target.result;
                previewBox.style.display = 'flex';
            };
            reader.readAsDataURL(file);
        }

        galleryInput.addEventListener('change', function () {
            if (galleryInput.files && galleryInput.files[0]) {
                showPreview(galleryInput.files[0]);
            }
        });

        cameraInput.addEventListener('change', function () {
            if (cameraInput.files && cameraInput.files[0]) {
                const dt = new DataTransfer();
                dt.items.add(cameraInput.files[0]);
                galleryInput.files = dt.files;
                showPreview(cameraInput.files[0]);
            }
        });

        window.clearSelectedMedia = function () {
            galleryInput.value = '';
            cameraInput.value = '';
            fileNameLabel.textContent = 'Belum ada foto dipilih.';
            previewImg.src = '';
            previewBox.style.display = 'none';
        };

        let webcamStream = null;
        const webcamBox = document.getElementById('webcam_box');
        const webcamVideo = document.getElementById('webcam_video');
        const webcamCanvas = document.getElementById('webcam_canvas');

        window.closeWebcam = function () {
            if (webcamStream) {
                webcamStream.getTracks().forEach(function (track) { track.stop(); });
                webcamStream = null;
            }
            if (webcamVideo) webcamVideo.srcObject = null;
            if (webcamBox) webcamBox.style.display = 'none';
        };

        window.openCameraCapture = async function () {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                cameraInput.click();
                return;
            }
            try {
                closeWebcam();
                webcamStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                    audio: false
                });
                webcamVideo.srcObject = webcamStream;
                webcamBox.style.display = 'block';
            } catch (err) {
                // Fallback ke file picker kamera jika izin ditolak / tidak ada webcam
                cameraInput.click();
            }
        };

        window.captureWebcamPhoto = function () {
            if (!webcamVideo || !webcamVideo.videoWidth) return;
            webcamCanvas.width = webcamVideo.videoWidth;
            webcamCanvas.height = webcamVideo.videoHeight;
            webcamCanvas.getContext('2d').drawImage(webcamVideo, 0, 0);
            webcamCanvas.toBlob(function (blob) {
                if (!blob) return;
                const file = new File([blob], 'camera-' + Date.now() + '.jpg', { type: 'image/jpeg' });
                const dt = new DataTransfer();
                dt.items.add(file);
                galleryInput.files = dt.files;
                showPreview(file);
                closeWebcam();
            }, 'image/jpeg', 0.9);
        };
    })();
</script>
</body>
</html>
