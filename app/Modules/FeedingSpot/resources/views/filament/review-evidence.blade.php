<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Review {{ $activity->feeding_record_ref }} — Meowtopia Admin</title>
    @include('admin.partials.theme')
    <style>
        .review-topbar {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 16px 22px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            box-shadow: var(--shadow-bento);
        }
        .review-topbar-left {
            display: flex;
            flex-direction: column;
            gap: 4px;
            min-width: 0;
        }
        .review-breadcrumb {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
        }
        .review-breadcrumb a {
            color: var(--primary);
            text-decoration: none;
        }
        .review-breadcrumb a:hover { text-decoration: underline; }
        .review-title-row {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .review-page-title {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--text-primary);
            line-height: 1.2;
        }

        /* RISK & APPEAL BANNERS */
        .risk-alert-card {
            background: linear-gradient(135deg, #FEF2F2 0%, #FFF5F5 100%);
            border: 1px solid #FCA5A5;
            border-left: 5px solid #DC2626;
            border-radius: 16px;
            padding: 16px 20px;
            margin-bottom: 16px;
            box-shadow: 0 4px 16px rgba(220, 38, 38, 0.08);
        }
        .risk-alert-head {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #991B1B;
            font-weight: 800;
            font-size: 14px;
            margin-bottom: 10px;
        }
        .risk-alert-icon {
            width: 30px;
            height: 30px;
            border-radius: 9px;
            background: #FEE2E2;
            color: #DC2626;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .risk-alert-items {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .risk-alert-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid #FECACA;
            border-radius: 11px;
            padding: 10px 13px;
            font-size: 13px;
            color: #7F1D1D;
            line-height: 1.5;
        }
        .risk-code-pill {
            font-size: 11.5px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 7px;
            background: #DC2626;
            color: #FFFFFF;
            flex-shrink: 0;
            margin-top: 1px;
        }

        .appeal-callout-card {
            background: #FFFBEB;
            border: 1px solid #FDE68A;
            border-left: 5px solid #D97706;
            border-radius: 16px;
            padding: 14px 18px;
            margin-bottom: 16px;
            font-size: 13px;
            color: #92400E;
            line-height: 1.55;
        }

        /* 2-COLUMN WORKSPACE */
        .review-workspace {
            display: grid;
            grid-template-columns: 1.52fr 1fr;
            gap: 18px;
            align-items: start;
        }
        .review-main {
            display: flex;
            flex-direction: column;
            gap: 16px;
            min-width: 0;
        }
        .review-side {
            position: sticky;
            top: 20px;
            min-width: 0;
        }

        /* EVIDENCE GALLERY (PRIORITY #1) */
        .evidence-gallery {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 14px;
        }
        .evidence-gallery--single {
            grid-template-columns: 1fr;
        }
        .evidence-stage {
            position: relative;
            border-radius: 14px;
            overflow: hidden;
            border: 1px solid var(--border);
            background: #181615;
            cursor: pointer;
        }
        .evidence-stage img {
            width: 100%;
            height: 280px;
            object-fit: contain;
            display: block;
            transition: transform 0.22s ease;
        }
        .evidence-gallery--single .evidence-stage img {
            height: 360px;
        }
        .evidence-stage:hover img {
            transform: scale(1.015);
        }
        .evidence-overlay {
            position: absolute;
            left: 0;
            right: 0;
            bottom: 0;
            padding: 26px 14px 12px;
            background: linear-gradient(180deg, transparent 0%, rgba(28, 25, 23, 0.82) 100%);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            color: #FFFFFF;
            font-size: 12px;
        }
        .evidence-zoom-btn {
            padding: 5px 11px;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.35);
            background: rgba(255, 255, 255, 0.16);
            backdrop-filter: blur(4px);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 11.5px;
            font-weight: 600;
            cursor: pointer;
        }
        .evidence-zoom-btn:hover { background: rgba(255, 255, 255, 0.28); }

        /* CLEAN SUMMARY CARD (FLAT, NO NESTED BOXES) */
        .volunteer-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding-bottom: 16px;
            margin-bottom: 16px;
            border-bottom: 1px solid var(--border);
        }
        .volunteer-ident {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .volunteer-avatar {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--primary-soft);
            border: 1px solid var(--primary-border);
            color: var(--primary-hover);
            font-weight: 800;
            font-size: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .meta-clean-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px 18px;
        }
        .meta-clean-item {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }
        .meta-clean-label {
            font-size: 11.5px;
            font-weight: 500;
            color: var(--text-muted);
        }
        .meta-clean-val {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--text-primary);
            word-break: break-word;
        }

        /* UNIFIED FORENSICS CHECKLIST */
        .flag-chips-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 14px;
        }
        .flag-tag {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            background: var(--warning-bg);
            color: var(--warning);
            border: 1px solid var(--warning-border);
        }
        .flag-tag--danger {
            background: #FEE2E2;
            color: #B91C1C;
            border-color: #FECACA;
        }
        .check-list {
            display: flex;
            flex-direction: column;
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
        }
        .check-row {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 12px 15px;
            background: var(--surface);
            border-bottom: 1px solid var(--border);
        }
        .check-row:last-child { border-bottom: none; }
        .check-row--warn { background: #FFFBF5; }
        .check-row--danger { background: #FEF2F2; }
        .check-icon {
            width: 24px;
            height: 24px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 800;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .check-icon--pass { background: var(--success-bg); color: var(--success); border: 1px solid var(--success-border); }
        .check-icon--review { background: #FEE2E2; color: #DC2626; border: 1px solid #FECACA; }
        .check-icon--fail { background: #DC2626; color: #FFFFFF; }
        .check-content {
            flex: 1;
            min-width: 0;
        }
        .check-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .check-rule-name {
            font-size: 13px;
            font-weight: 700;
            color: var(--text-primary);
        }
        .check-rule-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11px;
            color: var(--text-muted);
        }
        .check-detail {
            font-size: 12.5px;
            color: var(--text-secondary);
            margin-top: 3px;
            line-height: 1.5;
        }

        /* DECISION PANEL */
        .reward-preview-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            margin-bottom: 14px;
        }
        .reward-pts-badge {
            font-size: 15px;
            font-weight: 800;
            color: var(--primary-hover);
            background: var(--primary-soft);
            border: 1px solid var(--primary-border);
            padding: 4px 11px;
            border-radius: 10px;
            white-space: nowrap;
        }
        .points-card {
            padding: 13px 14px;
            border-radius: 12px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            margin-bottom: 14px;
        }
        .points-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .points-card-label {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--text-primary);
            display: block;
        }
        .points-card-hint {
            font-size: 11.5px;
            color: var(--text-muted);
            margin-top: 2px;
            display: block;
            line-height: 1.4;
        }
        .points-card-hint--capped {
            color: var(--warning);
            font-weight: 600;
        }
        .points-input-wrap {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: var(--surface);
            border: 1px solid var(--border-strong);
            border-radius: 10px;
            padding: 4px 10px;
            flex-shrink: 0;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .points-input-wrap:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.12);
        }
        .points-input-wrap--locked {
            background: var(--surface-subtle);
            border-color: var(--border);
            opacity: 0.85;
        }
        .points-number-input {
            width: 46px;
            border: none;
            background: transparent;
            font-family: inherit;
            font-size: 16px;
            font-weight: 800;
            color: var(--primary-hover);
            text-align: right;
            outline: none;
            font-variant-numeric: tabular-nums;
        }
        .points-input-wrap--locked .points-number-input {
            color: var(--text-muted);
        }
        .points-unit {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
        }
        .points-presets {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--border);
        }
        .points-preset-btn {
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text-secondary);
            font-family: inherit;
            font-size: 11.5px;
            font-weight: 600;
            padding: 4px 9px;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.14s ease;
        }
        .points-preset-btn:hover {
            border-color: var(--primary-border);
            color: var(--primary-hover);
        }
        .points-preset-btn.is-active {
            background: var(--primary-soft);
            border-color: var(--primary-border);
            color: var(--primary-hover);
        }
        .quick-reasons {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 10px;
        }
        .quick-chip {
            border: 1px solid var(--border);
            background: var(--surface-subtle);
            color: var(--text-secondary);
            font-family: inherit;
            font-size: 11.5px;
            font-weight: 500;
            padding: 5px 10px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.14s ease;
        }
        .quick-chip:hover {
            border-color: var(--primary-border);
            background: var(--primary-soft);
            color: var(--primary-hover);
        }
        .quick-chip--reject:hover {
            border-color: var(--danger-border);
            background: var(--danger-bg);
            color: var(--danger);
        }
        .decision-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 14px;
        }
        .decision-actions .btn { height: 42px; font-size: 13.5px; }

        .divider {
            height: 1px;
            background: var(--border);
            margin: 18px 0;
        }
        .history-entry {
            font-size: 13px;
            padding: 10px 12px;
            border-radius: 11px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            margin-bottom: 8px;
        }
        .history-entry:last-child { margin-bottom: 0; }

        /* LIGHTBOX */
        .lightbox-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(28, 25, 23, 0.86);
            backdrop-filter: blur(4px);
            z-index: 140;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .lightbox-backdrop.open { display: flex; }
        .lightbox-box {
            position: relative;
            max-width: 920px;
            width: 100%;
            background: #1C1917;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }
        .lightbox-box img {
            width: 100%;
            max-height: 84vh;
            object-fit: contain;
            display: block;
        }

        @media (max-width: 1024px) {
            .review-workspace { grid-template-columns: 1fr; }
            .review-side { position: static; }
            .meta-clean-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .meta-clean-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
@php
    $flagTitles = [
        'PHOTO_REUSED' => 'Foto Duplikat',
        'PHOTO_SIMILAR' => 'Foto Mirip',
        'TIME_MISMATCH' => 'Waktu Foto Tidak Cocok',
        'HIGH_DAILY_FREQUENCY' => 'Pengajuan Terlalu Sering',
        'USER_APPEAL' => 'Banding Relawan',
        'FIRST_TWO_SUBMISSIONS' => 'Pengajuan Awal Relawan',
        'NEW_USER_SAMPLE' => 'Akun Relawan Baru',
        'RANDOM_SAMPLE' => 'Pemeriksaan Berkala',
        'NIGHT_FEEDING' => 'Pemberian Malam Hari',
        'RAPID_RESUBMISSION' => 'Jeda Pengajuan Terlalu Dekat',
        'SPOT_INACTIVE_OR_MISSING' => 'Spot Tidak Aktif',
        'SESSION_EXPIRED' => 'Waktu Pengajuan Habis',
        'INVALID_PHOTO_COUNT' => 'Jumlah Foto Tidak Sesuai',
    ];
    $flagLabels = [
        'PHOTO_REUSED' => 'Foto yang diunggah sama persis dengan foto pada pengajuan sebelumnya.',
        'PHOTO_SIMILAR' => 'Foto terlihat sangat mirip dengan foto pengajuan lain dalam 90 hari terakhir.',
        'TIME_MISMATCH' => 'Waktu pengambilan foto berbeda lebih dari 15 menit dari waktu pemberian makan.',
        'HIGH_DAILY_FREQUENCY' => 'Relawan mengirim terlalu banyak pengajuan dalam satu hari.',
        'USER_APPEAL' => 'Relawan mengajukan banding atas penolakan sebelumnya.',
        'FIRST_TWO_SUBMISSIONS' => 'Pengajuan awal dari relawan ini.',
        'NEW_USER_SAMPLE' => 'Akun relawan baru.',
        'RANDOM_SAMPLE' => 'Masuk pemeriksaan berkala.',
        'NIGHT_FEEDING' => 'Pemberian makan dilakukan pada malam hari.',
        'RAPID_RESUBMISSION' => 'Jeda waktu sangat dekat dengan pengajuan sebelumnya.',
    ];
    $ruleHumanNames = [
        'R1_QR_VALID' => 'Keaslian QR Spot',
        'R2_SESSION_TIMELY' => 'Ketepatan Waktu Pengajuan',
        'R2_NEW_USER' => 'Pemeriksaan Relawan Baru',
        'R4_PHOTO_UNIQUE' => 'Keaslian Foto',
        'R7_PHOTO_SIMILAR' => 'Kemiripan dengan Foto Lain',
        'R8_EXIF_TIME_MATCH' => 'Kesesuaian Waktu Foto',
        'R8_RATE_LIMIT_OK' => 'Kewajaran Pengajuan Harian',
    ];
    $resultHumanLabels = [
        'PASS' => 'Sesuai',
        'REVIEW' => 'Perlu Dicek',
        'FAIL' => 'Tidak Sesuai',
    ];
    $rewardStatusLabels = [
        'PENDING' => 'Menunggu Keputusan',
        'GRANTED' => 'Poin Diberikan',
        'CREDITED' => 'Poin Diberikan',
        'NOT_ELIGIBLE' => 'Tidak Dapat Poin',
        'REVERSED' => 'Poin Dibatalkan',
    ];
    $appealStatusLabels = [
        'PENDING' => 'Menunggu Ditinjau',
        'APPROVED' => 'Disetujui',
        'REJECTED' => 'Ditolak',
    ];
    $humanizeDetail = static function (?string $raw): string {
        $text = trim((string) $raw);
        if ($text === '') {
            return '-';
        }
        $replacements = [
            '/\s*\(SHA-256[^)]*\)/i' => '',
            '/\s*melalui SHA-256/i' => ' dan belum pernah dipakai sebelumnya',
            '/\bSHA-256\b/i' => 'sistem',
            '/\s*\(jarak pHash[^)]*\)/i' => '',
            '/\s*\(pHash[^)]*\)/i' => '',
            '/Sidik visual pHash\s*\(([^)]+)\)\s*tidak memiliki kemiripan mencurigakan/i' => 'Tidak ditemukan kemiripan mencurigakan pada $1',
            '/Sidik visual pHash\s*tidak menemukan duplikasi foto serupa\.?/i' => 'Foto tidak terdeteksi mirip dengan pengajuan lainnya.',
            '/\bpHash\b/i' => 'kemiripan gambar',
            '/Metadata waktu EXIF tidak tersedia pada berkas foto/i' => 'Waktu pengambilan tidak tercatat di foto',
            '/Metadata jam EXIF pada/i' => 'Waktu pengambilan pada',
            '/Jam pengambilan foto EXIF/i' => 'Waktu pengambilan foto',
            '/\bEXIF\b/i' => 'waktu foto',
            '/Hash foto identik dengan sesi sebelumnya\.?/i' => 'Foto yang diunggah sama persis dengan foto pada pengajuan sebelumnya.',
            '/Berkas foto identik dengan/i' => 'Foto sama persis dengan',
            '/secara visual dengan pengajuan/i' => 'dengan foto pada pengajuan',
        ];
        foreach ($replacements as $pattern => $replace) {
            $text = preg_replace($pattern, $replace, $text) ?? $text;
        }
        return trim(preg_replace('/\s{2,}/', ' ', $text) ?? $text);
    };
    $foodLabelMap = [
        'dry_food' => 'Dry Food (Pakan Kering)',
        'wet_food' => 'Wet Food (Pakan Basah)',
        'water' => 'Air Minum Bersih',
    ];
    $suspiciousKeys = ['PHOTO_REUSED', 'PHOTO_SIMILAR', 'TIME_MISMATCH', 'HIGH_DAILY_FREQUENCY'];
    $ruleByFlag = [
        'PHOTO_REUSED' => 'R4_PHOTO_UNIQUE',
        'PHOTO_SIMILAR' => 'R7_PHOTO_SIMILAR',
        'TIME_MISMATCH' => 'R8_EXIF_TIME_MATCH',
        'HIGH_DAILY_FREQUENCY' => 'R8_RATE_LIMIT_OK',
    ];
    $ruleDetailMap = collect($activity->ruleResults ?? [])->pluck('detail', 'rule')->all();
    $activityFlags = is_array($activity->flags) ? $activity->flags : [];
    $suspiciousFlags = array_values(array_intersect($activityFlags, $suspiciousKeys));
    $isAuditSource = str_contains(($backUrl ?? ''), 'tab=audit');
    $readOnlyMode = ($isReadOnly ?? false) || $activity->status !== 'UNDER_REVIEW';
    $volunteerName = $activity->user?->name ?? 'Relawan Kampus';
    $volunteerInitial = strtoupper(substr($volunteerName, 0, 1));
    $foodNice = $foodLabelMap[strtolower((string) $activity->food_type)] ?? strtoupper((string) ($activity->food_type ?: '-'));
    $maxPts = isset($maxPoints) ? max(0, (int) $maxPoints) : 20;
    $dailyCapCount = isset($dailyCap) ? max(1, (int) $dailyCap) : 3;
    $cappedDaily = (bool) ($isRewardCapped ?? false);
    $suggestedVal = $cappedDaily
        ? 0
        : min($maxPts, max(0, (int) ($suggestedPoints ?? $activity->potential_points ?? 10)));
    $presetValues = collect([0, 5, $suggestedVal, 15, $maxPts])
        ->filter(fn ($v) => $v >= 0 && $v <= $maxPts)
        ->unique()
        ->sort()
        ->values()
        ->all();
    $snapData = is_array($activity->reward_snapshot) ? $activity->reward_snapshot : [];
    $finalAwardedPts = (int) ($snapData['points_awarded'] ?? ($activity->status === 'VERIFIED' ? $activity->potential_points : 0));
    $snapSuggestedPts = isset($snapData['suggested_points']) ? (int) $snapData['suggested_points'] : null;
@endphp

    @include('admin.partials.sidebar', [
        'activeNav' => $isAuditSource ? 'audit' : 'reviews',
    ])

    <div class="main-wrapper">
        <main class="page-content">
            <!-- COMPACT EDITORIAL TOP BAR -->
            <div class="review-topbar">
                <div class="review-topbar-left">
                    <div class="review-breadcrumb">
                        <a href="{{ $backUrl ?? '/admin/feeding?tab=reviews' }}">
                            {{ $isAuditSource ? 'Riwayat Spot & Review' : 'Antrean Review' }}
                        </a>
                        <span>/</span>
                        <span class="mono-code">{{ $activity->feeding_record_ref }}</span>
                    </div>
                    <div class="review-title-row">
                        <h1 class="review-page-title">Pemeriksaan Bukti &mdash; {{ $activity->spot?->name ?? $activity->feeding_record_ref }}</h1>
                        @if($activity->status === 'UNDER_REVIEW')
                            <span class="status-label status-temp">Menunggu Review</span>
                        @elseif($activity->status === 'VERIFIED')
                            <span class="status-label status-active">Disetujui</span>
                        @elseif($activity->status === 'REJECTED')
                            <span class="status-label status-rejected">Ditolak</span>
                        @endif
                    </div>
                </div>
                <div>
                    <a href="{{ $backUrl ?? '/admin/feeding?tab=reviews' }}" class="btn btn-neutral btn-sm">
                        &larr; {{ $isAuditSource ? 'Kembali ke Riwayat' : 'Kembali ke Antrean' }}
                    </a>
                </div>
            </div>

            @if(request()->filled('error'))
                <div class="alert alert-danger">
                    <span>{{ request()->query('error') }}</span>
                    <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
                </div>
            @endif

            @if(!empty($suspiciousFlags))
                <div class="risk-alert-card" id="suspiciousReasonBanner">
                    <div class="risk-alert-head">
                        <span class="risk-alert-icon" aria-hidden="true">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
                                <path d="M12 9v4"/>
                                <path d="M12 17h.01"/>
                            </svg>
                        </span>
                        <span>Perhatian: Ada Hal Mencurigakan pada Pengajuan Ini</span>
                    </div>
                    <div class="risk-alert-items">
                        @foreach($suspiciousFlags as $sf)
                            @php
                                $mappedRule = $ruleByFlag[$sf] ?? null;
                                $specificReason = ($mappedRule && !empty($ruleDetailMap[$mappedRule]))
                                    ? $humanizeDetail($ruleDetailMap[$mappedRule])
                                    : ($flagLabels[$sf] ?? 'Perlu pengecekan lebih teliti pada bukti foto ini.');
                                $flagTitle = $flagTitles[$sf] ?? ucwords(strtolower(str_replace('_', ' ', $sf)));
                            @endphp
                            <div class="risk-alert-item">
                                <span class="risk-code-pill">{{ $flagTitle }}</span>
                                <span>{{ $specificReason }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(!empty($activity->appeal_reason))
                <div class="appeal-callout-card">
                    <div style="font-weight: 700; margin-bottom: 4px;">
                        Pengajuan Banding Relawan ({{ $appealStatusLabels[$activity->appeal_status ?? 'PENDING'] ?? ($activity->appeal_status ?? 'Menunggu') }})
                        @if($activity->appealed_at)
                            &middot; {{ $activity->appealed_at->format('d M Y, H:i') }}
                        @endif
                    </div>
                    <div>{{ $activity->appeal_reason }}</div>
                </div>
            @endif

            <div class="review-workspace">
                <!-- LEFT COLUMN: VISUAL PROOF FIRST, THEN CLEAN SUMMARY & UNIFIED FORENSICS -->
                <div class="review-main">
                    <!-- 1. FOTO BUKTI PEMBERIAN MAKAN (PRIORITAS VISUAL UTAMA) -->
                    <div class="panel">
                        <div class="panel-header">
                            <h2 class="panel-title">Foto Bukti Pemberian Makan</h2>
                            <span class="badge badge-neutral">{{ $activity->evidence?->count() ?? 0 }} foto &middot; Klik untuk perbesar</span>
                        </div>
                        <div class="panel-body">
                            @php $evCount = $activity->evidence?->count() ?? 0; @endphp
                            <div class="evidence-gallery {{ $evCount === 1 ? 'evidence-gallery--single' : '' }}">
                                @forelse($activity->evidence as $ev)
                                    <div class="evidence-stage" onclick="openLightbox('{{ $ev->signed_url }}')">
                                        <img src="{{ $ev->signed_url }}" alt="Foto Bukti {{ $activity->feeding_record_ref }}">
                                        <div class="evidence-overlay">
                                            <span>Diambil: {{ $ev->captured_at?->format('d M Y, H:i:s') ?? '-' }}</span>
                                            <button type="button" class="evidence-zoom-btn" onclick="event.stopPropagation(); openLightbox('{{ $ev->signed_url }}');">Perbesar</button>
                                        </div>
                                    </div>
                                @empty
                                    <div class="empty-state" style="padding: 32px 16px;">
                                        <div class="empty-state-title">Tidak ada foto bukti terlampir</div>
                                        <p class="empty-state-desc">Pengajuan ini tidak memiliki lampiran foto yang tersimpan.</p>
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <!-- 2. RINGKASAN PENGAJUAN (BERSIH, TANPA KOTAK-DALAM-KOTAK) -->
                    <div class="panel">
                        <div class="panel-header">
                            <h2 class="panel-title">Rincian Pengajuan</h2>
                            <span class="mono-code" style="color: var(--text-muted);">{{ $activity->feeding_record_ref }}</span>
                        </div>
                        <div class="panel-body">
                            <div class="volunteer-strip">
                                <div class="volunteer-ident">
                                    <span class="volunteer-avatar">{{ $volunteerInitial }}</span>
                                    <div>
                                        <div style="font-weight: 700; font-size: 14.5px; color: var(--text-primary);">{{ $volunteerName }}</div>
                                        <div style="font-size: 12px; color: var(--text-muted);">{{ $activity->user?->user_type ?? 'MAHASISWA' }} &middot; Relawan Kampus</div>
                                    </div>
                                </div>
                                <span class="badge badge-neutral">{{ $activity->spot?->code ?? '-' }}</span>
                            </div>

                            <div class="meta-clean-grid">
                                <div class="meta-clean-item">
                                    <span class="meta-clean-label">Lokasi Spot</span>
                                    <span class="meta-clean-val">{{ $activity->spot?->name ?? '-' }}</span>
                                </div>
                                <div class="meta-clean-item">
                                    <span class="meta-clean-label">Jenis &amp; Takaran Pakan</span>
                                    <span class="meta-clean-val">{{ $foodNice }}@if($activity->food_amount) &mdash; {{ $activity->food_amount }}@endif</span>
                                </div>
                                @if($activity->cat)
                                    <div class="meta-clean-item">
                                        <span class="meta-clean-label">Kucing Dilaporkan</span>
                                        <span class="meta-clean-val">{{ $activity->cat->name }} ({{ $activity->cat->unique_code }})</span>
                                    </div>
                                @endif
                                <div class="meta-clean-item">
                                    <span class="meta-clean-label">Waktu Scan QR</span>
                                    <span class="meta-clean-val">{{ $activity->scanned_at?->format('d M Y, H:i:s') ?? '-' }}</span>
                                </div>
                                <div class="meta-clean-item">
                                    <span class="meta-clean-label">Waktu Unggah Bukti</span>
                                    <span class="meta-clean-val">{{ $activity->finalized_at?->format('d M Y, H:i:s') ?? '-' }}</span>
                                </div>
                                <div class="meta-clean-item">
                                    <span class="meta-clean-label">Status Poin</span>
                                    <span class="meta-clean-val">{{ $rewardStatusLabels[$activity->reward_status ?? 'PENDING'] ?? ($activity->reward_status ?? 'Menunggu') }}</span>
                                </div>
                            </div>

                            @if(!empty($activity->notes))
                                <div style="margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--border);">
                                    <div class="meta-clean-label" style="margin-bottom: 6px;">Catatan Lapangan Relawan</div>
                                    <div class="note-callout">{{ $activity->notes }}</div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- 3. HASIL PEMERIKSAAN OTOMATIS (UNIFIED CHECKLIST, TANPA DUPLIKASI BERLEBIH) -->
                    <div class="panel">
                        <div class="panel-header">
                            <h2 class="panel-title">Hasil Pemeriksaan Otomatis</h2>
                            @if(!empty($suspiciousFlags))
                                <span class="badge badge-danger">{{ count($suspiciousFlags) }} peringatan dini</span>
                            @else
                                <span class="badge badge-success">Tidak ada anomali otomatis</span>
                            @endif
                        </div>
                        <div class="panel-body">
                            @if(!empty($activityFlags))
                                <div class="flag-chips-bar">
                                    @foreach($activityFlags as $flag)
                                        @php
                                            $isDangerFlag = in_array($flag, $suspiciousKeys, true);
                                            $flagNice = $flagTitles[$flag] ?? ucwords(strtolower(str_replace('_', ' ', $flag)));
                                        @endphp
                                        <span class="flag-tag {{ $isDangerFlag ? 'flag-tag--danger' : '' }}">{{ $flagNice }}</span>
                                    @endforeach
                                </div>
                            @endif

                            @if($activity->ruleResults && $activity->ruleResults->count() > 0)
                                <div class="check-list">
                                    @foreach($activity->ruleResults as $r)
                                        @php
                                            $resUpper = strtoupper((string) $r->result);
                                            $rowClass = $resUpper === 'PASS' ? '' : ($resUpper === 'FAIL' ? 'check-row--danger' : 'check-row--warn');
                                            $iconClass = $resUpper === 'PASS' ? 'check-icon--pass' : ($resUpper === 'FAIL' ? 'check-icon--fail' : 'check-icon--review');
                                            $iconChar = $resUpper === 'PASS' ? '✓' : ($resUpper === 'FAIL' ? '✕' : '!');
                                            $badgeClass = $resUpper === 'PASS' ? 'badge-success' : ($resUpper === 'FAIL' ? 'badge-danger' : 'badge-warning');
                                            $humanRule = $ruleHumanNames[$r->rule] ?? ucwords(strtolower(str_replace('_', ' ', (string) $r->rule)));
                                            $humanResult = $resultHumanLabels[$resUpper] ?? $resUpper;
                                        @endphp
                                        <div class="check-row {{ $rowClass }}">
                                            <span class="check-icon {{ $iconClass }}">{{ $iconChar }}</span>
                                            <div class="check-content">
                                                <div class="check-head">
                                                    <div>
                                                        <span class="check-rule-name">{{ $humanRule }}</span>
                                                    </div>
                                                    <span class="badge {{ $badgeClass }}">{{ $humanResult }}</span>
                                                </div>
                                                <div class="check-detail">{{ $humanizeDetail($r->detail) }}</div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div style="color: var(--text-muted); font-size: 13px;">Tidak ada hal mencurigakan yang ditemukan sistem; silakan cek foto secara langsung.</div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- RIGHT COLUMN (STICKY): PANEL KEPUTUSAN REVIEWER -->
                <div class="review-side">
                    <div class="panel">
                        <div class="panel-header">
                            <h2 class="panel-title">{{ $readOnlyMode ? 'Ringkasan Keputusan (Read-only)' : 'Panel Keputusan Reviewer' }}</h2>
                        </div>
                        <div class="panel-body">
                            @if($readOnlyMode)
                                <div class="reward-preview-box">
                                    <div>
                                        <div class="meta-clean-label">Status Akhir</div>
                                        <div style="font-weight: 700; font-size: 15px; margin-top: 2px;">{{ $activity->status === 'VERIFIED' ? 'Disetujui' : ($activity->status === 'REJECTED' ? 'Ditolak' : $activity->status) }}</div>
                                        <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                                            Poin: {{ $rewardStatusLabels[$activity->reward_status ?? ''] ?? ($activity->reward_status ?? '-') }}
                                            @if($activity->status === 'VERIFIED')
                                                &middot; +{{ $finalAwardedPts }} poin
                                            @endif
                                        </div>
                                        @if($activity->status === 'VERIFIED' && $snapSuggestedPts !== null && $snapSuggestedPts !== $finalAwardedPts)
                                            <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">Saran sistem: +{{ $snapSuggestedPts }} poin</div>
                                        @endif
                                    </div>
                                    <span class="badge {{ $activity->status === 'VERIFIED' ? 'badge-success' : 'badge-danger' }}">
                                        {{ $activity->status === 'VERIFIED' ? 'Terverifikasi' : 'Ditolak' }}
                                    </span>
                                </div>
                                <p style="font-size: 12.5px; color: var(--text-secondary); line-height: 1.55;">
                                    Pengajuan ini sudah diputuskan dan bersifat read-only.
                                </p>
                            @else
                                <form method="POST" action="{{ $reviewActionUrl ?? '/api/v1/admin/feeding/activities/' . $activity->id . '/review' }}" id="reviewDecisionForm" onsubmit="return handleDecisionSubmit(event);">
                                    @csrf
                                    <input type="hidden" name="decision" id="selectedDecisionInput" value="VERIFIED">

                                    <div class="points-card">
                                        <div class="points-card-top">
                                            <div style="min-width: 0;">
                                                <label for="pointsInput" class="points-card-label">Poin Diberikan</label>
                                                @if($cappedDaily)
                                                    <span class="points-card-hint points-card-hint--capped">
                                                        Kuota {{ $dailyCapCount }}x/hari relawan sudah terpenuhi &middot; poin otomatis 0
                                                    </span>
                                                @else
                                                    <span class="points-card-hint">
                                                        Saran sistem: <strong>+{{ $suggestedVal }} poin</strong> &middot; maks {{ $maxPts }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="points-input-wrap {{ $cappedDaily ? 'points-input-wrap--locked' : '' }}">
                                                <input
                                                    type="number"
                                                    id="pointsInput"
                                                    name="points"
                                                    class="points-number-input"
                                                    min="0"
                                                    max="{{ $maxPts }}"
                                                    step="1"
                                                    value="{{ $suggestedVal }}"
                                                    @if($cappedDaily) readonly @endif
                                                    oninput="syncPointsPresetActive()"
                                                >
                                                <span class="points-unit">poin</span>
                                            </div>
                                        </div>

                                        @if(!$cappedDaily)
                                            <div class="points-presets" id="pointsPresetBar" aria-label="Pilihan cepat poin">
                                                @foreach($presetValues as $pv)
                                                    <button
                                                        type="button"
                                                        class="points-preset-btn {{ $pv === $suggestedVal ? 'is-active' : '' }}"
                                                        data-pts="{{ $pv }}"
                                                        onclick="setManualPoints({{ $pv }})"
                                                    >
                                                        @if($pv === $suggestedVal)
                                                            Saran: {{ $pv }}
                                                        @else
                                                            {{ $pv }}
                                                        @endif
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>

                                    <div class="field">
                                        <label for="reasonInput">Alasan Keputusan *</label>
                                        <div class="quick-reasons" aria-label="Template alasan cepat">
                                            <button type="button" class="quick-chip" onclick="fillQuickReason('Foto mangkuk dan pakan terlihat jelas sesuai lokasi spot.')">✓ Foto valid &amp; jelas</button>
                                            <button type="button" class="quick-chip" onclick="fillQuickReason('Bukti pemberian pakan sesuai dan wadah bersih.')">✓ Wadah bersih</button>
                                            <button type="button" class="quick-chip quick-chip--reject" onclick="fillQuickReason('Foto buram atau mangkuk pakan tidak terlihat jelas.')">✕ Foto tidak jelas</button>
                                            <button type="button" class="quick-chip quick-chip--reject" onclick="fillQuickReason('Foto terindikasi duplikat atau tidak sesuai waktu sesi.')">✕ Indikasi duplikat</button>
                                        </div>
                                        <textarea
                                            id="reasonInput"
                                            name="reason"
                                            class="textarea-control"
                                            rows="4"
                                            required
                                            placeholder="Tuliskan alasan persetujuan atau penolakan..."
                                        >{{ $activity->latestReview?->reason ?? '' }}</textarea>
                                    </div>

                                    <div id="decisionErrorText" style="display: none; color: var(--danger); font-size: 12.5px; margin-top: 6px; font-weight: 500;">
                                        Alasan keputusan wajib diisi.
                                    </div>

                                    <div class="decision-actions">
                                        <button
                                            type="submit"
                                            class="btn btn-success"
                                            id="btnApproveDecision"
                                            onclick="document.getElementById('selectedDecisionInput').value = 'VERIFIED';"
                                        >
                                            <span id="btnApproveText">Setujui</span>
                                        </button>
                                        <button
                                            type="submit"
                                            class="btn btn-danger-solid"
                                            id="btnRejectDecision"
                                            onclick="document.getElementById('selectedDecisionInput').value = 'REJECTED';"
                                        >
                                            <span id="btnRejectText">Tolak</span>
                                        </button>
                                    </div>
                                </form>
                            @endif

                            @if($activity->reviews && $activity->reviews->count() > 0)
                                <div class="divider"></div>
                                <div class="detail-section-title" style="border-bottom: none; padding-bottom: 0; margin-bottom: 10px;">Riwayat Keputusan Sebelumnya</div>
                                @foreach($activity->reviews->sortByDesc('created_at') as $rev)
                                    <div class="history-entry">
                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                            <strong>{{ $rev->reviewer?->name ?? 'Admin' }}</strong>
                                            <span class="badge {{ $rev->decision === 'REJECTED' ? 'badge-danger' : 'badge-success' }}">
                                                {{ $rev->decision === 'REJECTED' ? 'Ditolak' : 'Disetujui' }}
                                            </span>
                                        </div>
                                        <div style="color: var(--text-secondary); margin-top: 5px; line-height: 1.5;">{{ $rev->reason }}</div>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- LIGHTBOX -->
    <div class="lightbox-backdrop" id="photoLightbox" onclick="closeLightbox()">
        <div class="lightbox-box" onclick="event.stopPropagation()">
            <button type="button" class="btn-icon-close" onclick="closeLightbox()" title="Tutup" aria-label="Tutup" style="position: absolute; top: 12px; right: 12px; background: rgba(28, 25, 23, 0.78); border-color: rgba(255, 255, 255, 0.22); color: #FFFFFF;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18"/>
                    <path d="m6 6 12 12"/>
                </svg>
            </button>
            <img src="" id="lightboxImg" alt="Foto Bukti">
        </div>
    </div>

    <script>
        function setManualPoints(val) {
            const input = document.getElementById('pointsInput');
            if (!input || input.readOnly) return;
            input.value = String(val);
            syncPointsPresetActive();
        }

        function syncPointsPresetActive() {
            const input = document.getElementById('pointsInput');
            if (!input) return;
            const current = String(input.value).trim();
            document.querySelectorAll('#pointsPresetBar .points-preset-btn').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.dataset.pts === current);
            });
        }

        function fillQuickReason(text) {
            const el = document.getElementById('reasonInput');
            if (!el) return;
            el.value = text;
            el.focus();
        }

        function handleDecisionSubmit(e) {
            const reason = document.getElementById('reasonInput').value.trim();
            const errEl = document.getElementById('decisionErrorText');
            const decision = document.getElementById('selectedDecisionInput').value;
            const pointsEl = document.getElementById('pointsInput');

            if (decision === 'VERIFIED' && pointsEl && !pointsEl.readOnly) {
                const rawPts = String(pointsEl.value).trim();
                const maxPts = parseInt(pointsEl.max || '20', 10);
                const parsedPts = Number(rawPts);
                if (rawPts === '' || !Number.isInteger(parsedPts) || parsedPts < 0 || parsedPts > maxPts) {
                    e.preventDefault();
                    errEl.textContent = 'Poin harus berupa bilangan bulat antara 0 sampai ' + maxPts + '.';
                    errEl.style.display = 'block';
                    pointsEl.focus();
                    return false;
                }
            }

            if (!reason) {
                e.preventDefault();
                errEl.textContent = 'Alasan keputusan wajib diisi.';
                errEl.style.display = 'block';
                document.getElementById('reasonInput').focus();
                return false;
            }
            errEl.style.display = 'none';
            const approveBtn = document.getElementById('btnApproveDecision');
            const rejectBtn = document.getElementById('btnRejectDecision');
            approveBtn.disabled = true;
            rejectBtn.disabled = true;
            if (decision === 'REJECTED') {
                document.getElementById('btnRejectText').innerHTML = '<span class="btn-spinner"></span> Memproses...';
            } else {
                document.getElementById('btnApproveText').innerHTML = '<span class="btn-spinner"></span> Memproses...';
            }
            return true;
        }

        function openLightbox(url) {
            document.getElementById('lightboxImg').src = url;
            document.getElementById('photoLightbox').classList.add('open');
        }

        function closeLightbox() {
            document.getElementById('photoLightbox').classList.remove('open');
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeLightbox();
            }
        });
    </script>
</body>
</html>
