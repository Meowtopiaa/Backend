<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk Admin — Meowtopia</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-page: #F6F2EC;
            --surface: #FFFFFF;
            --surface-subtle: #FAF7F2;
            --border: #EAE2D7;
            --border-strong: #D8CCB9;
            --text-primary: #1C1917;
            --text-secondary: #57534E;
            --text-muted: #78716C;
            --primary: #EA580C;
            --primary-hover: #C2410C;
            --primary-soft: #FFF3E6;
            --primary-border: #FED7AA;
            --danger: #DC2626;
            --danger-bg: #FEF2F2;
            --danger-border: #FECACA;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            color: var(--text-primary);
            background-color: var(--bg-page);
            background-image:
                radial-gradient(circle at 18% 18%, rgba(249, 115, 22, 0.10) 0%, transparent 46%),
                radial-gradient(circle at 84% 82%, rgba(234, 88, 12, 0.08) 0%, transparent 48%),
                radial-gradient(#DDD2C3 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 24px 24px;
            -webkit-font-smoothing: antialiased;
        }

        .login-shell {
            position: relative;
            width: min(100%, 860px);
            display: grid;
            grid-template-columns: 0.92fr 1.08fr;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 26px;
            overflow: hidden;
            box-shadow: 0 24px 56px rgba(28, 25, 23, 0.09);
        }

        /* ================= LEFT BRAND PANEL ================= */
        .brand-panel {
            position: relative;
            overflow: hidden;
            padding: 40px 34px;
            background: linear-gradient(155deg, #F97316 0%, #EA580C 52%, #C2410C 100%);
            color: #FFFFFF;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 28px;
        }

        .brand-watermark {
            position: absolute;
            right: -34px;
            bottom: -36px;
            width: 210px;
            height: 210px;
            color: #FFFFFF;
            opacity: 0.11;
            transform: rotate(-16deg);
            pointer-events: none;
        }

        .brand-top {
            position: relative;
            z-index: 2;
        }

        .brand-mark {
            display: inline-flex;
            align-items: center;
            gap: 13px;
            margin-bottom: 28px;
        }

        .brand-logo-frame {
            width: 52px;
            height: 52px;
            border-radius: 15px;
            padding: 3px;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: 0 10px 24px rgba(124, 45, 18, 0.24);
            flex-shrink: 0;
        }

        .brand-logo-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 12px;
            display: block;
        }

        .brand-name {
            font-size: 18px;
            font-weight: 800;
            letter-spacing: 0.04em;
            line-height: 1.15;
        }

        .brand-sub {
            font-size: 12.5px;
            color: rgba(255, 247, 237, 0.86);
            font-weight: 500;
            margin-top: 2px;
        }

        .brand-headline {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.25;
            margin-bottom: 12px;
        }

        .brand-desc {
            font-size: 13.5px;
            line-height: 1.65;
            color: rgba(255, 247, 237, 0.90);
            max-width: 300px;
        }

        .brand-footer {
            position: relative;
            z-index: 2;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            width: fit-content;
            padding: 7px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.22);
            font-size: 12px;
            font-weight: 600;
            color: #FFF7ED;
        }

        /* ================= RIGHT FORM PANEL ================= */
        .form-panel {
            padding: 42px 38px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            background: var(--surface);
        }

        .form-heading {
            font-size: 23px;
            font-weight: 800;
            letter-spacing: -0.025em;
            color: var(--text-primary);
            margin-bottom: 6px;
        }

        .form-intro {
            font-size: 13.5px;
            color: var(--text-secondary);
            line-height: 1.55;
            margin-bottom: 24px;
        }

        .error-banner {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger);
            font-size: 13px;
            font-weight: 500;
            line-height: 1.45;
            margin-bottom: 18px;
            animation: subtleShake 0.34s ease;
        }

        .error-banner svg {
            width: 17px;
            height: 17px;
            flex-shrink: 0;
            margin-top: 1px;
        }

        @keyframes subtleShake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-4px); }
            75% { transform: translateX(4px); }
        }

        .field {
            margin-bottom: 16px;
        }

        .field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 7px;
        }

        .input-wrap {
            position: relative;
        }

        .input-icon {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            width: 17px;
            height: 17px;
            color: var(--text-muted);
            pointer-events: none;
            transition: color 0.15s ease;
        }

        .input-control {
            width: 100%;
            height: 46px;
            padding: 0 14px 0 40px;
            border: 1px solid var(--border-strong);
            border-radius: 12px;
            background: var(--surface-subtle);
            color: var(--text-primary);
            font: inherit;
            font-size: 14px;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
        }

        .input-control.has-trailing {
            padding-right: 44px;
        }

        .input-control:focus {
            background: var(--surface);
            border-color: var(--primary);
            box-shadow: 0 0 0 3.5px rgba(234, 88, 12, 0.13);
        }

        .input-wrap:focus-within .input-icon {
            color: var(--primary);
        }

        .toggle-pw-btn {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            width: 32px;
            height: 32px;
            border: none;
            border-radius: 8px;
            background: transparent;
            color: var(--text-muted);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease;
        }

        .toggle-pw-btn:hover {
            background: var(--primary-soft);
            color: var(--primary);
        }

        .toggle-pw-btn svg {
            width: 17px;
            height: 17px;
        }

        .field-error {
            margin-top: 6px;
            font-size: 12px;
            font-weight: 500;
            color: var(--danger);
        }

        .submit-btn {
            width: 100%;
            height: 46px;
            margin-top: 8px;
            border: none;
            border-radius: 12px;
            background: var(--primary);
            color: #FFFFFF;
            font: inherit;
            font-size: 14px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            cursor: pointer;
            box-shadow: 0 8px 20px rgba(234, 88, 12, 0.24);
            transition: background 0.16s ease, transform 0.14s ease, box-shadow 0.16s ease;
        }

        .submit-btn:hover:not(:disabled) {
            background: var(--primary-hover);
            transform: translateY(-1px);
            box-shadow: 0 10px 24px rgba(194, 65, 12, 0.28);
        }

        .submit-btn:active:not(:disabled) {
            transform: translateY(0);
        }

        .submit-btn:disabled {
            opacity: 0.78;
            cursor: wait;
        }

        .btn-spinner {
            width: 16px;
            height: 16px;
            border: 2.2px solid rgba(255, 255, 255, 0.35);
            border-top-color: #FFFFFF;
            border-radius: 50%;
            animation: spin 0.75s linear infinite;
            display: none;
        }

        .submit-btn.is-loading .btn-spinner {
            display: inline-block;
        }

        .submit-btn.is-loading .btn-arrow {
            display: none;
        }

        /* ================= LOGIN LOADING OVERLAY ANIMATION ================= */
        .login-loading-overlay {
            position: absolute;
            inset: 0;
            z-index: 30;
            background: rgba(255, 253, 250, 0.92);
            backdrop-filter: blur(6px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 18px;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.22s ease, visibility 0.22s ease;
        }

        .login-loading-overlay.active {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }

        .loader-orbit {
            position: relative;
            width: 82px;
            height: 82px;
            display: grid;
            place-items: center;
        }

        .loader-ring {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 3px solid var(--primary-border);
            border-top-color: var(--primary);
            border-right-color: #F97316;
            animation: spin 0.95s cubic-bezier(0.55, 0.15, 0.45, 0.85) infinite;
        }

        .loader-ring-inner {
            position: absolute;
            inset: 8px;
            border-radius: 50%;
            border: 2px solid transparent;
            border-bottom-color: #FDBA74;
            animation: spinReverse 1.35s linear infinite;
        }

        .loader-mascot {
            width: 50px;
            height: 50px;
            border-radius: 14px;
            object-fit: cover;
            box-shadow: 0 6px 16px rgba(234, 88, 12, 0.18);
            animation: gentlePulse 1.5s ease-in-out infinite;
        }

        .loader-text {
            text-align: center;
        }

        .loader-title {
            font-size: 15px;
            font-weight: 700;
            color: var(--text-primary);
        }

        .loader-sub {
            font-size: 12.5px;
            color: var(--text-muted);
            margin-top: 3px;
        }

        .loader-dots {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .loader-dots span {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--primary);
            animation: dotWave 1.15s ease-in-out infinite;
        }

        .loader-dots span:nth-child(2) { animation-delay: 0.16s; }
        .loader-dots span:nth-child(3) { animation-delay: 0.32s; }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @keyframes spinReverse {
            to { transform: rotate(-360deg); }
        }

        @keyframes gentlePulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        @keyframes dotWave {
            0%, 80%, 100% { transform: translateY(0); opacity: 0.35; }
            40% { transform: translateY(-5px); opacity: 1; }
        }

        @media (max-width: 760px) {
            body {
                padding: 16px;
            }
            .login-shell {
                grid-template-columns: 1fr;
                max-width: 440px;
                border-radius: 22px;
            }
            .brand-panel {
                padding: 26px 26px 24px;
                gap: 16px;
            }
            .brand-mark {
                margin-bottom: 12px;
            }
            .brand-headline {
                font-size: 20px;
                margin-bottom: 6px;
            }
            .brand-footer {
                display: none;
            }
            .form-panel {
                padding: 28px 26px 32px;
            }
        }
    </style>
</head>
<body>
    <main class="login-shell">
        <!-- LEFT WARM BRAND PANEL -->
        <section class="brand-panel" aria-label="Identitas Meowtopia Admin">
            <svg class="brand-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <circle cx="7" cy="9" r="2.2"/>
                <circle cx="11.5" cy="6" r="2.2"/>
                <circle cx="16.5" cy="8" r="2.2"/>
                <circle cx="19" cy="12.5" r="2"/>
                <path d="M12.2 11c-3.2 0-5.9 2.7-5.9 5.4 0 2 1.5 3.4 3.4 3.4 1 0 1.8-.3 2.5-.3s1.5.3 2.6.3c1.9 0 3.3-1.4 3.3-3.4 0-2.7-2.7-5.4-5.9-5.4Z"/>
            </svg>

            <div class="brand-top">
                <div class="brand-mark">
                    <div class="brand-logo-frame">
                        <img src="/api/v1/feeding/assets/logo.jpg" alt="Logo Meowtopia">
                    </div>
                    <div>
                        <div class="brand-name">MEOWTOPIA</div>
                        <div class="brand-sub">Admin Portal</div>
                    </div>
                </div>

                <h2 class="brand-headline">Ruang kerja terpadu ekosistem kucing kampus.</h2>
                <p class="brand-desc">Kelola katalog kucing, lokasi feeding spot, dan verifikasi laporan relawan dalam satu panel.</p>
            </div>

            <div class="brand-footer">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/>
                </svg>
                <span>Telkom University Campus</span>
            </div>
        </section>

        <!-- RIGHT LOGIN FORM PANEL -->
        <section class="form-panel">
            <h1 class="form-heading">Masuk sebagai admin</h1>
            <p class="form-intro">Gunakan akun aktif yang memiliki akses ke panel admin Meowtopia.</p>

            @if($errors->any())
                <div class="error-banner" role="alert">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.login.submit') }}" id="adminLoginForm">
                @csrf
                <div class="field">
                    <label for="email">Email</label>
                    <div class="input-wrap">
                        <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="20" height="16" x="2" y="4" rx="2"/>
                            <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
                        </svg>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            class="input-control"
                            value="{{ old('email') }}"
                            placeholder="nama@telkomuniversity.ac.id"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>
                </div>

                <div class="field">
                    <label for="password">Kata sandi</label>
                    <div class="input-wrap">
                        <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                        </svg>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            class="input-control has-trailing"
                            placeholder="Masukkan kata sandi"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="toggle-pw-btn"
                            id="togglePasswordBtn"
                            onclick="togglePasswordVisibility()"
                            title="Tampilkan kata sandi"
                            aria-label="Tampilkan kata sandi"
                        >
                            <svg id="eyeOpenIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg id="eyeOffIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none;">
                                <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                <line x1="2" y1="2" x2="22" y2="22"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="submit-btn" id="loginSubmitBtn">
                    <span class="btn-spinner" aria-hidden="true"></span>
                    <span id="loginBtnLabel">Masuk ke Panel Admin</span>
                    <svg class="btn-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14"/>
                        <path d="m12 5 7 7-7 7"/>
                    </svg>
                </button>
            </form>
        </section>

        <!-- LOGIN LOADING ANIMATION OVERLAY -->
        <div class="login-loading-overlay" id="loginLoadingOverlay" role="status" aria-live="polite" aria-hidden="true">
            <div class="loader-orbit">
                <div class="loader-ring"></div>
                <div class="loader-ring-inner"></div>
                <img src="/api/v1/feeding/assets/logo.jpg" alt="" class="loader-mascot">
            </div>
            <div class="loader-text">
                <div class="loader-title">Memverifikasi sesi admin</div>
                <div class="loader-sub">Menyiapkan ruang kerja Meowtopia...</div>
            </div>
            <div class="loader-dots" aria-hidden="true">
                <span></span><span></span><span></span>
            </div>
        </div>
    </main>

    <script>
        const loginForm = document.getElementById('adminLoginForm');
        const loginBtn = document.getElementById('loginSubmitBtn');
        const loginBtnLabel = document.getElementById('loginBtnLabel');
        const loginOverlay = document.getElementById('loginLoadingOverlay');

        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            const eyeOpen = document.getElementById('eyeOpenIcon');
            const eyeOff = document.getElementById('eyeOffIcon');
            const btn = document.getElementById('togglePasswordBtn');
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            eyeOpen.style.display = isHidden ? 'none' : 'block';
            eyeOff.style.display = isHidden ? 'block' : 'none';
            btn.title = isHidden ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
            btn.setAttribute('aria-label', btn.title);
        }

        function setLoginLoading(isLoading) {
            if (!loginBtn || !loginOverlay) return;
            loginBtn.disabled = isLoading;
            loginBtn.classList.toggle('is-loading', isLoading);
            if (loginBtnLabel) {
                loginBtnLabel.textContent = isLoading ? 'Memverifikasi...' : 'Masuk ke Panel Admin';
            }
            loginOverlay.classList.toggle('active', isLoading);
            loginOverlay.setAttribute('aria-hidden', isLoading ? 'false' : 'true');
        }

        if (loginForm) {
            loginForm.addEventListener('submit', function (e) {
                if (!loginForm.checkValidity()) {
                    return;
                }
                setLoginLoading(true);
            });
        }

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                setLoginLoading(false);
            }
        });
    </script>
</body>
</html>
