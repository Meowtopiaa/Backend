<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $ogTitle }}</title>
    <meta name="description" content="{{ $ogDescription }}">
    <meta name="theme-color" content="#FAF6F0">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Meowtopia">
    <meta property="og:locale" content="id_ID">
    <meta property="og:url" content="{{ $shareUrl }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    <meta property="og:image" content="{{ $ogImageUrl }}">
    <meta property="og:image:alt" content="Foto {{ $spot->name }} di {{ $locationName }}">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    <meta name="twitter:image" content="{{ $ogImageUrl }}">

    <style>
        :root {
            --bg: #FAF6F0;
            --surface: #FFFFFF;
            --surface-soft: #F4EDE3;
            --border: #E5D9CA;
            --ink: #231914;
            --muted: #5C4B40;
            --accent: #C04914;
            --accent-hover: #9E3A0E;
            --accent-soft: #FDF0E6;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--bg);
            color: var(--ink);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        .wrap {
            max-width: 480px;
            margin: 0 auto;
            padding: 20px 16px 36px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-weight: 800;
            font-size: 16px;
            letter-spacing: -0.02em;
            color: var(--ink);
        }

        .brand img {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid var(--border);
        }

        .campus-tag {
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
            background: var(--surface);
            border: 1px solid var(--border);
            padding: 5px 10px;
            border-radius: 999px;
        }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 12px 32px rgba(35, 25, 20, 0.06);
        }

        .hero {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 10;
            background: linear-gradient(135deg, #F5E7D7 0%, #EFE0CD 100%);
            overflow: hidden;
        }

        .hero img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .hero-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 24px;
            text-align: center;
            color: var(--muted);
        }

        .hero-fallback-icon {
            width: 56px;
            height: 56px;
            border-radius: 16px;
            background: var(--surface);
            border: 1px solid var(--border);
            display: grid;
            place-items: center;
            color: var(--accent);
        }

        .hero-fallback span {
            font-size: 13px;
            font-weight: 600;
        }

        .body {
            padding: 20px;
        }

        .status-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 12px;
            margin-bottom: 12px;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        .status-empty { background: #FDECEC; color: #9E1F1B; }
        .status-empty .status-dot { background: #D63A34; }

        .status-low { background: #FEF3DE; color: #8A4D04; }
        .status-low .status-dot { background: #D47E08; }

        .status-fresh { background: #E8F6EE; color: #165E34; }
        .status-fresh .status-dot { background: #1F8248; }

        .status-closed { background: #EFECE8; color: #4A3F38; }
        .status-closed .status-dot { background: #75685F; }

        .last-fed {
            font-size: 13px;
            color: var(--muted);
            font-weight: 500;
        }

        h1 {
            margin: 0 0 8px;
            font-size: 24px;
            line-height: 1.2;
            letter-spacing: -0.025em;
            color: var(--ink);
        }

        .location {
            display: flex;
            align-items: flex-start;
            gap: 7px;
            font-size: 14px;
            font-weight: 600;
            color: var(--muted);
            margin-bottom: 14px;
        }

        .location svg {
            flex-shrink: 0;
            margin-top: 2px;
            color: var(--accent);
        }

        .desc {
            margin: 0 0 18px;
            font-size: 14px;
            color: var(--muted);
        }

        .closed-note {
            margin: 0 0 18px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #F6F1EB;
            border: 1px solid var(--border);
            font-size: 13px;
            color: #4A3F38;
        }

        .actions {
            display: grid;
            gap: 10px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 48px;
            padding: 12px 16px;
            border-radius: 14px;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn:focus-visible {
            outline: 3px solid #231914;
            outline-offset: 2px;
        }

        .btn-primary {
            background: var(--accent);
            color: #FFFFFF;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        .btn-secondary {
            background: var(--surface-soft);
            color: var(--ink);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: #ECE2D5;
        }

        .section {
            margin-top: 16px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 18px 20px;
        }

        .section-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 12px;
        }

        .section-title {
            margin: 0;
            font-size: 15px;
            font-weight: 800;
            color: var(--ink);
        }

        .section-count {
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
        }

        .cat-list {
            display: grid;
            gap: 10px;
        }

        .cat-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px;
            border-radius: 14px;
            background: var(--bg);
            border: 1px solid #EDE3D6;
        }

        .cat-avatar {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            object-fit: cover;
            flex-shrink: 0;
            background: #EADCCB;
            display: grid;
            place-items: center;
            font-weight: 800;
            color: var(--muted);
        }

        .cat-name {
            font-size: 14px;
            font-weight: 700;
            color: var(--ink);
        }

        .cat-meta {
            font-size: 12px;
            color: var(--muted);
        }

        .steps {
            margin: 0;
            padding-left: 18px;
            color: var(--muted);
            font-size: 13px;
            display: grid;
            gap: 6px;
        }

        .steps strong {
            color: var(--ink);
        }

        .footer {
            margin-top: 18px;
            text-align: center;
            font-size: 12px;
            color: var(--muted);
        }
    </style>
</head>
<body>
    <main class="wrap">
        <header class="topbar">
            <div class="brand">
                <img src="{{ $logoUrl }}" alt="Meowtopia" width="34" height="34">
                <span>Meowtopia</span>
            </div>
            <span class="campus-tag">Telkom University</span>
        </header>

        <article class="card">
            <div class="hero">
                @if (!empty($heroImageUrl))
                    <img src="{{ $heroImageUrl }}" alt="Foto {{ $spot->name }} di {{ $locationName }}">
                @else
                    <div class="hero-fallback">
                        <div class="hero-fallback-icon" aria-hidden="true">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="11" cy="4" r="2"/>
                                <circle cx="18" cy="8" r="2"/>
                                <circle cx="20" cy="16" r="2"/>
                                <path d="M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.045Q6.52 17.48 4.46 16.84A3.5 3.5 0 0 1 5.5 10Z"/>
                            </svg>
                        </div>
                        <span>Titik Pakan Kucing Kampus</span>
                    </div>
                @endif
            </div>

            <div class="body">
                <div class="status-row">
                    <span class="status-pill status-{{ $statusKey }}">
                        <span class="status-dot" aria-hidden="true"></span>
                        {{ $statusLabel }}
                    </span>
                    <span class="last-fed">Terakhir diisi: {{ $lastFedLabel }}</span>
                </div>

                <h1>{{ $spot->name }}</h1>

                <div class="location">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                        <circle cx="12" cy="10" r="3"/>
                    </svg>
                    <span>{{ $locationName }}</span>
                </div>

                @if ($isClosed)
                    <p class="closed-note">
                        {{ $spot->status_reason ?: 'Spot ini sedang dalam perawatan sementara dan belum bisa diisi saat ini.' }}
                    </p>
                @endif

                @if (!empty($spot->description) && trim($spot->description) !== trim($locationName))
                    <p class="desc">{{ $spot->description }}</p>
                @endif

                <div class="actions">
                    <a class="btn btn-primary" href="{{ $mapsUrl }}" target="_blank" rel="noopener noreferrer">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polygon points="3 11 22 2 13 21 11 13 3 11"/>
                        </svg>
                        Buka Lokasi di Google Maps
                    </a>
                    <button
                        type="button"
                        class="btn btn-secondary"
                        id="copy-spot-code"
                        data-code="{{ $spot->code }}"
                        aria-live="polite"
                    >
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="14" height="14" x="8" y="8" rx="2" ry="2"/>
                            <path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>
                        </svg>
                        <span id="copy-spot-label">Salin Kode Spot ({{ $spot->code }})</span>
                    </button>
                </div>
            </div>
        </article>

        @if (!empty($cats))
            <section class="section" aria-label="Kucing di spot ini">
                <div class="section-head">
                    <h2 class="section-title">Kucing yang sering mampir</h2>
                    <span class="section-count">{{ count($cats) }} kucing</span>
                </div>
                <div class="cat-list">
                    @foreach ($cats as $cat)
                        <div class="cat-item">
                            @if (!empty($cat['photo_url']))
                                <img class="cat-avatar" src="{{ $cat['photo_url'] }}" alt="{{ $cat['name'] }}" width="46" height="46">
                            @else
                                <div class="cat-avatar" aria-hidden="true">{{ strtoupper(substr($cat['name'], 0, 1)) }}</div>
                            @endif
                            <div>
                                <div class="cat-name">{{ $cat['name'] }}</div>
                                @if (!empty($cat['meta']))
                                    <div class="cat-meta">{{ $cat['meta'] }}</div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="section" aria-label="Cara ikut bantu">
            <div class="section-head">
                <h2 class="section-title">Cara ikut bantu di Meowtopia</h2>
            </div>
            <ol class="steps">
                <li>Datangi titik <strong>{{ $spot->name }}</strong> memakai petunjuk Google Maps di atas.</li>
                <li>Buka aplikasi <strong>Meowtopia</strong>, pindai QR di lokasi atau masukkan kode <strong>{{ $spot->code }}</strong>.</li>
                <li>Isi mangkuk secukupnya lalu ambil foto langsung lewat kamera sebagai bukti.</li>
            </ol>
        </section>

        <footer class="footer">
            Meowtopia · Peduli Kucing Kampus Telkom University
        </footer>
    </main>

    <script>
        (function () {
            var btn = document.getElementById('copy-spot-code');
            var label = document.getElementById('copy-spot-label');
            if (!btn || !label) return;
            var defaultText = label.textContent;
            var timer = null;

            btn.addEventListener('click', function () {
                var code = btn.getAttribute('data-code') || '';
                if (!code) return;

                var showDone = function () {
                    label.textContent = 'Kode ' + code + ' disalin';
                    if (timer) clearTimeout(timer);
                    timer = setTimeout(function () {
                        label.textContent = defaultText;
                    }, 2200);
                };

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(code).then(showDone).catch(function () {
                        window.prompt('Salin kode spot:', code);
                    });
                } else {
                    window.prompt('Salin kode spot:', code);
                }
            });
        })();
    </script>
</body>
</html>
