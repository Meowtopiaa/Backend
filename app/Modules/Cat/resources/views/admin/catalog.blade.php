<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Meowtopia Admin — Katalog Kucing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&display=swap" rel="stylesheet">
    @include('admin.partials.theme')
    <style>
        tbody tr.is-deleted { opacity: 0.6; background: var(--surface-subtle); }

        .cat-cell { display: flex; align-items: center; gap: 12px; min-width: 190px; }
        .cat-thumb {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            object-fit: cover;
            border: 1px solid var(--border);
            flex-shrink: 0;
            background: var(--primary-soft);
        }
        .cat-avatar-fallback {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--primary-soft);
            border: 1px solid var(--primary-border);
            color: var(--primary-hover);
            font-weight: 800;
            font-size: 15px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .cat-name { font-weight: 700; color: var(--text-primary); font-size: 14px; }
        .cat-meta { font-size: 12px; color: var(--text-muted); margin-top: 2px; }

        .modal-box.modal-qr { max-width: 820px; }
        #catFormModal .modal-box { height: min(88vh, 860px); }

        .detail-hero {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 18px;
            border-radius: 16px;
            background: linear-gradient(135deg, #FAF7F2 0%, #FFF7ED 100%);
            border: 1px solid var(--primary-border);
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        .detail-photo {
            width: 68px;
            height: 68px;
            border-radius: 16px;
            object-fit: cover;
            border: 2px solid #FFFFFF;
            box-shadow: 0 4px 12px rgba(28, 25, 23, 0.08);
            display: none;
        }
        .detail-avatar {
            width: 68px;
            height: 68px;
            border-radius: 16px;
            background: #FFEDD5;
            color: var(--primary-hover);
            font-size: 26px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .detail-id-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 6px;
        }
        .id-pill {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11.5px;
            font-weight: 600;
            background: #FFFFFF;
            border: 1px solid var(--border-strong);
            color: var(--text-secondary);
            padding: 3px 9px;
            border-radius: 7px;
        }

        .photo-upload-row {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 14px;
            background: var(--surface-subtle);
            flex-wrap: wrap;
        }
        .photo-preview-img {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            object-fit: cover;
            border: 2px solid #FFFFFF;
            box-shadow: 0 3px 10px rgba(28, 25, 23, 0.08);
            display: none;
            flex-shrink: 0;
        }
        .photo-preview-placeholder {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            border: 1px dashed var(--border-strong);
            background: #FFFFFF;
            color: var(--text-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .photo-upload-controls {
            flex: 1;
            min-width: 200px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .photo-upload-inline {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .file-trigger-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 9px;
            border: 1px solid var(--border-strong);
            background: #FFFFFF;
            color: var(--text-primary);
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .file-trigger-btn:hover {
            background: var(--primary-soft);
            border-color: var(--primary-border);
            color: var(--primary-hover);
        }
        .angle-mini-select {
            height: 30px;
            padding: 0 8px;
            border-radius: 8px;
            border: 1px solid var(--border-strong);
            background: #FFFFFF;
            color: var(--text-primary);
            font-size: 12px;
            font-weight: 500;
        }

        /* Multi-photo dropzone & gallery cards */
        .gallery-section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }
        .gallery-section-head .detail-section-title {
            margin-bottom: 0;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .gallery-count-pill {
            font-size: 11px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 999px;
            background: var(--primary-soft);
            color: var(--primary-hover);
            border: 1px solid var(--primary-border);
            text-transform: none;
            letter-spacing: 0;
        }
        .gallery-feedback {
            display: none;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 12.5px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        .gallery-feedback.is-ok {
            display: block;
            background: #ECFDF5;
            color: #065F46;
            border: 1px solid #A7F3D0;
        }
        .gallery-feedback.is-err {
            display: block;
            background: #FEF2F2;
            color: #991B1B;
            border: 1px solid #FECACA;
        }
        .cat-gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(112px, 1fr));
            gap: 10px;
        }
        .gallery-card {
            position: relative;
            border-radius: 13px;
            overflow: hidden;
            background: var(--surface-subtle);
            border: 1.5px solid var(--border);
            aspect-ratio: 1 / 1;
            cursor: pointer;
            transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
        }
        .gallery-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(28, 25, 23, 0.10);
            border-color: var(--primary-border);
        }
        .gallery-card.is-primary {
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(234, 88, 12, 0.14);
        }
        .gallery-card img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.25s ease;
        }
        .gallery-card:hover img { transform: scale(1.04); }
        .gallery-badge-primary {
            position: absolute;
            top: 7px;
            left: 7px;
            background: var(--primary);
            color: #FFFFFF;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 999px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.18);
            letter-spacing: 0.01em;
        }
        .gallery-badge-angle {
            position: absolute;
            left: 7px;
            bottom: 7px;
            background: rgba(28, 25, 23, 0.72);
            color: #FFFFFF;
            font-size: 10.5px;
            font-weight: 600;
            padding: 2px 8px;
            border-radius: 999px;
            backdrop-filter: blur(4px);
        }
        .gallery-card-actions {
            position: absolute;
            top: 6px;
            right: 6px;
            display: flex;
            gap: 4px;
            opacity: 0;
            transition: opacity 0.15s ease;
        }
        .gallery-card:hover .gallery-card-actions,
        .gallery-card:focus-within .gallery-card-actions { opacity: 1; }
        @media (hover: none) {
            .gallery-card-actions { opacity: 1; }
        }
        .gallery-mini-btn {
            width: 26px;
            height: 26px;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.25);
            background: rgba(28, 25, 23, 0.72);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            backdrop-filter: blur(4px);
            transition: background 0.15s ease, transform 0.12s ease;
            padding: 0;
        }
        .gallery-mini-btn svg { width: 13px; height: 13px; }
        .gallery-mini-btn:hover { background: var(--primary); transform: scale(1.06); }
        .gallery-mini-btn.is-danger:hover { background: #DC2626; }
        .gallery-empty-box {
            padding: 20px 16px;
            border-radius: 13px;
            border: 1.5px dashed var(--border-strong);
            background: var(--surface-subtle);
            text-align: center;
            color: var(--text-muted);
            font-size: 12.5px;
        }

        .multi-dropzone {
            border: 1.5px dashed var(--border-strong);
            border-radius: 14px;
            background: #FFFDFB;
            padding: 18px 16px;
            text-align: center;
            cursor: pointer;
            transition: border-color 0.16s ease, background 0.16s ease, box-shadow 0.16s ease;
        }
        .multi-dropzone:hover,
        .multi-dropzone.is-dragover {
            border-color: var(--primary);
            background: var(--primary-soft);
            box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.08);
        }
        .multi-dropzone-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--primary-soft);
            color: var(--primary-hover);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 8px;
        }
        .multi-dropzone-title {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-primary);
        }
        .multi-dropzone-sub {
            font-size: 11.5px;
            color: var(--text-muted);
            margin-top: 3px;
        }
        .pending-photos-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(118px, 1fr));
            gap: 10px;
            margin-top: 12px;
        }
        .pending-photo-card {
            border-radius: 12px;
            border: 1px solid var(--border);
            background: #FFFFFF;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            position: relative;
            box-shadow: 0 2px 8px rgba(28, 25, 23, 0.05);
        }
        .pending-photo-thumb {
            width: 100%;
            aspect-ratio: 1 / 1;
            object-fit: cover;
            display: block;
            background: var(--surface-subtle);
        }
        .pending-photo-remove {
            position: absolute;
            top: 5px;
            right: 5px;
            width: 24px;
            height: 24px;
            border-radius: 999px;
            border: none;
            background: rgba(28, 25, 23, 0.76);
            color: #FFFFFF;
            font-size: 14px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .pending-photo-remove:hover { background: #DC2626; }
        .pending-photo-foot {
            padding: 6px;
            background: #FFFFFF;
            border-top: 1px solid var(--border);
        }
        .pending-photo-foot select {
            width: 100%;
            height: 26px;
            padding: 0 6px;
            border-radius: 7px;
            border: 1px solid var(--border-strong);
            background: var(--surface-subtle);
            color: var(--text-primary);
            font-size: 11.5px;
            font-weight: 600;
        }
        .quick-uploader-panel {
            display: none;
            padding: 14px;
            border-radius: 14px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            margin-bottom: 12px;
        }
        .quick-uploader-panel.open { display: block; }
        .quick-uploader-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 10px;
        }

        /* Fullscreen Photo Lightbox */
        .photo-lightbox {
            position: fixed;
            inset: 0;
            z-index: 2200;
            background: rgba(20, 17, 15, 0.88);
            backdrop-filter: blur(8px);
            display: none;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .photo-lightbox.open { display: flex; }
        .lightbox-stage {
            position: relative;
            max-width: min(92vw, 900px);
            max-height: 76vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .lightbox-stage img {
            max-width: 100%;
            max-height: 74vh;
            border-radius: 16px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
            object-fit: contain;
            background: #1C1917;
        }
        .lightbox-nav {
            position: fixed;
            top: 50%;
            transform: translateY(-50%);
            width: 44px;
            height: 44px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.22);
            background: rgba(28, 25, 23, 0.72);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s ease, transform 0.15s ease;
        }
        .lightbox-nav:hover { background: var(--primary); transform: translateY(-50%) scale(1.06); }
        .lightbox-prev { left: 20px; }
        .lightbox-next { right: 20px; }
        .lightbox-close {
            position: fixed;
            top: 18px;
            right: 20px;
            width: 40px;
            height: 40px;
            border-radius: 999px;
            border: 1px solid rgba(255, 255, 255, 0.22);
            background: rgba(28, 25, 23, 0.72);
            color: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        .lightbox-close:hover { background: rgba(255, 255, 255, 0.18); }
        .lightbox-bar {
            margin-top: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding: 10px 16px;
            border-radius: 14px;
            background: rgba(28, 25, 23, 0.82);
            border: 1px solid rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            max-width: min(92vw, 760px);
            width: 100%;
        }
        .lightbox-meta {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            font-size: 13px;
        }
        .lightbox-pill {
            font-size: 11px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
        }
        .lightbox-pill.is-primary { background: var(--primary); }
        .lightbox-actions { display: flex; align-items: center; gap: 8px; }
        .lightbox-btn {
            padding: 6px 12px;
            border-radius: 9px;
            border: 1px solid rgba(255, 255, 255, 0.22);
            background: rgba(255, 255, 255, 0.10);
            color: #FFFFFF;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }
        .lightbox-btn:hover { background: var(--primary); border-color: var(--primary); }
        .lightbox-btn.is-danger:hover { background: #DC2626; border-color: #DC2626; }

        .acrylic-stage {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            padding: 20px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            border-radius: 14px;
            margin-bottom: 16px;
        }
        .acrylic-card { display: flex; flex-direction: column; align-items: center; gap: 10px; }
        .acrylic-svg-frame {
            width: 100%;
            max-width: 276px;
            aspect-ratio: 440 / 430;
            display: flex;
            align-items: center;
            justify-content: center;
            filter: drop-shadow(0 10px 18px rgba(28, 25, 23, 0.10));
        }
        .acrylic-svg-frame svg { width: 100%; height: 100%; display: block; }
        .acrylic-caption { font-size: 12px; font-weight: 600; color: var(--text-secondary); }

        .qr-meta-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 12px 14px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 12.5px;
        }

        @media (max-width: 768px) {
            .acrylic-stage { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
@php
    $genderLabels = ['MALE' => 'Jantan', 'FEMALE' => 'Betina', 'UNKNOWN' => 'Belum diketahui'];
    $ageLabels = ['KITTEN' => 'Anak (Kitten)', 'ADULT' => 'Dewasa', 'SENIOR' => 'Senior', 'UNKNOWN' => 'Belum diketahui'];
    $healthLabels = ['HEALTHY' => 'Sehat', 'SICK' => 'Sakit', 'INJURED' => 'Terluka', 'UNDER_CARE' => 'Dalam Perawatan'];
    $healthFilterOptions = array_merge(['NEEDS_CARE' => 'Perlu Perawatan'], $healthLabels);
    $adoptionLabels = [
        'UNREVIEWED' => 'Belum Dinilai',
        'READY' => 'Siap Adopsi',
        'ADOPTED' => 'Diadopsi',
        'RETURN_PENDING' => 'Proses Kembali',
        'RETURNED_REVIEW' => 'Review Kembali',
    ];
    $presenceLabels = ['ON_CAMPUS' => 'Di Kampus', 'ADOPTED' => 'Diadopsi', 'MISSING' => 'Hilang', 'DECEASED' => 'Meninggal'];
    $photoAngleLabels = ['front' => 'Depan', 'face' => 'Wajah', 'left' => 'Sisi Kiri', 'right' => 'Sisi Kanan', 'tail' => 'Ekor'];
    $userInitial = strtoupper(mb_substr(auth()->user()->name ?? 'A', 0, 1));

    $selectedHealthLabel = $filters['health_status'] !== '' ? ($healthFilterOptions[$filters['health_status']] ?? 'Kesehatan') : 'Semua Kesehatan';
    $selectedAdoptionLabel = $filters['adoption_status'] !== '' ? ($adoptionLabels[$filters['adoption_status']] ?? 'Adopsi') : 'Semua Adopsi';
    $selectedTerritory = $territories->firstWhere('id', $filters['territory_id']);
    $selectedTerritoryLabel = $selectedTerritory ? $selectedTerritory->name : 'Semua Zona';

    $hasActiveFilter = $filters['search'] !== ''
        || $filters['health_status'] !== ''
        || $filters['adoption_status'] !== ''
        || $filters['territory_id'] !== ''
        || $filters['is_sterilized'] !== ''
        || $filters['is_vaccinated'] !== '';
@endphp

    @include('admin.partials.sidebar', [
        'activeNav' => 'cats',
    ])

    <div class="main-wrapper">
        <main class="page-content">
            <!-- BENTO HERO HEADER (WARM APRICOT — KATALOG KUCING) -->
            <section class="bento-hero bento-hero--cats">
                <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <circle cx="7" cy="8.5" r="2.2"/>
                    <circle cx="11.5" cy="5.5" r="2.2"/>
                    <circle cx="16.5" cy="7.5" r="2.2"/>
                    <circle cx="19" cy="12" r="2"/>
                    <path d="M12.2 10.6c-3.4 0-6.2 2.9-6.2 5.7 0 2.1 1.6 3.5 3.6 3.5 1.1 0 1.9-.3 2.6-.3.8 0 1.6.3 2.7.3 2 0 3.5-1.4 3.5-3.5 0-2.9-2.8-5.7-6.2-5.7Z"/>
                </svg>
                <div class="bento-hero-left">
                    <h1 class="bento-hero-title">Katalog Kucing</h1>
                    <p class="bento-hero-sub">Kelola profil kucing kampus dan unduh desain tag QR akrilik kalung siap cetak.</p>
                </div>
                <div class="bento-hero-actions">
                    <button type="button" class="btn btn-primary" onclick="openCreateModal()">+ Tambah Kucing</button>
                </div>
            </section>

            @if(request()->filled('notice'))
                <div class="alert alert-success">
                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <span>{{ request()->query('notice') }}</span>
                        @php $highlightCatId = request()->query('created_cat'); @endphp
                        @if($highlightCatId)
                            <a href="/admin/cats/{{ $highlightCatId }}/qr-download?format=acrylic_pdf" download class="btn btn-primary btn-sm">Unduh PDF Desain Tag</a>
                            <a href="/admin/cats/{{ $highlightCatId }}/qr-download?format=acrylic_front" download class="btn btn-neutral btn-sm">Unduh Gambar Depan (SVG)</a>
                        @endif
                    </div>
                    <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
                </div>
            @endif

            @if(request()->filled('error') || (isset($errors) && $errors->any()))
                <div class="alert alert-danger">
                    <span>
                        {{ request()->query('error') }}
                        @if(isset($errors) && $errors->any())
                            {{ implode(' ', $errors->all()) }}
                        @endif
                    </span>
                    <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
                </div>
            @endif

            <!-- BENTO STAT CARDS (CONTEXTUAL WATERMARK PER CARD) -->
            <div class="stats-grid">
                <a href="/admin/cats" class="stat-item stat-card-orange {{ empty($filters['adoption_status']) && empty($filters['health_status']) && $filters['is_sterilized'] === '' && $filters['is_vaccinated'] === '' ? 'active' : '' }}">
                    <div class="stat-top">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="currentColor"><circle cx="7" cy="9" r="2"/><circle cx="11.5" cy="6" r="2"/><circle cx="16.5" cy="8" r="2"/><circle cx="19" cy="12.5" r="1.8"/><path d="M12.2 11c-3.1 0-5.7 2.6-5.7 5.2 0 1.9 1.4 3.3 3.3 3.3 1 0 1.7-.3 2.4-.3s1.5.3 2.5.3c1.8 0 3.2-1.4 3.2-3.3 0-2.6-2.6-5.2-5.7-5.2Z"/></svg>
                        </span>
                    </div>
                    <div class="stat-body">
                        <div class="stat-value">{{ $stats['total'] }}</div>
                        <div class="stat-label">Kucing Aktif</div>
                    </div>
                    <svg class="stat-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <circle cx="7" cy="9" r="2.2"/><circle cx="11.5" cy="6" r="2.2"/><circle cx="16.5" cy="8" r="2.2"/><circle cx="19" cy="12.5" r="2"/><path d="M12.2 11c-3.2 0-5.9 2.7-5.9 5.4 0 2 1.5 3.4 3.4 3.4 1 0 1.8-.3 2.5-.3s1.5.3 2.6.3c1.9 0 3.3-1.4 3.3-3.4 0-2.7-2.7-5.4-5.9-5.4Z"/>
                    </svg>
                </a>

                <a href="/admin/cats?adoption_status=READY" class="stat-item stat-card-green {{ $filters['adoption_status'] === 'READY' ? 'active' : '' }}">
                    <div class="stat-top">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg>
                        </span>
                    </div>
                    <div class="stat-body">
                        <div class="stat-value">{{ $stats['ready_adoption'] }}</div>
                        <div class="stat-label">Siap Adopsi</div>
                    </div>
                    <svg class="stat-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>
                    </svg>
                </a>

                <a href="/admin/cats?health_status=NEEDS_CARE" class="stat-item stat-card-rose {{ in_array($filters['health_status'], ['NEEDS_CARE', 'SICK', 'INJURED', 'UNDER_CARE'], true) ? 'active' : '' }}">
                    <div class="stat-top">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M9.5 3a1.5 1.5 0 0 0-1.5 1.5V8H4.5A1.5 1.5 0 0 0 3 9.5v5A1.5 1.5 0 0 0 4.5 16H8v3.5A1.5 1.5 0 0 0 9.5 21h5a1.5 1.5 0 0 0 1.5-1.5V16h3.5a1.5 1.5 0 0 0 1.5-1.5v-5A1.5 1.5 0 0 0 19.5 8H16V4.5A1.5 1.5 0 0 0 14.5 3h-5Z"/>
                            </svg>
                        </span>
                    </div>
                    <div class="stat-body">
                        <div class="stat-value">{{ $stats['needs_care'] }}</div>
                        <div class="stat-label">Perlu Perawatan</div>
                    </div>
                    <svg class="stat-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M9.5 3a1.5 1.5 0 0 0-1.5 1.5V8H4.5A1.5 1.5 0 0 0 3 9.5v5A1.5 1.5 0 0 0 4.5 16H8v3.5A1.5 1.5 0 0 0 9.5 21h5a1.5 1.5 0 0 0 1.5-1.5V16h3.5a1.5 1.5 0 0 0 1.5-1.5v-5A1.5 1.5 0 0 0 19.5 8H16V4.5A1.5 1.5 0 0 0 14.5 3h-5Z"/>
                    </svg>
                </a>

                <a href="/admin/cats?is_sterilized=1" class="stat-item stat-card-blue {{ $filters['is_sterilized'] === '1' ? 'active' : '' }}">
                    <div class="stat-top">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
                        </span>
                    </div>
                    <div class="stat-body">
                        <div class="stat-value">{{ $stats['sterilized'] }}</div>
                        <div class="stat-label">Sudah Steril</div>
                    </div>
                    <svg class="stat-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2 4 5v6.09c0 5.05 3.41 9.76 8 10.91 4.59-1.15 8-5.86 8-10.91V5l-8-3Z"/>
                    </svg>
                </a>

                <a href="/admin/cats?is_vaccinated=1" class="stat-item stat-card-violet {{ $filters['is_vaccinated'] === '1' ? 'active' : '' }}">
                    <div class="stat-top">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
                        </span>
                    </div>
                    <div class="stat-body">
                        <div class="stat-value">{{ $stats['vaccinated'] }}</div>
                        <div class="stat-label">Sudah Vaksin</div>
                    </div>
                    <svg class="stat-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/>
                    </svg>
                </a>
            </div>

            <!-- MAIN BENTO TABLE PANEL -->
            <div class="panel">
                <form method="GET" action="/admin/cats" id="catalogFilterForm" class="toolbar">
                    <div class="filter-row">
                        <div class="search-wrap" id="catSearchWrap">
                            <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <input type="text" name="search" id="searchInput" value="{{ $filters['search'] }}" placeholder="Cari kucing atau ID..." class="input input-search" autocomplete="off">
                        </div>

                        <!-- Custom Dropdown: Kesehatan -->
                        <div class="custom-dd {{ $filters['health_status'] !== '' ? 'has-value' : '' }}" data-dd="health_status">
                            <input type="hidden" name="health_status" value="{{ $filters['health_status'] }}">
                            <button type="button" class="custom-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                <span class="custom-dd-label">{{ $selectedHealthLabel }}</span>
                                <svg class="custom-dd-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="custom-dd-menu" role="listbox">
                                <button type="button" class="custom-dd-option {{ $filters['health_status'] === '' ? 'selected' : '' }}" data-value="">
                                    <span>Semua Kesehatan</span>
                                </button>
                                @foreach($healthFilterOptions as $k => $v)
                                    <button type="button" class="custom-dd-option {{ $filters['health_status'] === $k ? 'selected' : '' }}" data-value="{{ $k }}">
                                        <span>{{ $v }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <!-- Custom Dropdown: Adopsi -->
                        <div class="custom-dd {{ $filters['adoption_status'] !== '' ? 'has-value' : '' }}" data-dd="adoption_status">
                            <input type="hidden" name="adoption_status" value="{{ $filters['adoption_status'] }}">
                            <button type="button" class="custom-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                <span class="custom-dd-label">{{ $selectedAdoptionLabel }}</span>
                                <svg class="custom-dd-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="custom-dd-menu" role="listbox">
                                <button type="button" class="custom-dd-option {{ $filters['adoption_status'] === '' ? 'selected' : '' }}" data-value="">
                                    <span>Semua Adopsi</span>
                                </button>
                                @foreach($adoptionLabels as $k => $v)
                                    <button type="button" class="custom-dd-option {{ $filters['adoption_status'] === $k ? 'selected' : '' }}" data-value="{{ $k }}">
                                        <span>{{ $v }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <!-- Custom Dropdown: Zona -->
                        <div class="custom-dd {{ $filters['territory_id'] !== '' ? 'has-value' : '' }}" data-dd="territory_id">
                            <input type="hidden" name="territory_id" value="{{ $filters['territory_id'] }}">
                            <button type="button" class="custom-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                <span class="custom-dd-label">{{ $selectedTerritoryLabel }}</span>
                                <svg class="custom-dd-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                            <div class="custom-dd-menu" role="listbox">
                                <button type="button" class="custom-dd-option {{ $filters['territory_id'] === '' ? 'selected' : '' }}" data-value="">
                                    <span>Semua Zona</span>
                                </button>
                                @foreach($territories as $t)
                                    <button type="button" class="custom-dd-option {{ $filters['territory_id'] === $t->id ? 'selected' : '' }}" data-value="{{ $t->id }}">
                                        <span>{{ $t->name }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        @if($filters['is_sterilized'] !== '')
                            <input type="hidden" name="is_sterilized" value="{{ $filters['is_sterilized'] }}">
                        @endif
                        @if($filters['is_vaccinated'] !== '')
                            <input type="hidden" name="is_vaccinated" value="{{ $filters['is_vaccinated'] }}">
                        @endif
                    </div>

                    <div id="catResetSlot">
                        @if($hasActiveFilter)
                            <a href="/admin/cats" class="btn btn-neutral btn-sm">Reset</a>
                        @endif
                    </div>
                </form>

                <div id="catTableRegion">
                    <div class="table-wrap">
                        @if($cats->isEmpty())
                            <div class="empty-state">
                                @if($hasActiveFilter)
                                    <div class="empty-state-title">Kucing tidak ditemukan.</div>
                                    <p class="empty-state-desc">Tidak ada kucing yang cocok dengan kata kunci atau filter saat ini.</p>
                                    <div style="margin-top: 14px;">
                                        <a href="/admin/cats" class="btn btn-neutral btn-sm">Reset Filter</a>
                                    </div>
                                @else
                                    <div class="empty-state-title">Belum ada data kucing di katalog.</div>
                                    <p class="empty-state-desc">Gunakan tombol + Tambah Kucing di bagian atas untuk menambahkan data pertama.</p>
                                @endif
                            </div>
                        @else
                            <table class="clean-table">
                                <thead>
                                    <tr>
                                        <th>Kucing</th>
                                        <th>Zona</th>
                                        <th>Status</th>
                                        <th style="width:170px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($cats as $cat)
                                        @php
                                            $photoUrl = $cat->primary_photo_media_id
                                                ? route('cats.photo', ['id' => $cat->id, 'mediaId' => $cat->primary_photo_media_id], false)
                                                : null;
                                            $catPhotos = $cat->photos->map(function ($p) use ($cat, $photoAngleLabels) {
                                                return [
                                                    'id' => $p->id,
                                                    'media_id' => $p->media_id,
                                                    'angle' => $p->angle,
                                                    'angle_label' => $photoAngleLabels[$p->angle] ?? ucfirst((string) $p->angle),
                                                    'sort_order' => $p->sort_order,
                                                    'is_primary' => $cat->primary_photo_media_id === $p->media_id,
                                                    'url' => route('cats.photo', ['id' => $cat->id, 'mediaId' => $p->media_id], false),
                                                ];
                                            })->sortByDesc('is_primary')->values()->all();
                                            if ($photoUrl && !collect($catPhotos)->contains('media_id', $cat->primary_photo_media_id)) {
                                                array_unshift($catPhotos, [
                                                    'id' => null,
                                                    'media_id' => $cat->primary_photo_media_id,
                                                    'angle' => 'front',
                                                    'angle_label' => 'Depan',
                                                    'sort_order' => 0,
                                                    'is_primary' => true,
                                                    'url' => $photoUrl,
                                                ]);
                                            }
                                            $photoCount = count($catPhotos);
                                            $gameRarity = $rarities[$cat->id] ?? null;
                                            $healthBadge = match($cat->health_status) {
                                                'HEALTHY' => 'badge-success',
                                                'UNDER_CARE' => 'badge-warning',
                                                default => 'badge-danger',
                                            };
                                            $adoptionBadge = match($cat->adoption_status) {
                                                'READY' => 'badge-success',
                                                'ADOPTED' => 'badge-info',
                                                'UNREVIEWED' => 'badge-neutral',
                                                default => 'badge-warning',
                                            };
                                            $catJson = [
                                                'id' => $cat->id,
                                                'unique_code' => $cat->unique_code,
                                                'name' => $cat->name,
                                                'gender' => $cat->gender,
                                                'gender_label' => $genderLabels[$cat->gender] ?? $cat->gender,
                                                'age_group' => $cat->age_group,
                                                'age_label' => $ageLabels[$cat->age_group] ?? $cat->age_group,
                                                'primary_color' => $cat->primary_color ?? '',
                                                'fur_pattern' => $cat->fur_pattern ?? '',
                                                'color_pattern' => $cat->color_pattern ?? '',
                                                'is_sterilized' => $cat->is_sterilized === null ? '' : ($cat->is_sterilized ? '1' : '0'),
                                                'is_vaccinated' => $cat->is_vaccinated === null ? '' : ($cat->is_vaccinated ? '1' : '0'),
                                                'vaccinated_at' => $cat->vaccinated_at?->toDateString() ?? '',
                                                'vaccination_notes' => $cat->vaccination_notes ?? '',
                                                'temperament' => $cat->temperament ?? '',
                                                'special_needs' => $cat->special_needs ?? '',
                                                'description' => $cat->description ?? '',
                                                'territory_id' => $cat->territory_id ?? '',
                                                'territory_name' => $cat->territory ? $cat->territory->name : 'Belum ditentukan',
                                                'game_rarity' => $gameRarity ?? '—',
                                                'presence_status' => $cat->presence_status,
                                                'presence_label' => $presenceLabels[$cat->presence_status] ?? $cat->presence_status,
                                                'health_status' => $cat->health_status,
                                                'health_label' => $healthLabels[$cat->health_status] ?? $cat->health_status,
                                                'adoption_status' => $cat->adoption_status,
                                                'adoption_label' => $adoptionLabels[$cat->adoption_status] ?? $cat->adoption_status,
                                                'traits' => $cat->traits ?? [],
                                                'photo_url' => $photoUrl,
                                                'primary_photo_media_id' => $cat->primary_photo_media_id,
                                                'photos' => $catPhotos,
                                                'has_qr' => isset($qrPreviewMap[$cat->id]),
                                                'trashed' => $cat->trashed(),
                                            ];
                                        @endphp
                                        <tr class="{{ $cat->trashed() ? 'is-deleted' : '' }}">
                                            <td>
                                                <div class="cat-cell">
                                                    @if($photoUrl)
                                                        <img src="{{ $photoUrl }}" alt="{{ $cat->name }}" class="cat-thumb">
                                                    @else
                                                        <span class="cat-avatar-fallback">{{ strtoupper(mb_substr($cat->name, 0, 1)) }}</span>
                                                    @endif
                                                    <div>
                                                        <div class="cat-name">{{ $cat->name }}</div>
                                                        <div class="cat-meta">{{ $genderLabels[$cat->gender] ?? $cat->gender }}@if($photoCount > 0) &middot; {{ $photoCount }} foto @endif</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <span style="color: var(--text-secondary); font-weight: 500;">{{ $cat->territory?->name ?? '—' }}</span>
                                            </td>
                                            <td>
                                                <div class="badge-group">
                                                    <span class="badge {{ $healthBadge }}">{{ $healthLabels[$cat->health_status] ?? $cat->health_status }}</span>
                                                    <span class="badge {{ $adoptionBadge }}">{{ $adoptionLabels[$cat->adoption_status] ?? $cat->adoption_status }}</span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="actions-cell">
                                                    <button type="button" class="icon-btn icon-btn-detail" title="Detail kucing" aria-label="Detail {{ $cat->name }}" onclick='openDetailModal(@json($catJson))'>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    </button>
                                                    @if(!$cat->trashed())
                                                        <button type="button" class="icon-btn icon-btn-edit" title="Edit profil" aria-label="Edit {{ $cat->name }}" onclick='openEditModal(@json($catJson))'>
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                                        </button>
                                                        @if(isset($qrPreviewMap[$cat->id]))
                                                            <button type="button" class="icon-btn icon-btn-qr" title="Tag QR Akrilik" aria-label="Tag QR {{ $cat->name }}" onclick="openQrModal('{{ $cat->id }}', '{{ e($cat->name) }}', '{{ e($cat->unique_code) }}')">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/></svg>
                                                            </button>
                                                        @endif
                                                        <form method="POST" action="/admin/cats/{{ $cat->id }}/delete" onsubmit="return confirm('Hapus {{ e($cat->name) }} dari katalog aktif? Riwayat tetap tersimpan.');" style="display:inline;">
                                                            @csrf
                                                            <button type="submit" class="icon-btn icon-btn-delete" title="Hapus dari katalog aktif" aria-label="Hapus {{ $cat->name }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                                            </button>
                                                        </form>
                                                    @else
                                                        <form method="POST" action="/admin/cats/{{ $cat->id }}/restore" style="display:inline;">
                                                            @csrf
                                                            <button type="submit" class="icon-btn icon-btn-restore" title="Pulihkan kucing" aria-label="Pulihkan {{ $cat->name }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>

                    @if($cats->total() > 0)
                    <div class="pagination-bar">
                        <div class="pagination-info">
                            Menampilkan <strong>{{ $cats->firstItem() }}&ndash;{{ $cats->lastItem() }}</strong> dari <strong>{{ $cats->total() }}</strong> kucing (10 per halaman)
                        </div>
                        @if($cats->hasPages())
                        <div class="pagination-links">
                            <a href="{{ $cats->previousPageUrl() ?? '#' }}" class="page-btn {{ $cats->onFirstPage() ? 'disabled' : '' }}">&larr; Sebelumnya</a>
                            @for($page = 1; $page <= $cats->lastPage(); $page++)
                                <a href="{{ $cats->url($page) }}" class="page-btn {{ $cats->currentPage() === $page ? 'active' : '' }}">{{ $page }}</a>
                            @endfor
                            <a href="{{ $cats->nextPageUrl() ?? '#' }}" class="page-btn {{ !$cats->hasMorePages() ? 'disabled' : '' }}">Berikutnya &rarr;</a>
                        </div>
                        @endif
                    </div>
                    @endif

                    <!-- HIDDEN QR SVG TEMPLATES (SWAPPED ALONG WITH LIVE SEARCH) -->
                    @foreach($qrPreviewMap as $catId => $qrData)
                        <template id="qr-front-{{ $catId }}">{!! $qrData['front_svg'] !!}</template>
                        <template id="qr-pure-front-{{ $catId }}">{!! $qrData['pure_front_svg'] !!}</template>
                        <div id="qr-meta-{{ $catId }}" data-payload="{{ $qrData['payload'] }}" data-issued="{{ $qrData['issued_at'] }}" style="display:none;"></div>
                    @endforeach
                </div>
            </div>
        </main>
    </div>

    <template id="qr-back-shared">{!! $backAcrylicSvg !!}</template>
    <template id="qr-pure-back-shared">{!! $backPureSvg !!}</template>

    <!-- MODAL DETAIL LENGKAP KUCING (UX HEURISTIC — BREATHABLE SPEC GRID) -->
    <div class="modal-backdrop" id="catDetailModal" role="dialog" aria-modal="true" aria-labelledby="detailCatTitle">
        <div class="modal-box">
            <div class="modal-header">
                <h2 class="modal-title" id="detailCatTitle">Detail Lengkap Kucing</h2>
                <button type="button" class="btn-icon-close" onclick="closeModal('catDetailModal')" aria-label="Tutup">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="detail-stack">
                    <div class="detail-hero" style="margin-bottom: 0;">
                        <img id="d_photo" class="detail-photo" alt="Foto kucing" style="cursor:pointer;" title="Klik untuk perbesar" onclick="if(currentDetailCat && currentDetailCat.photos && currentDetailCat.photos.length){ openLightbox(currentDetailCat, 0, 'detail'); }">
                        <span id="d_avatar" class="detail-avatar">M</span>
                        <div style="flex:1; min-width:200px;">
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                <h3 id="d_name" style="font-size:21px; font-weight:800; color:var(--text-primary); letter-spacing:-0.02em;"></h3>
                                <span id="d_health_pill" class="badge badge-success"></span>
                                <span id="d_adoption_pill" class="badge badge-neutral"></span>
                                <span id="d_presence_pill" class="badge badge-neutral"></span>
                            </div>
                            <div class="detail-id-row">
                                <span class="id-pill" id="d_code">Kode: —</span>
                                <span class="id-pill" id="d_ulid" style="color:var(--text-muted);">ID: —</span>
                                <button type="button" class="btn btn-neutral btn-sm" onclick="copyDetailId()" id="d_copy_btn">Salin ID</button>
                            </div>
                        </div>
                    </div>

                    <div class="detail-section">
                        <div class="gallery-section-head">
                            <div class="detail-section-title">
                                Galeri Foto Kucing
                                <span class="gallery-count-pill" id="d_gallery_count">0 foto</span>
                            </div>
                            <button type="button" class="btn btn-neutral btn-sm" id="d_add_photo_btn" onclick="toggleDetailUploader()">+ Tambah Foto</button>
                        </div>

                        <div id="d_gallery_feedback" class="gallery-feedback"></div>

                        <div id="d_quick_uploader" class="quick-uploader-panel">
                            <div class="multi-dropzone" id="d_multi_dropzone" onclick="document.getElementById('d_extra_photos_input').click()">
                                <div class="multi-dropzone-icon">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
                                </div>
                                <div class="multi-dropzone-title">Klik atau seret beberapa foto tambahan ke sini</div>
                                <div class="multi-dropzone-sub">Bisa pilih hingga 10 foto sekaligus (JPG/PNG, maks. 5 MB/foto)</div>
                            </div>
                            <input id="d_extra_photos_input" type="file" accept="image/*" multiple style="display:none;">
                            <div id="d_pending_grid" class="pending-photos-grid" style="display:none;"></div>
                            <div class="quick-uploader-actions">
                                <button type="button" class="btn btn-neutral btn-sm" onclick="toggleDetailUploader(false)">Batal</button>
                                <button type="button" class="btn btn-primary btn-sm" id="d_upload_submit_btn" onclick="submitDetailPhotos()" disabled>Unggah Foto</button>
                            </div>
                        </div>

                        <div id="d_gallery_grid" class="cat-gallery-grid"></div>
                        <div id="d_gallery_empty" class="gallery-empty-box" style="display:none;">
                            Belum ada foto referensi untuk kucing ini. Tambahkan foto tampak depan, wajah, sisi kiri/kanan, atau ekor agar mudah dikenali.
                        </div>
                    </div>

                    <div class="detail-section">
                        <div class="detail-section-title">Profil &amp; Lokasi</div>
                        <div class="spec-grid spec-grid-3">
                            <div class="spec-item"><span class="spec-label">Jenis Kelamin</span><span class="spec-value" id="d_gender">—</span></div>
                            <div class="spec-item"><span class="spec-label">Kelompok Umur</span><span class="spec-value" id="d_age">—</span></div>
                            <div class="spec-item"><span class="spec-label">Rarity (Game)</span><span class="spec-value" id="d_rarity">—</span></div>
                            <div class="spec-item"><span class="spec-label">Warna Utama</span><span class="spec-value" id="d_primary_color">—</span></div>
                            <div class="spec-item"><span class="spec-label">Pola Bulu</span><span class="spec-value" id="d_fur_pattern">—</span></div>
                            <div class="spec-item"><span class="spec-label">Zona Kampus</span><span class="spec-value" id="d_territory">—</span></div>
                        </div>
                    </div>

                    <div class="detail-section">
                        <div class="detail-section-title">Kesehatan, Steril &amp; Vaksin</div>
                        <div class="spec-grid spec-grid-3">
                            <div class="spec-item"><span class="spec-label">Kondisi Kesehatan</span><span class="spec-value" id="d_health">—</span></div>
                            <div class="spec-item"><span class="spec-label">Sterilisasi</span><span class="spec-value" id="d_steril">—</span></div>
                            <div class="spec-item"><span class="spec-label">Vaksinasi</span><span class="spec-value" id="d_vaksin">—</span></div>
                            <div class="spec-item"><span class="spec-label">Tanggal Vaksin</span><span class="spec-value" id="d_vaksin_date">—</span></div>
                            <div class="spec-item"><span class="spec-label">Catatan Vaksin</span><span class="spec-value" id="d_vaksin_notes">—</span></div>
                            <div class="spec-item"><span class="spec-label">Kebutuhan Khusus</span><span class="spec-value" id="d_special_needs">—</span></div>
                        </div>
                    </div>

                    <div class="detail-section">
                        <div class="detail-section-title">Ciri Fisik &amp; Karakter</div>
                        <div class="spec-grid">
                            <div class="spec-item"><span class="spec-label">Tanda Fisik Khas</span><span class="spec-value" id="d_trait_marks">—</span></div>
                            <div class="spec-item"><span class="spec-label">Telinga / Ear-tip</span><span class="spec-value" id="d_trait_ear">—</span></div>
                            <div class="spec-item"><span class="spec-label">Bentuk Ekor</span><span class="spec-value" id="d_trait_tail">—</span></div>
                            <div class="spec-item"><span class="spec-label">Warna Mata</span><span class="spec-value" id="d_trait_eye">—</span></div>
                            <div class="spec-item span-full"><span class="spec-label">Sifat / Temperamen</span><span class="spec-value" id="d_temperament">—</span></div>
                        </div>
                        <div class="note-callout" id="d_description" style="margin-top: 14px;">—</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-neutral" onclick="closeModal('catDetailModal')">Tutup</button>
                <button type="button" class="btn btn-neutral" id="d_qr_btn" onclick="openQrFromDetail()">Tag QR Akrilik</button>
                <button type="button" class="btn btn-primary" id="d_edit_btn" onclick="openEditFromDetail()">Edit Profil</button>
            </div>
        </div>
    </div>

    <!-- MODAL TAMBAH / EDIT KUCING (PROPERLY SCROLLABLE!) -->
    <div class="modal-backdrop" id="catFormModal" role="dialog" aria-modal="true" aria-labelledby="catFormTitle">
        <div class="modal-box">
            <div class="modal-header">
                <h2 class="modal-title" id="catFormTitle">Tambah Kucing Baru</h2>
                <button type="button" class="alert-close" onclick="closeModal('catFormModal')" aria-label="Tutup">&times;</button>
            </div>
            <form method="POST" id="catFormEl" class="modal-form" action="/admin/cats" enctype="multipart/form-data">
                @csrf
                <div class="modal-body" id="catFormBody">
                    <div class="form-section">
                        <div class="form-section-title">1. Identitas &amp; Tampilan Fisik</div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="f_name">Nama Kucing *</label>
                                <input id="f_name" name="name" type="text" class="input" required maxlength="100" placeholder="Contoh: Mochi">
                            </div>
                            <div class="field">
                                <label for="f_unique_code">Kode Kalung Cadangan</label>
                                <input id="f_unique_code" name="unique_code" type="text" class="input" maxlength="32" placeholder="Otomatis jika dikosongkan">
                                <span class="field-hint">QR Code MTP1.C.* dibuat otomatis saat disimpan.</span>
                            </div>
                            <div class="field">
                                <label for="f_gender">Jenis Kelamin *</label>
                                <select id="f_gender" name="gender" class="select" required>
                                    @foreach($genderLabels as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="f_age_group">Kelompok Umur *</label>
                                <select id="f_age_group" name="age_group" class="select" required>
                                    @foreach($ageLabels as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="f_primary_color">Warna Utama</label>
                                <input id="f_primary_color" name="primary_color" type="text" class="input" maxlength="80" placeholder="Oranye Putih / Hitam">
                            </div>
                            <div class="field">
                                <label for="f_fur_pattern">Pola Bulu</label>
                                <input id="f_fur_pattern" name="fur_pattern" type="text" class="input" maxlength="80" placeholder="Tabby / Calico / Polos">
                            </div>
                            <div class="field span-2">
                                <label for="f_territory_id">Zona / Lokasi Kampus</label>
                                <select id="f_territory_id" name="territory_id" class="select">
                                    <option value="">Belum ditentukan</option>
                                    @foreach($territories as $t)
                                        <option value="{{ $t->id }}">{{ $t->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field span-2">
                                <label for="f_photo">Foto Utama / Profil (JPG/PNG, maks. 5 MB)</label>
                                <div class="photo-upload-row">
                                    <img id="f_photo_preview" class="photo-preview-img" alt="Pratinjau foto utama">
                                    <span id="f_photo_placeholder" class="photo-preview-placeholder" aria-hidden="true">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                    </span>
                                    <div class="photo-upload-controls">
                                        <div class="photo-upload-inline">
                                            <label for="f_photo" class="file-trigger-btn">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/></svg>
                                                <span id="f_photo_btn_label">Pilih Foto Utama</span>
                                            </label>
                                            <select id="f_photo_angle" name="photo_angle" class="angle-mini-select" aria-label="Sudut foto utama">
                                                @foreach($photoAngleLabels as $ak => $av)
                                                    <option value="{{ $ak }}">Sudut: {{ $av }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <input id="f_photo" name="photo" type="file" accept="image/*" onchange="previewPhotoInput(this)" style="display:none;">
                                        <span class="field-hint" id="f_photo_hint">Digunakan sebagai avatar utama di daftar katalog &amp; aplikasi.</span>
                                    </div>
                                </div>
                            </div>

                            <div class="field span-2">
                                <label>Galeri Foto Tambahan (Opsional, bisa pilih banyak sekaligus)</label>
                                <div id="f_existing_gallery_wrap" style="display:none; margin-bottom:12px;">
                                    <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
                                        <span style="font-size:12px; font-weight:700; color:var(--text-secondary);">Foto Tersimpan Saat Ini <span id="f_existing_count" style="color:var(--primary-hover);"></span></span>
                                        <span style="font-size:11.5px; color:var(--text-muted);">Klik foto untuk perbesar, ★ jadikan utama, atau hapus</span>
                                    </div>
                                    <div id="f_gallery_feedback" class="gallery-feedback"></div>
                                    <div id="f_existing_gallery_grid" class="cat-gallery-grid"></div>
                                </div>

                                <div class="multi-dropzone" id="f_multi_dropzone" onclick="document.getElementById('f_extra_photos_input').click()">
                                    <div class="multi-dropzone-icon">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><path d="M12 8v8"/><path d="M8 12h8"/></svg>
                                    </div>
                                    <div class="multi-dropzone-title">Klik atau seret beberapa foto tambahan ke sini</div>
                                    <div class="multi-dropzone-sub">Tambahkan tampak sisi kiri, kanan, wajah, atau ekor (maks. 10 foto sekaligus, 5 MB/foto)</div>
                                </div>
                                <input id="f_extra_photos_input" name="photos[]" type="file" accept="image/*" multiple style="display:none;">
                                <div id="f_pending_photos_grid" class="pending-photos-grid" style="display:none;"></div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title">2. Kesehatan, Sterilisasi &amp; Vaksinasi</div>
                        <div class="form-grid form-grid-3">
                            <div class="field">
                                <label for="f_health_status">Kondisi Kesehatan *</label>
                                <select id="f_health_status" name="health_status" class="select" required>
                                    @foreach($healthLabels as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="f_is_sterilized">Status Steril</label>
                                <select id="f_is_sterilized" name="is_sterilized" class="select">
                                    <option value="">Belum diketahui</option>
                                    <option value="1">Sudah Steril</option>
                                    <option value="0">Belum Steril</option>
                                </select>
                            </div>
                            <div class="field">
                                <label for="f_is_vaccinated">Status Vaksin</label>
                                <select id="f_is_vaccinated" name="is_vaccinated" class="select">
                                    <option value="">Belum diketahui</option>
                                    <option value="1">Sudah Vaksin</option>
                                    <option value="0">Belum Vaksin</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-grid" style="margin-top:12px;">
                            <div class="field">
                                <label for="f_vaccinated_at">Tanggal Vaksin Terakhir</label>
                                <input id="f_vaccinated_at" name="vaccinated_at" type="date" class="input">
                            </div>
                            <div class="field">
                                <label for="f_vaccination_notes">Catatan Vaksin</label>
                                <input id="f_vaccination_notes" name="vaccination_notes" type="text" class="input" placeholder="F3 & Rabies lengkap">
                            </div>
                            <div class="field span-2">
                                <label for="f_special_needs">Kebutuhan Khusus</label>
                                <input id="f_special_needs" name="special_needs" type="text" class="input" placeholder="Pakan rendah garam / sensitif ikan laut">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title">3. Adopsi, Keberadaan &amp; Karakter</div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="f_adoption_status">Status Adopsi *</label>
                                <select id="f_adoption_status" name="adoption_status" class="select" required>
                                    @foreach($adoptionLabels as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="f_presence_status">Status Keberadaan *</label>
                                <select id="f_presence_status" name="presence_status" class="select" required>
                                    @foreach($presenceLabels as $k => $v)
                                        <option value="{{ $k }}">{{ $v }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field">
                                <label for="f_temperament">Sifat / Temperamen</label>
                                <input id="f_temperament" name="temperament" type="text" class="input" placeholder="Ramah, tenang, suka dielus">
                            </div>
                            <div class="field">
                                <label for="f_status_reason">Alasan Perubahan Status</label>
                                <input id="f_status_reason" name="status_reason" type="text" class="input" placeholder="Opsional, tercatat di log status">
                            </div>
                            <div class="field span-2">
                                <label for="f_description">Deskripsi Singkat</label>
                                <textarea id="f_description" name="description" class="textarea" placeholder="Ringkasan kebiasaan atau lokasi favorit kucing."></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title">4. Ciri Fisik Terstruktur</div>
                        <div class="form-grid">
                            <div class="field">
                                <label for="f_traits_marks">Tanda Fisik Khas</label>
                                <input id="f_traits_marks" name="traits_physical_marks" type="text" class="input" placeholder="Bercak putih di hidung">
                            </div>
                            <div class="field">
                                <label for="f_traits_ear">Telinga / Ear-tip</label>
                                <input id="f_traits_ear" name="traits_ear_tip" type="text" class="input" placeholder="Ear-tip kiri / Utuh">
                            </div>
                            <div class="field">
                                <label for="f_traits_tail">Bentuk Ekor</label>
                                <input id="f_traits_tail" name="traits_tail_type" type="text" class="input" placeholder="Panjang / Bengkok / Pendek">
                            </div>
                            <div class="field">
                                <label for="f_traits_eye">Warna Mata</label>
                                <input id="f_traits_eye" name="traits_eye_color" type="text" class="input" placeholder="Kuning amber / Hijau">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-neutral" onclick="closeModal('catFormModal')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="catFormSubmitBtn">Simpan Kucing &amp; Buat QR</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL PRATINJAU TAG QR AKRILIK DEPAN-BELAKANG -->
    <div class="modal-backdrop" id="qrPreviewModal" role="dialog" aria-modal="true" aria-labelledby="qrModalTitle">
        <div class="modal-box modal-qr">
            <div class="modal-header">
                <h2 class="modal-title" id="qrModalTitle">Tag Kalung Akrilik QR</h2>
                <button type="button" class="alert-close" onclick="closeModal('qrPreviewModal')" aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body">
                <div class="acrylic-stage">
                    <div class="acrylic-card">
                        <div class="acrylic-svg-frame" id="qrModalFrontSlot"></div>
                        <span class="acrylic-caption">Sisi Depan</span>
                    </div>
                    <div class="acrylic-card">
                        <div class="acrylic-svg-frame" id="qrModalBackSlot"></div>
                        <span class="acrylic-caption">Sisi Belakang</span>
                    </div>
                </div>

                <div class="qr-meta-bar">
                    <div>
                        <div style="color:var(--text-muted); font-size:11px; font-weight:700; text-transform:uppercase;">Payload QR</div>
                        <div style="font-family:ui-monospace,Consolas,monospace; font-weight:600; margin-top:2px;" id="qrModalPayload"></div>
                    </div>
                    <div>
                        <div style="color:var(--text-muted); font-size:11px; font-weight:700; text-transform:uppercase;">Diterbitkan</div>
                        <div style="font-weight:500; margin-top:2px;" id="qrModalIssued"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content:flex-end; gap:8px; flex-wrap:wrap;">
                <a id="qrDownloadPng" href="#" download class="btn btn-neutral btn-sm">Unduh QR (PNG)</a>
                <button type="button" id="qrDownloadFront" class="btn btn-neutral btn-sm" onclick="downloadCurrentCatTagPng('front')">Unduh Depan (PNG)</button>
                <button type="button" id="qrDownloadBack" class="btn btn-neutral btn-sm" onclick="downloadCurrentCatTagPng('back')">Unduh Belakang (PNG)</button>
                <a id="qrOpenSheet" href="#" download class="btn btn-primary btn-sm">Unduh PDF</a>
            </div>
        </div>
    </div>

    <!-- LIGHTBOX GALERI FOTO KUCING -->
    <div class="photo-lightbox" id="photoLightbox" role="dialog" aria-modal="true" aria-label="Pratinjau foto kucing">
        <button type="button" class="lightbox-close" onclick="closeLightbox()" aria-label="Tutup pratinjau">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
        </button>
        <button type="button" class="lightbox-nav lightbox-prev" id="lbPrevBtn" onclick="stepLightbox(-1)" aria-label="Foto sebelumnya">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
        </button>
        <div class="lightbox-stage">
            <img id="lbImage" src="" alt="Foto kucing">
        </div>
        <button type="button" class="lightbox-nav lightbox-next" id="lbNextBtn" onclick="stepLightbox(1)" aria-label="Foto berikutnya">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
        </button>
        <div class="lightbox-bar">
            <div class="lightbox-meta">
                <strong id="lbCatName">Kucing</strong>
                <span class="lightbox-pill" id="lbAnglePill">Depan</span>
                <span class="lightbox-pill is-primary" id="lbPrimaryPill" style="display:none;">Foto Utama</span>
                <span id="lbCounter" style="color:rgba(255,255,255,0.72); font-size:12px;">1 / 1</span>
            </div>
            <div class="lightbox-actions">
                <button type="button" class="lightbox-btn" id="lbSetPrimaryBtn" onclick="lightboxSetPrimary()" style="display:none;">★ Jadikan Foto Utama</button>
                <button type="button" class="lightbox-btn is-danger" id="lbDeleteBtn" onclick="lightboxDeletePhoto()" style="display:none;">Hapus Foto</button>
            </div>
        </div>
    </div>

    <script>
        let currentDetailCat = null;
        let currentEditCat = null;
        let catSearchAbort = null;

        const PHOTO_ANGLE_OPTIONS = [
            { value: 'front', label: 'Depan' },
            { value: 'face', label: 'Wajah' },
            { value: 'left', label: 'Sisi Kiri' },
            { value: 'right', label: 'Sisi Kanan' },
            { value: 'tail', label: 'Ekor' },
        ];
        const CSRF_TOKEN = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

        // Pending multi-file queues: { file: File, angle: string, previewUrl: string }
        let formPendingPhotos = [];
        let detailPendingPhotos = [];
        let lightboxState = { cat: null, index: 0, context: 'detail' };

        /* ================= ZERO-RELOAD LIVE SEARCH & CUSTOM DROPDOWNS ================= */
        function buildCatalogUrl() {
            const form = document.getElementById('catalogFilterForm');
            const params = new URLSearchParams();
            const fd = new FormData(form);
            fd.forEach(function (val, key) {
                const trimmed = String(val || '').trim();
                if (trimmed !== '') params.set(key, trimmed);
            });
            const qs = params.toString();
            return '/admin/cats' + (qs ? ('?' + qs) : '');
        }

        async function refreshCatalogTableInPlace() {
            const url = buildCatalogUrl();
            const wrap = document.getElementById('catSearchWrap');
            if (catSearchAbort) catSearchAbort.abort();
            catSearchAbort = new AbortController();
            if (wrap) wrap.classList.add('is-searching');

            try {
                const res = await fetch(url, {
                    signal: catSearchAbort.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextTable = doc.getElementById('catTableRegion');
                const nextReset = doc.getElementById('catResetSlot');
                if (nextTable) {
                    document.getElementById('catTableRegion').innerHTML = nextTable.innerHTML;
                }
                if (nextReset) {
                    document.getElementById('catResetSlot').innerHTML = nextReset.innerHTML;
                }
                window.history.replaceState({}, '', url);
            } catch (err) {
                if (err && err.name === 'AbortError') return;
                window.location.href = url;
            } finally {
                if (wrap) wrap.classList.remove('is-searching');
            }
        }

        function closeAllDropdowns() {
            document.querySelectorAll('.custom-dd.open').forEach(function (dd) {
                dd.classList.remove('open');
                const btn = dd.querySelector('.custom-dd-trigger');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            });
        }

        document.querySelectorAll('.custom-dd').forEach(function (dd) {
            const trigger = dd.querySelector('.custom-dd-trigger');
            const hiddenInput = dd.querySelector('input[type="hidden"]');

            trigger.addEventListener('click', function (e) {
                e.stopPropagation();
                const willOpen = !dd.classList.contains('open');
                closeAllDropdowns();
                if (willOpen) {
                    dd.classList.add('open');
                    trigger.setAttribute('aria-expanded', 'true');
                }
            });

            dd.querySelectorAll('.custom-dd-option').forEach(function (opt) {
                opt.addEventListener('click', function () {
                    hiddenInput.value = opt.dataset.value || '';
                    closeAllDropdowns();
                    document.getElementById('catalogFilterForm').submit();
                });
            });
        });

        document.addEventListener('click', closeAllDropdowns);

        // Live debounced search without page reload so input NEVER loses focus or cursor
        (function initLiveSearch() {
            const form = document.getElementById('catalogFilterForm');
            const searchInput = document.getElementById('searchInput');
            if (!searchInput || !form) return;
            let debounceTimer = null;

            searchInput.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(function () {
                    refreshCatalogTableInPlace();
                }, 320);
            });

            form.addEventListener('submit', function (e) {
                if (document.activeElement === searchInput) {
                    e.preventDefault();
                    clearTimeout(debounceTimer);
                    refreshCatalogTableInPlace();
                }
            });
        })();

        /* ================= MODALS ================= */
        function openModal(id) {
            const el = document.getElementById(id);
            el.classList.add('open');
            document.body.style.overflow = 'hidden';
            const body = el.querySelector('.modal-body');
            if (body) body.scrollTop = 0;
        }
        function closeModal(id) {
            document.getElementById(id).classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }

        document.addEventListener('keydown', function (e) {
            const lb = document.getElementById('photoLightbox');
            if (lb && lb.classList.contains('open')) {
                if (e.key === 'Escape') {
                    closeLightbox();
                } else if (e.key === 'ArrowLeft') {
                    stepLightbox(-1);
                } else if (e.key === 'ArrowRight') {
                    stepLightbox(1);
                }
                return;
            }
            if (e.key === 'Escape') {
                closeAllDropdowns();
                closeModal('catDetailModal');
                closeModal('catFormModal');
                closeModal('qrPreviewModal');
            }
        });

        document.getElementById('photoLightbox').addEventListener('click', function (e) {
            if (e.target === this) closeLightbox();
        });

        document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) closeModal(backdrop.id);
            });
        });

        /* ================= MULTI-PHOTO GALLERY, DROPZONE & LIGHTBOX ================= */
        function clearPendingQueue(queue) {
            queue.forEach(function (item) {
                if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
            });
            queue.length = 0;
        }

        function addFilesToQueue(fileList, queue, maxTotal) {
            const files = Array.from(fileList || []);
            let skipped = 0;
            files.forEach(function (file) {
                if (!file.type || !file.type.startsWith('image/')) {
                    skipped++;
                    return;
                }
                if (file.size > 5 * 1024 * 1024) {
                    skipped++;
                    return;
                }
                if (queue.length >= maxTotal) {
                    skipped++;
                    return;
                }
                queue.push({
                    file: file,
                    angle: 'front',
                    previewUrl: URL.createObjectURL(file),
                });
            });
            return skipped;
        }

        function syncFormExtraInput() {
            const input = document.getElementById('f_extra_photos_input');
            if (!input || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            formPendingPhotos.forEach(function (item) {
                dt.items.add(item.file);
            });
            input.files = dt.files;
        }

        function renderPendingGrid(gridEl, queue, isFormMode, onChanged) {
            gridEl.innerHTML = '';
            if (!queue.length) {
                gridEl.style.display = 'none';
                if (onChanged) onChanged();
                return;
            }
            gridEl.style.display = 'grid';

            queue.forEach(function (item, idx) {
                const card = document.createElement('div');
                card.className = 'pending-photo-card';

                const img = document.createElement('img');
                img.className = 'pending-photo-thumb';
                img.src = item.previewUrl;
                img.alt = item.file.name || 'Pratinjau foto tambahan';
                card.appendChild(img);

                const rmBtn = document.createElement('button');
                rmBtn.type = 'button';
                rmBtn.className = 'pending-photo-remove';
                rmBtn.title = 'Hapus dari daftar unggah';
                rmBtn.setAttribute('aria-label', 'Hapus foto dari daftar unggah');
                rmBtn.textContent = '×';
                rmBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
                    queue.splice(idx, 1);
                    if (isFormMode) syncFormExtraInput();
                    renderPendingGrid(gridEl, queue, isFormMode, onChanged);
                });
                card.appendChild(rmBtn);

                const foot = document.createElement('div');
                foot.className = 'pending-photo-foot';
                const sel = document.createElement('select');
                if (isFormMode) sel.name = 'photo_angles[]';
                sel.setAttribute('aria-label', 'Sudut foto');
                PHOTO_ANGLE_OPTIONS.forEach(function (opt) {
                    const o = document.createElement('option');
                    o.value = opt.value;
                    o.textContent = opt.label;
                    if (opt.value === item.angle) o.selected = true;
                    sel.appendChild(o);
                });
                sel.addEventListener('change', function () {
                    item.angle = sel.value;
                });
                foot.appendChild(sel);
                card.appendChild(foot);

                gridEl.appendChild(card);
            });

            if (onChanged) onChanged();
        }

        function bindDropzone(zoneId, inputId, queue, gridId, isFormMode, onChanged) {
            const zone = document.getElementById(zoneId);
            const input = document.getElementById(inputId);
            const grid = document.getElementById(gridId);
            if (!zone || !input || !grid) return;

            input.addEventListener('change', function () {
                const skipped = addFilesToQueue(input.files, queue, 10);
                if (isFormMode) {
                    syncFormExtraInput();
                } else {
                    input.value = '';
                }
                renderPendingGrid(grid, queue, isFormMode, onChanged);
                if (skipped > 0) {
                    const fbId = isFormMode ? 'f_gallery_feedback' : 'd_gallery_feedback';
                    showGalleryFeedback(fbId, 'Beberapa berkas dilewati (maks. 10 foto, JPG/PNG maks. 5 MB).', true);
                }
            });

            ['dragenter', 'dragover'].forEach(function (evt) {
                zone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    zone.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (evt) {
                zone.addEventListener(evt, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    zone.classList.remove('is-dragover');
                });
            });
            zone.addEventListener('drop', function (e) {
                const files = e.dataTransfer ? e.dataTransfer.files : null;
                if (!files || !files.length) return;
                const skipped = addFilesToQueue(files, queue, 10);
                if (isFormMode) syncFormExtraInput();
                renderPendingGrid(grid, queue, isFormMode, onChanged);
                if (skipped > 0) {
                    const fbId = isFormMode ? 'f_gallery_feedback' : 'd_gallery_feedback';
                    showGalleryFeedback(fbId, 'Beberapa berkas dilewati (maks. 10 foto, JPG/PNG maks. 5 MB).', true);
                }
            });
        }

        function showGalleryFeedback(elId, msg, isErr) {
            const el = document.getElementById(elId);
            if (!el) return;
            if (!msg) {
                el.className = 'gallery-feedback';
                el.textContent = '';
                return;
            }
            el.textContent = msg;
            el.className = 'gallery-feedback ' + (isErr ? 'is-err' : 'is-ok');
            clearTimeout(el._hideTimer);
            el._hideTimer = setTimeout(function () {
                el.className = 'gallery-feedback';
            }, 4000);
        }

        function applyPhotosUpdateToState(catId, payload) {
            const targets = [currentDetailCat, currentEditCat].filter(function (c) {
                return c && c.id === catId;
            });
            targets.forEach(function (c) {
                c.photo_url = payload.photo_url;
                c.primary_photo_media_id = payload.primary_photo_media_id;
                c.photos = payload.photos || [];
            });

            if (currentDetailCat && currentDetailCat.id === catId) {
                updateDetailHeroPhoto(currentDetailCat);
                renderDetailGallery(currentDetailCat);
            }
            if (currentEditCat && currentEditCat.id === catId) {
                updateFormPrimaryPreview(currentEditCat.photo_url);
                renderFormExistingGallery(currentEditCat);
            }
            refreshCatalogTableInPlace();
        }

        function updateDetailHeroPhoto(cat) {
            const photoEl = document.getElementById('d_photo');
            const avatarEl = document.getElementById('d_avatar');
            if (cat.photo_url) {
                photoEl.src = cat.photo_url;
                photoEl.style.display = 'block';
                avatarEl.style.display = 'none';
            } else {
                photoEl.style.display = 'none';
                avatarEl.textContent = (cat.name || 'K').substring(0, 1).toUpperCase();
                avatarEl.style.display = 'inline-flex';
            }
        }

        function updateFormPrimaryPreview(url) {
            const preview = document.getElementById('f_photo_preview');
            const placeholder = document.getElementById('f_photo_placeholder');
            const label = document.getElementById('f_photo_btn_label');
            if (url) {
                preview.src = url;
                preview.style.display = 'block';
                if (placeholder) placeholder.style.display = 'none';
                if (label) label.textContent = 'Ganti Foto Utama';
            } else {
                preview.style.display = 'none';
                preview.src = '';
                if (placeholder) placeholder.style.display = 'inline-flex';
                if (label) label.textContent = 'Pilih Foto Utama';
            }
        }

        function buildGalleryCard(cat, photo, idx, context) {
            const card = document.createElement('div');
            card.className = 'gallery-card' + (photo.is_primary ? ' is-primary' : '');
            card.setAttribute('tabindex', '0');
            card.setAttribute('role', 'button');
            card.setAttribute('aria-label', 'Lihat foto ' + (photo.angle_label || 'kucing'));

            const img = document.createElement('img');
            img.src = photo.url;
            img.alt = cat.name + ' - ' + (photo.angle_label || 'Foto');
            img.loading = 'lazy';
            card.appendChild(img);

            if (photo.is_primary) {
                const badge = document.createElement('span');
                badge.className = 'gallery-badge-primary';
                badge.textContent = 'Utama';
                card.appendChild(badge);
            }

            if (photo.angle_label) {
                const anglePill = document.createElement('span');
                anglePill.className = 'gallery-badge-angle';
                anglePill.textContent = photo.angle_label;
                card.appendChild(anglePill);
            }

            if (!cat.trashed && photo.id) {
                const actions = document.createElement('div');
                actions.className = 'gallery-card-actions';

                if (!photo.is_primary) {
                    const starBtn = document.createElement('button');
                    starBtn.type = 'button';
                    starBtn.className = 'gallery-mini-btn';
                    starBtn.title = 'Jadikan Foto Utama';
                    starBtn.setAttribute('aria-label', 'Jadikan Foto Utama');
                    starBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>';
                    starBtn.addEventListener('click', function (ev) {
                        ev.stopPropagation();
                        setCatPrimaryPhoto(cat.id, photo.id, context);
                    });
                    actions.appendChild(starBtn);
                }

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'gallery-mini-btn is-danger';
                delBtn.title = 'Hapus Foto';
                delBtn.setAttribute('aria-label', 'Hapus Foto');
                delBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>';
                delBtn.addEventListener('click', function (ev) {
                    ev.stopPropagation();
                    deleteCatPhoto(cat.id, photo.id, context);
                });
                actions.appendChild(delBtn);

                card.appendChild(actions);
            }

            card.addEventListener('click', function () {
                openLightbox(cat, idx, context);
            });
            card.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter' || ev.key === ' ') {
                    ev.preventDefault();
                    openLightbox(cat, idx, context);
                }
            });

            return card;
        }

        function renderDetailGallery(cat) {
            const photos = cat.photos || [];
            const grid = document.getElementById('d_gallery_grid');
            const empty = document.getElementById('d_gallery_empty');
            const countEl = document.getElementById('d_gallery_count');
            const addBtn = document.getElementById('d_add_photo_btn');

            countEl.textContent = photos.length + ' foto';
            addBtn.style.display = !cat.trashed ? 'inline-flex' : 'none';

            grid.innerHTML = '';
            if (!photos.length) {
                grid.style.display = 'none';
                empty.style.display = 'block';
                return;
            }
            empty.style.display = 'none';
            grid.style.display = 'grid';

            photos.forEach(function (photo, idx) {
                grid.appendChild(buildGalleryCard(cat, photo, idx, 'detail'));
            });
        }

        function renderFormExistingGallery(cat) {
            const wrap = document.getElementById('f_existing_gallery_wrap');
            const grid = document.getElementById('f_existing_gallery_grid');
            const count = document.getElementById('f_existing_count');
            const photos = (cat && cat.photos) ? cat.photos : [];

            if (!cat || !photos.length) {
                wrap.style.display = 'none';
                grid.innerHTML = '';
                return;
            }
            wrap.style.display = 'block';
            count.textContent = '(' + photos.length + ' foto)';
            grid.innerHTML = '';
            photos.forEach(function (photo, idx) {
                grid.appendChild(buildGalleryCard(cat, photo, idx, 'form'));
            });
        }

        function toggleDetailUploader(forceState) {
            const panel = document.getElementById('d_quick_uploader');
            const willOpen = typeof forceState === 'boolean' ? forceState : !panel.classList.contains('open');
            panel.classList.toggle('open', willOpen);
            if (!willOpen) {
                clearPendingQueue(detailPendingPhotos);
                renderPendingGrid(document.getElementById('d_pending_grid'), detailPendingPhotos, false, updateDetailUploadBtn);
            }
        }

        function updateDetailUploadBtn() {
            const btn = document.getElementById('d_upload_submit_btn');
            if (!btn) return;
            const n = detailPendingPhotos.length;
            btn.disabled = n === 0;
            btn.textContent = n > 0 ? ('Unggah ' + n + ' Foto') : 'Unggah Foto';
        }

        async function submitDetailPhotos() {
            if (!currentDetailCat || !detailPendingPhotos.length) return;
            const btn = document.getElementById('d_upload_submit_btn');
            btn.disabled = true;
            btn.textContent = 'Mengunggah...';

            const fd = new FormData();
            detailPendingPhotos.forEach(function (item) {
                fd.append('photos[]', item.file);
                fd.append('photo_angles[]', item.angle || 'front');
            });

            try {
                const res = await fetch('/admin/cats/' + currentDetailCat.id + '/photos', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: fd,
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    throw new Error(json.message || 'Gagal mengunggah foto tambahan.');
                }
                toggleDetailUploader(false);
                applyPhotosUpdateToState(currentDetailCat.id, json.data);
                showGalleryFeedback('d_gallery_feedback', json.message || 'Foto tambahan berhasil diunggah.', false);
            } catch (err) {
                showGalleryFeedback('d_gallery_feedback', err.message || 'Gagal mengunggah foto.', true);
                updateDetailUploadBtn();
            }
        }

        async function setCatPrimaryPhoto(catId, photoId, context) {
            const fbId = context === 'form' ? 'f_gallery_feedback' : 'd_gallery_feedback';
            try {
                const res = await fetch('/admin/cats/' + catId + '/photos/' + photoId + '/primary', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    throw new Error(json.message || 'Gagal memperbarui foto utama.');
                }
                applyPhotosUpdateToState(catId, json.data);
                showGalleryFeedback(fbId, json.message || 'Foto utama diperbarui.', false);
                if (document.getElementById('photoLightbox').classList.contains('open')) {
                    lightboxState.index = 0;
                    renderLightbox();
                }
            } catch (err) {
                showGalleryFeedback(fbId, err.message || 'Gagal memperbarui foto utama.', true);
            }
        }

        async function deleteCatPhoto(catId, photoId, context) {
            if (!confirm('Hapus foto ini dari galeri kucing?')) return;
            const fbId = context === 'form' ? 'f_gallery_feedback' : 'd_gallery_feedback';
            try {
                const res = await fetch('/admin/cats/' + catId + '/photos/' + photoId + '/delete', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    throw new Error(json.message || 'Gagal menghapus foto.');
                }
                applyPhotosUpdateToState(catId, json.data);
                showGalleryFeedback(fbId, json.message || 'Foto berhasil dihapus.', false);
                if (document.getElementById('photoLightbox').classList.contains('open')) {
                    const remaining = (lightboxState.cat && lightboxState.cat.photos) ? lightboxState.cat.photos : [];
                    if (!remaining.length) {
                        closeLightbox();
                    } else {
                        lightboxState.index = Math.min(lightboxState.index, remaining.length - 1);
                        renderLightbox();
                    }
                }
            } catch (err) {
                showGalleryFeedback(fbId, err.message || 'Gagal menghapus foto.', true);
            }
        }

        function openLightbox(cat, index, context) {
            const photos = cat.photos || [];
            if (!photos.length) return;
            lightboxState = { cat: cat, index: index, context: context || 'detail' };
            renderLightbox();
            document.getElementById('photoLightbox').classList.add('open');
        }

        function closeLightbox() {
            document.getElementById('photoLightbox').classList.remove('open');
        }

        function stepLightbox(delta) {
            if (!lightboxState.cat || !(lightboxState.cat.photos || []).length) return;
            const len = lightboxState.cat.photos.length;
            lightboxState.index = (lightboxState.index + delta + len) % len;
            renderLightbox();
        }

        function renderLightbox() {
            const cat = lightboxState.cat;
            const photos = (cat && cat.photos) ? cat.photos : [];
            if (!photos.length) return;
            const photo = photos[lightboxState.index] || photos[0];

            document.getElementById('lbImage').src = photo.url;
            document.getElementById('lbCatName').textContent = cat.name || 'Kucing';
            document.getElementById('lbAnglePill').textContent = photo.angle_label || 'Depan';
            document.getElementById('lbPrimaryPill').style.display = photo.is_primary ? 'inline-flex' : 'none';
            document.getElementById('lbCounter').textContent = (lightboxState.index + 1) + ' / ' + photos.length;

            const multi = photos.length > 1;
            document.getElementById('lbPrevBtn').style.display = multi ? 'inline-flex' : 'none';
            document.getElementById('lbNextBtn').style.display = multi ? 'inline-flex' : 'none';

            const canManage = !cat.trashed && Boolean(photo.id);
            document.getElementById('lbSetPrimaryBtn').style.display = (canManage && !photo.is_primary) ? 'inline-flex' : 'none';
            document.getElementById('lbDeleteBtn').style.display = canManage ? 'inline-flex' : 'none';
        }

        function lightboxSetPrimary() {
            const cat = lightboxState.cat;
            const photo = cat && cat.photos ? cat.photos[lightboxState.index] : null;
            if (!cat || !photo || !photo.id) return;
            setCatPrimaryPhoto(cat.id, photo.id, lightboxState.context);
        }

        function lightboxDeletePhoto() {
            const cat = lightboxState.cat;
            const photo = cat && cat.photos ? cat.photos[lightboxState.index] : null;
            if (!cat || !photo || !photo.id) return;
            deleteCatPhoto(cat.id, photo.id, lightboxState.context);
        }

        bindDropzone('f_multi_dropzone', 'f_extra_photos_input', formPendingPhotos, 'f_pending_photos_grid', true);
        bindDropzone('d_multi_dropzone', 'd_extra_photos_input', detailPendingPhotos, 'd_pending_grid', false, updateDetailUploadBtn);

        function openDetailModal(cat) {
            currentDetailCat = cat;
            document.getElementById('detailCatTitle').textContent = 'Detail Kucing — ' + cat.name;
            document.getElementById('d_name').textContent = cat.name;
            document.getElementById('d_ulid').textContent = 'ID: ' + cat.id;
            document.getElementById('d_code').textContent = 'Kode Kalung: ' + cat.unique_code;
            document.getElementById('d_copy_btn').textContent = 'Salin ID';

            updateDetailHeroPhoto(cat);
            showGalleryFeedback('d_gallery_feedback', '', false);
            toggleDetailUploader(false);
            renderDetailGallery(cat);

            const hp = document.getElementById('d_health_pill');
            hp.textContent = cat.health_label;
            hp.className = 'badge ' + (cat.health_status === 'HEALTHY' ? 'badge-success' : (cat.health_status === 'UNDER_CARE' ? 'badge-warning' : 'badge-danger'));

            const ap = document.getElementById('d_adoption_pill');
            ap.textContent = cat.adoption_label;
            ap.className = 'badge ' + (cat.adoption_status === 'READY' ? 'badge-success' : (cat.adoption_status === 'ADOPTED' ? 'badge-info' : 'badge-neutral'));

            document.getElementById('d_presence_pill').textContent = cat.presence_label;

            document.getElementById('d_gender').textContent = cat.gender_label || '—';
            document.getElementById('d_age').textContent = cat.age_label || '—';
            document.getElementById('d_primary_color').textContent = cat.primary_color || cat.color_pattern || '—';
            document.getElementById('d_fur_pattern').textContent = cat.fur_pattern || '—';
            document.getElementById('d_territory').textContent = cat.territory_name || '—';
            document.getElementById('d_rarity').textContent = cat.game_rarity || '—';

            document.getElementById('d_health').textContent = cat.health_label || '—';
            document.getElementById('d_steril').textContent = cat.is_sterilized === '1' ? 'Sudah Steril' : (cat.is_sterilized === '0' ? 'Belum Steril' : 'Belum diketahui');
            document.getElementById('d_vaksin').textContent = cat.is_vaccinated === '1' ? 'Sudah Vaksin' : (cat.is_vaccinated === '0' ? 'Belum Vaksin' : 'Belum diketahui');
            document.getElementById('d_vaksin_date').textContent = cat.vaccinated_at || '—';
            document.getElementById('d_vaksin_notes').textContent = cat.vaccination_notes || '—';
            document.getElementById('d_special_needs').textContent = cat.special_needs || '—';

            const traits = cat.traits || {};
            document.getElementById('d_trait_marks').textContent = traits.physical_marks || '—';
            document.getElementById('d_trait_ear').textContent = traits.ear_tip || '—';
            document.getElementById('d_trait_tail').textContent = traits.tail_type || '—';
            document.getElementById('d_trait_eye').textContent = traits.eye_color || '—';

            document.getElementById('d_temperament').textContent = cat.temperament || '—';
            document.getElementById('d_description').textContent = cat.description || 'Belum ada deskripsi tambahan.';

            document.getElementById('d_qr_btn').style.display = cat.has_qr && !cat.trashed ? 'inline-flex' : 'none';
            document.getElementById('d_edit_btn').style.display = !cat.trashed ? 'inline-flex' : 'none';

            openModal('catDetailModal');
        }

        function copyDetailId() {
            if (!currentDetailCat) return;
            if (navigator.clipboard) {
                navigator.clipboard.writeText(currentDetailCat.id).then(function () {
                    document.getElementById('d_copy_btn').textContent = 'Tersalin';
                });
            }
        }

        function openEditFromDetail() {
            if (!currentDetailCat) return;
            closeModal('catDetailModal');
            openEditModal(currentDetailCat);
        }

        function openQrFromDetail() {
            if (!currentDetailCat) return;
            closeModal('catDetailModal');
            openQrModal(currentDetailCat.id, currentDetailCat.name, currentDetailCat.unique_code);
        }

        function previewPhotoInput(input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function (ev) {
                    updateFormPrimaryPreview(ev.target.result);
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function openCreateModal() {
            currentEditCat = null;
            const form = document.getElementById('catFormEl');
            form.reset();
            form.action = '/admin/cats';
            document.getElementById('catFormTitle').textContent = 'Tambah Kucing Baru';
            document.getElementById('catFormSubmitBtn').textContent = 'Simpan Kucing & Buat QR';
            document.getElementById('f_gender').value = 'UNKNOWN';
            document.getElementById('f_age_group').value = 'ADULT';
            document.getElementById('f_health_status').value = 'HEALTHY';
            document.getElementById('f_adoption_status').value = 'UNREVIEWED';
            document.getElementById('f_presence_status').value = 'ON_CAMPUS';
            document.getElementById('f_photo_angle').value = 'front';
            updateFormPrimaryPreview(null);
            clearPendingQueue(formPendingPhotos);
            syncFormExtraInput();
            renderPendingGrid(document.getElementById('f_pending_photos_grid'), formPendingPhotos, true);
            showGalleryFeedback('f_gallery_feedback', '', false);
            renderFormExistingGallery(null);
            openModal('catFormModal');
        }

        function openEditModal(cat) {
            currentEditCat = cat;
            const form = document.getElementById('catFormEl');
            form.reset();
            form.action = '/admin/cats/' + cat.id + '/update';
            document.getElementById('catFormTitle').textContent = 'Edit Kucing — ' + cat.name;
            document.getElementById('catFormSubmitBtn').textContent = 'Simpan Perubahan';

            document.getElementById('f_name').value = cat.name || '';
            document.getElementById('f_unique_code').value = cat.unique_code || '';
            document.getElementById('f_gender').value = cat.gender || 'UNKNOWN';
            document.getElementById('f_age_group').value = cat.age_group || 'UNKNOWN';
            document.getElementById('f_primary_color').value = cat.primary_color || '';
            document.getElementById('f_fur_pattern').value = cat.fur_pattern || '';
            document.getElementById('f_territory_id').value = cat.territory_id || '';
            document.getElementById('f_health_status').value = cat.health_status || 'HEALTHY';
            document.getElementById('f_is_sterilized').value = cat.is_sterilized ?? '';
            document.getElementById('f_is_vaccinated').value = cat.is_vaccinated ?? '';
            document.getElementById('f_vaccinated_at').value = cat.vaccinated_at || '';
            document.getElementById('f_vaccination_notes').value = cat.vaccination_notes || '';
            document.getElementById('f_temperament').value = cat.temperament || '';
            document.getElementById('f_special_needs').value = cat.special_needs || '';
            document.getElementById('f_adoption_status').value = cat.adoption_status || 'UNREVIEWED';
            document.getElementById('f_presence_status').value = cat.presence_status || 'ON_CAMPUS';
            document.getElementById('f_description').value = cat.description || '';

            const traits = cat.traits || {};
            document.getElementById('f_traits_marks').value = traits.physical_marks || '';
            document.getElementById('f_traits_ear').value = traits.ear_tip || '';
            document.getElementById('f_traits_tail').value = traits.tail_type || '';
            document.getElementById('f_traits_eye').value = traits.eye_color || '';

            document.getElementById('f_photo_angle').value = 'front';
            updateFormPrimaryPreview(cat.photo_url || null);
            clearPendingQueue(formPendingPhotos);
            syncFormExtraInput();
            renderPendingGrid(document.getElementById('f_pending_photos_grid'), formPendingPhotos, true);
            showGalleryFeedback('f_gallery_feedback', '', false);
            renderFormExistingGallery(cat);
            openModal('catFormModal');
        }

        let currentQrCat = null;

        async function exportSvgTemplateToPng(svgMarkup, filename, scaleFactor) {
            if (document.fonts && document.fonts.ready) {
                try { await document.fonts.ready; } catch (_) {}
            }
            const parser = new DOMParser();
            const doc = parser.parseFromString(svgMarkup, 'image/svg+xml');
            const svgEl = doc.documentElement;
            const vb = (svgEl.getAttribute('viewBox') || '0 0 400 338').trim().split(/\s+/).map(Number);
            const rawW = vb[2] || Number(svgEl.getAttribute('width')) || 400;
            const rawH = vb[3] || Number(svgEl.getAttribute('height')) || 338;
            const mult = scaleFactor || 4;
            const outW = Math.round(rawW * mult);
            const outH = Math.round(rawH * mult);

            svgEl.setAttribute('width', String(outW));
            svgEl.setAttribute('height', String(outH));

            const serialized = new XMLSerializer().serializeToString(svgEl);
            const svgBlob = new Blob([serialized], { type: 'image/svg+xml;charset=utf-8' });
            const url = URL.createObjectURL(svgBlob);

            try {
                const img = await new Promise(function (resolve, reject) {
                    const image = new Image();
                    image.onload = function () { resolve(image); };
                    image.onerror = reject;
                    image.src = url;
                });

                const canvas = document.createElement('canvas');
                canvas.width = outW;
                canvas.height = outH;
                const ctx = canvas.getContext('2d');
                ctx.clearRect(0, 0, outW, outH);
                ctx.drawImage(img, 0, 0, outW, outH);

                const pngBlob = await new Promise(function (resolve) {
                    canvas.toBlob(resolve, 'image/png');
                });
                if (!pngBlob) throw new Error('Canvas PNG export failed');

                const dlUrl = URL.createObjectURL(pngBlob);
                const link = document.createElement('a');
                link.href = dlUrl;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setTimeout(function () { URL.revokeObjectURL(dlUrl); }, 1500);
            } finally {
                URL.revokeObjectURL(url);
            }
        }

        async function downloadCurrentCatTagPng(side) {
            if (!currentQrCat) return;
            const btn = document.getElementById(side === 'front' ? 'qrDownloadFront' : 'qrDownloadBack');
            const tpl = side === 'front'
                ? document.getElementById('qr-pure-front-' + currentQrCat.id)
                : document.getElementById('qr-pure-back-shared');
            if (!tpl) return;

            const safeCode = String(currentQrCat.code || currentQrCat.id).replace(/[^A-Za-z0-9\-_]/g, '') || 'cat';
            const filename = side === 'front'
                ? ('tag-depan-' + safeCode + '.png')
                : 'tag-belakang-meowtopia.png';

            const origText = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Menyiapkan PNG...';
            }
            try {
                await exportSvgTemplateToPng(tpl.innerHTML, filename, 4);
            } catch (_) {
                window.location.href = '/admin/cats/' + currentQrCat.id + '/qr-download?format=' + (side === 'front' ? 'acrylic_front' : 'acrylic_back');
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = origText;
                }
            }
        }

        function openQrModal(catId, catName, uniqueCode) {
            const frontTpl = document.getElementById('qr-front-' + catId);
            const backTpl = document.getElementById('qr-back-shared');
            const meta = document.getElementById('qr-meta-' + catId);
            if (!frontTpl || !meta) return;

            currentQrCat = { id: catId, name: catName, code: uniqueCode };
            document.getElementById('qrModalTitle').textContent = 'Tag Akrilik QR — ' + catName + ' (' + uniqueCode + ')';
            document.getElementById('qrModalFrontSlot').innerHTML = frontTpl.innerHTML;
            document.getElementById('qrModalBackSlot').innerHTML = backTpl.innerHTML;
            document.getElementById('qrModalPayload').textContent = meta.dataset.payload || '';
            document.getElementById('qrModalIssued').textContent = meta.dataset.issued || '—';

            document.getElementById('qrDownloadPng').href = '/admin/cats/' + catId + '/qr-download?format=png';
            document.getElementById('qrOpenSheet').href = '/admin/cats/' + catId + '/qr-download?format=acrylic_pdf';

            openModal('qrPreviewModal');
        }
    </script>
</body>
</html>
