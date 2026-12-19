<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Poster QR Spot — {{ isset($spot) && $spot ? ($spot->code . ' — ' . $spot->name) : 'Daftar Feeding Spot' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            color: #1C1917;
            margin: 0;
            padding: 24px;
            background: #EFE7DC;
        }
        .toolbar {
            max-width: 920px;
            margin: 0 auto 18px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 36px;
            padding: 0 14px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary { background: #EA580C; color: #FFFFFF; }
        .btn-primary:hover { background: #C2410C; }
        .btn-neutral { background: #FFFFFF; color: #44403C; border-color: #D6CCC0; }
        .btn-neutral:hover { background: #FAF7F2; }

        .sheet-list {
            display: flex;
            flex-direction: column;
            gap: 28px;
            align-items: center;
        }
        .poster-card {
            width: 100%;
            max-width: 920px;
            background: #FFFFFF;
            border: 1.5px solid #E6DFD6;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 18px 42px rgba(28, 25, 23, 0.10);
            page-break-inside: avoid;
        }
        .poster-card + .poster-card {
            page-break-before: always;
        }
        .poster-header {
            background-color: #EA580C;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='380' height='86' viewBox='0 0 380 86'%3E%3Cg fill='%23FFFFFF' fill-opacity='0.14'%3E%3Cg transform='translate(40,60) rotate(-18) scale(0.95)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(114,26) rotate(22) scale(1.1)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(190,56) rotate(-24) scale(1.25)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(264,26) rotate(16) scale(1.08)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(334,58) rotate(-14) scale(1.32)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right center;
            padding: 20px 30px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .brand-row {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .brand-logo-wrap {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            overflow: hidden;
            background: #FFFFFF;
            border: 2px solid #FFFFFF;
            flex-shrink: 0;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.14);
        }
        .brand-logo-wrap img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: scale(1.30);
            display: block;
        }
        .brand-title {
            font-size: 22px;
            font-weight: 800;
            color: #FFFFFF;
            letter-spacing: -0.02em;
            line-height: 1.1;
        }
        .brand-sub {
            font-size: 11px;
            font-weight: 700;
            color: #FFEDD5;
            letter-spacing: 0.08em;
            margin-top: 3px;
        }

        .poster-body {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
            gap: 32px;
            padding: 30px 32px 32px 32px;
            align-items: center;
        }
        .spot-name {
            font-size: 30px;
            font-weight: 800;
            color: #1C1917;
            letter-spacing: -0.025em;
            line-height: 1.18;
            margin: 0;
        }
        .spot-location {
            font-size: 14px;
            font-weight: 600;
            color: #78716C;
            margin-top: 6px;
        }
        .poster-divider {
            height: 1px;
            background: #EADFD2;
            margin: 20px 0;
        }
        .steps-heading {
            font-size: 11.5px;
            font-weight: 800;
            color: #EA580C;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin: 0 0 14px 0;
        }
        .steps-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .step-item {
            display: flex;
            align-items: flex-start;
            gap: 13px;
        }
        .step-num {
            width: 28px;
            height: 28px;
            border-radius: 999px;
            background: #EA580C;
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .step-title {
            font-size: 14.5px;
            font-weight: 700;
            color: #1C1917;
            line-height: 1.25;
        }
        .step-desc {
            font-size: 12.5px;
            color: #57534E;
            margin-top: 2px;
            line-height: 1.4;
        }
        .manual-box {
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px solid #EAE4DC;
        }
        .manual-label {
            font-size: 10.5px;
            font-weight: 800;
            color: #78716C;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }
        .manual-value {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 22px;
            font-weight: 800;
            color: #1C1917;
            letter-spacing: 0.04em;
            margin-top: 3px;
        }

        .qr-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        .qr-scan-label {
            font-size: 13px;
            font-weight: 800;
            color: #EA580C;
            letter-spacing: 0.09em;
            margin-bottom: 6px;
        }
        .qr-frame {
            position: relative;
            padding: 12px;
            background: #FFFFFF;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .qr-frame .vf {
            position: absolute;
            width: 28px;
            height: 28px;
            border-color: #EA580C;
            border-style: solid;
            pointer-events: none;
        }
        .qr-frame .vf-tl { top: -2px; left: -2px; border-width: 4px 0 0 4px; border-top-left-radius: 12px; }
        .qr-frame .vf-tr { top: -2px; right: -2px; border-width: 4px 4px 0 0; border-top-right-radius: 12px; }
        .qr-frame .vf-bl { bottom: -2px; left: -2px; border-width: 0 0 4px 4px; border-bottom-left-radius: 12px; }
        .qr-frame .vf-br { bottom: -2px; right: -2px; border-width: 0 4px 4px 0; border-bottom-right-radius: 12px; }
        .qr-frame svg {
            width: 232px;
            height: 232px;
            display: block;
        }
        .qr-caption {
            margin-top: 12px;
            font-size: 12.5px;
            font-weight: 600;
            color: #78716C;
        }
        .store-badges-row {
            margin-top: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .store-badge-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 12px;
            border-radius: 9px;
            background: #FAF9F7;
            border: 1px solid #E2DBD2;
            color: #111827;
            text-align: left;
            line-height: 1.1;
        }
        .store-badge-sub { display: block; font-size: 8px; font-weight: 600; color: #57534E; }
        .store-badge-main { display: block; font-size: 13px; font-weight: 700; color: #111827; letter-spacing: -0.02em; }
        .card-actions {
            padding: 0 32px 22px 32px;
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }

        @media (max-width: 760px) {
            .poster-body { grid-template-columns: 1fr; }
        }
        @media print {
            body { background: #FFFFFF; padding: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .no-print { display: none !important; }
            .poster-card { box-shadow: none; border-color: #D6CCC0; }
        }
    </style>
</head>
<body>
@php
    $qrServiceInstance = app(\App\Modules\FeedingSpot\Services\FeedingSpotQrCodeService::class);
    $items = $spotItems ?? [];
    if (empty($items) && isset($spot) && $spot) {
        $fallbackPayload = $qrServiceInstance->formatSpotPayload($spot->qr_token);
        $locInfo = \App\Modules\FeedingSpot\Services\FeedingSpotManagementService::resolveCampusLocation(
            (float) $spot->latitude,
            (float) $spot->longitude,
            $spot->code,
            $spot->name
        );
        $items = [[
            'spot' => $spot,
            'payload' => $fallbackPayload,
            'qr_svg' => $qrServiceInstance->renderSvg($fallbackPayload, 252, 4),
            'location_name' => $locInfo['name'],
            'location_number' => $locInfo['number'],
        ]];
    }
@endphp

    <div class="toolbar no-print">
        <a href="/admin/feeding?tab=spots" class="btn btn-neutral">&larr; Kembali ke Dashboard</a>
        <div class="toolbar-actions">
            @if(count($items) === 1 && !empty($items[0]['spot']))
                <a href="/admin/feeding/spots/{{ $items[0]['spot']->id }}/qr-download?format=png" download class="btn btn-neutral">Unduh QR (PNG)</a>
                <a href="/admin/feeding/spots/{{ $items[0]['spot']->id }}/qr-download?format=pdf" download class="btn btn-neutral">Unduh PDF</a>
            @endif
            <button type="button" onclick="window.print()" class="btn btn-primary">Cetak Poster</button>
        </div>
    </div>

    <div class="sheet-list">
        @foreach($items as $item)
            @php
                $s = $item['spot'];
                $svg = $item['qr_svg'];
                $rawLoc = $item['location_name'] ?? '';
                $locName = trim(preg_replace('/\s*[-·|]\s*Telkom University.*$/i', '', $rawLoc) ?? $rawLoc);
                $showLoc = $locName !== ''
                    && strcasecmp($locName, 'Telkom University') !== 0
                    && strcasecmp($locName, 'Area Kampus') !== 0
                    && !str_contains(mb_strtolower($s->name, 'UTF-8'), mb_strtolower($locName, 'UTF-8'));
            @endphp
            <article class="poster-card">
                <header class="poster-header">
                    <div class="brand-row">
                        <div class="brand-logo-wrap">
                            <img src="/api/v1/feeding/assets/logo.jpg" alt="Logo Meowtopia">
                        </div>
                        <div>
                            <div class="brand-title">MEOWTOPIA</div>
                            <div class="brand-sub">TITIK PAKAN RESMI KAMPUS</div>
                        </div>
                    </div>
                </header>

                <div class="poster-body">
                    <div>
                        <h1 class="spot-name">{{ \App\Modules\FeedingSpot\Services\FeedingSpotQrCodeService::formatPosterSpotName($s->name) }}</h1>
                        @if($showLoc)
                            <div class="spot-location">{{ $locName }}</div>
                        @endif

                        <div class="poster-divider"></div>

                        <h2 class="steps-heading">Cara Memberi Pakan</h2>
                        <ol class="steps-list">
                            <li class="step-item">
                                <span class="step-num">1</span>
                                <div>
                                    <div class="step-title">Buka aplikasi Meowtopia</div>
                                    <div class="step-desc">Pilih menu Pindai QR di halaman utama.</div>
                                </div>
                            </li>
                            <li class="step-item">
                                <span class="step-num">2</span>
                                <div>
                                    <div class="step-title">Pindai QR di samping</div>
                                    <div class="step-desc">Atau ketik kode manual di bawah.</div>
                                </div>
                            </li>
                            <li class="step-item">
                                <span class="step-num">3</span>
                                <div>
                                    <div class="step-title">Beri makan &amp; foto buktinya</div>
                                    <div class="step-desc">Ambil foto pakan langsung dari kamera aplikasi.</div>
                                </div>
                            </li>
                            <li class="step-item">
                                <span class="step-num">4</span>
                                <div>
                                    <div class="step-title">Dapatkan poin &amp; tukar hadiah</div>
                                    <div class="step-desc">Kumpulkan poin untuk ditukar berbagai hadiah menarik.</div>
                                </div>
                            </li>
                        </ol>

                        <div class="manual-box">
                            <div class="manual-label">Kode Manual Spot</div>
                            <div class="manual-value">{{ $s->code }}</div>
                        </div>
                    </div>

                    <div class="qr-col">
                        <div class="qr-scan-label">PINDAI DI SINI</div>
                        <div class="qr-frame">
                            <span class="vf vf-tl"></span>
                            <span class="vf vf-tr"></span>
                            <span class="vf vf-bl"></span>
                            <span class="vf vf-br"></span>
                            {!! $svg !!}
                        </div>
                        <div class="qr-caption">Arahkan kamera aplikasi Meowtopia</div>
                        <div class="store-badges-row">
                            <span class="store-badge-chip">
                                <svg width="20" height="22" viewBox="0 0 25 27" aria-hidden="true">
                                    <path d="M1.4,2.0 C1.0,2.5 0.8,3.2 0.8,4.0 L0.8,23.0 C0.8,23.8 1.0,24.5 1.4,25.0 L13.4,13.5 Z" fill="#00C3FF"/>
                                    <path d="M1.4,2.0 L13.4,13.5 L18.0,9.0 L3.5,0.9 C2.6,0.4 1.8,0.9 1.4,2.0 Z" fill="#32BB71"/>
                                    <path d="M1.4,25.0 C1.8,26.1 2.6,26.6 3.5,26.1 L18.0,18.0 L13.4,13.5 Z" fill="#F14336"/>
                                    <path d="M18.0,9.0 L13.4,13.5 L18.0,18.0 L23.0,15.2 C24.3,14.5 24.3,12.5 23.0,11.8 Z" fill="#FFC800"/>
                                </svg>
                                <span>
                                    <span class="store-badge-sub">GET IT ON</span>
                                    <span class="store-badge-main">Google Play</span>
                                </span>
                            </span>
                            <span class="store-badge-chip">
                                <svg width="19" height="22" viewBox="0 0 20 22" fill="#111827" aria-hidden="true">
                                    <path d="M12.6 2.2 C13.5 1.1 14.1 0 13.9 0 C12.8 0.1 11.4 0.8 10.6 1.8 C9.9 2.6 9.3 3.9 9.5 5.1 C10.7 5.2 11.9 4.5 12.6 3.5 Z"/>
                                    <path d="M16.4 12.6 C16.4 10.2 18.4 9.0 18.5 8.9 C17.4 7.2 15.6 7.0 15.0 6.9 C13.5 6.8 12.1 7.8 11.4 7.8 C10.6 7.8 9.5 6.9 8.3 7.0 C6.7 7.0 5.3 7.9 4.5 9.3 C2.8 12.2 4.1 16.5 5.7 18.8 C6.5 20.0 7.4 21.3 8.7 21.2 C9.9 21.2 10.4 20.4 11.9 20.4 C13.3 20.4 13.8 21.2 15.1 21.2 C16.4 21.2 17.2 20.0 18.0 18.9 C18.9 17.5 19.3 16.2 19.3 16.1 C19.3 16.1 16.4 15.0 16.4 12.6 Z"/>
                                </svg>
                                <span>
                                    <span class="store-badge-sub">Download on the</span>
                                    <span class="store-badge-main">App Store</span>
                                </span>
                            </span>
                        </div>
                    </div>
                </div>

                @if(count($items) > 1)
                    <div class="card-actions no-print">
                        <a href="/admin/feeding/spots/{{ $s->id }}/qr-download?format=png" download class="btn btn-neutral">Unduh QR (PNG)</a>
                        <a href="/admin/feeding/spots/{{ $s->id }}/qr-download?format=pdf" download class="btn btn-primary">Unduh PDF</a>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</body>
</html>
