<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meowtopia Admin — Feeding Spot</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    @include('admin.partials.theme')
    <style>
        .spot-cell {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 190px;
        }

        .spot-thumb {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            object-fit: cover;
            border: 1px solid var(--border);
            flex-shrink: 0;
            background: var(--primary-soft);
        }

        .spot-thumb-fallback {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--primary-soft);
            border: 1px solid var(--primary-border);
            color: var(--primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .spot-thumb-fallback svg { width: 18px; height: 18px; }
        .spot-name { font-weight: 700; color: var(--text-primary); font-size: 13.5px; }

        .spot-cats-readonly {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            min-width: 190px;
            max-width: 310px;
        }
        .spot-cats-empty {
            font-size: 12.5px;
            color: var(--text-muted);
            font-style: italic;
        }
        .spot-cats-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .cat-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px 3px 4px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            background: var(--surface-subtle);
            color: var(--text-primary);
            border: 1px solid var(--border);
            line-height: 1.3;
        }
        .cat-chip-avatar {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            border: 1px solid var(--border);
            background: var(--primary-soft);
        }
        .cat-chip-initial {
            width: 22px;
            height: 22px;
            border-radius: 50%;
            flex-shrink: 0;
            background: var(--primary-soft);
            color: var(--primary-hover);
            border: 1px solid var(--primary-border);
            font-size: 10.5px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .cat-chip-code {
            font-size: 10.5px;
            color: var(--text-muted);
            font-weight: 500;
        }
        .cat-chip-more {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 700;
            background: var(--primary-soft);
            color: var(--primary-hover);
            border: 1px solid var(--primary-border);
        }
        .cat-chip-remove {
            border: none;
            background: transparent;
            color: var(--text-muted);
            cursor: pointer;
            padding: 0 2px;
            font-size: 14px;
            line-height: 1;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .cat-chip-remove:hover {
            color: #B91C1C;
            background: #FEE2E2;
        }
        .multi-cat-box {
            border: 1px solid var(--border);
            border-radius: 14px;
            background: var(--surface-subtle);
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .multi-cat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .multi-cat-count {
            font-size: 11.5px;
            font-weight: 700;
            color: var(--primary-hover);
            background: var(--primary-soft);
            border: 1px solid var(--primary-border);
            padding: 2px 10px;
            border-radius: 999px;
        }
        .multi-cat-search {
            height: 36px;
            font-size: 12.5px;
            background: var(--surface);
        }
        .multi-cat-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(185px, 1fr));
            gap: 7px;
            max-height: 170px;
            overflow-y: auto;
            padding-right: 4px;
        }
        .multi-cat-option {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 10px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--surface);
            cursor: pointer;
            font-size: 12.5px;
            transition: border-color 0.14s ease, background-color 0.14s ease;
            user-select: none;
        }
        .multi-cat-option:hover {
            border-color: var(--primary-border);
            background: #FFFBF5;
        }
        .multi-cat-option.is-checked {
            border-color: var(--primary);
            background: var(--primary-soft);
        }
        .multi-cat-option input[type="checkbox"] {
            accent-color: var(--primary);
            width: 15px;
            height: 15px;
            margin: 0;
            cursor: pointer;
            flex-shrink: 0;
        }
        .detail-cats-wrap {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 4px;
        }

        #spotPickerMap {
            width: 100%;
            height: 260px;
            border-radius: 12px;
            border: 1px solid var(--border-strong);
        }

        .map-info-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 10px 14px;
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 12.5px;
            margin-top: 8px;
        }

        .area-identified-tag { font-weight: 700; color: var(--primary-hover); }

        .tab-section { display: none; }
        .tab-section.active { display: block; }

        /* ================= AUDIT TAB (RIWAYAT SPOT & REVIEW) ================= */
        .bento-hero--audit {
            background: linear-gradient(135deg, #FFFFFF 0%, #FAF6F0 58%, #F2EAE0 100%);
            border-color: var(--border-strong);
        }
        .bento-hero--audit .bento-hero-watermark { color: #8C7A6B; opacity: 0.12; }

        .audit-panel + .audit-panel { margin-top: 22px; }

        .audit-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .audit-panel-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .audit-filter-bar {
            padding: 14px 20px 16px;
            background: var(--surface-subtle);
            border-bottom: 1px solid var(--border);
        }
        .audit-filter-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr)) repeat(2, minmax(136px, 0.85fr)) auto;
            gap: 10px 12px;
            align-items: end;
        }
        .audit-filter-grid.audit-filter-grid--4 {
            grid-template-columns: repeat(2, minmax(0, 1fr)) repeat(2, minmax(136px, 0.85fr)) auto;
        }
        .audit-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
        }
        .audit-field label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--text-secondary);
            line-height: 1.2;
        }
        .audit-field .select-control,
        .audit-field .input-control {
            width: 100%;
            min-width: 0;
            height: 36px;
            font-size: 12.5px;
            padding: 0 11px;
            background: var(--surface);
            border-radius: 9px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .audit-field .select-control {
            padding-right: 30px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='15' height='15' viewBox='0 0 24 24' fill='none' stroke='%2357534E' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 9px center;
            background-size: 14px 14px;
        }
        .audit-filter-actions {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .audit-filter-actions .btn {
            height: 36px;
            padding: 0 14px;
            font-size: 12.5px;
            border-radius: 9px;
        }

        .audit-table td { vertical-align: top; }
        .audit-time {
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--text-primary);
        }
        .audit-sub {
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 3px;
            line-height: 1.4;
        }
        .audit-primary {
            font-size: 13px;
            font-weight: 600;
            color: var(--text-primary);
            line-height: 1.35;
        }
        .audit-diff-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 12.5px;
            line-height: 1.4;
            min-width: 190px;
        }
        .audit-diff-row {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 4px;
        }
        .audit-diff-key {
            font-weight: 600;
            color: var(--text-secondary);
        }
        .audit-diff-old {
            color: var(--text-muted);
            text-decoration: line-through;
            font-variant-numeric: tabular-nums;
        }
        .audit-diff-new {
            color: var(--text-primary);
            font-weight: 600;
            font-variant-numeric: tabular-nums;
        }
        .audit-diff-arrow {
            color: var(--text-muted);
            font-size: 11px;
        }
        .audit-flags {
            margin-top: 6px;
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
        }
        .audit-flag-tag {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            background: var(--surface-subtle);
            color: var(--text-secondary);
            border: 1px solid var(--border);
        }
        .audit-flag-tag.is-risk {
            background: var(--danger-bg);
            color: #B91C1C;
            border-color: var(--danger-border);
        }
        .audit-flag-tag.is-appeal {
            background: var(--warning-bg);
            color: #92400E;
            border-color: var(--warning-border);
        }
        .audit-reward-line {
            font-size: 12px;
            color: var(--text-secondary);
            font-weight: 500;
            margin-top: 4px;
            font-variant-numeric: tabular-nums;
        }

        @media (max-width: 1220px) {
            .audit-filter-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
            .audit-filter-grid.audit-filter-grid--4 {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .audit-filter-actions {
                justify-content: flex-start;
            }
        }
        @media (max-width: 720px) {
            .audit-filter-bar { padding: 12px 14px 14px; }
            .audit-filter-grid {
                grid-template-columns: 1fr;
            }
            .audit-filter-actions .btn {
                flex: 1;
                height: 44px;
            }
            .audit-field .select-control,
            .audit-field .input-control {
                height: 44px;
            }
        }

        .setting-card {
            background: var(--surface-subtle);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .setting-card .input-control { background: var(--surface); }

        /* ================= REVIEW QUEUE RISK HIGHLIGHT ================= */
        .data-table tbody tr.row-flagged td {
            background: #FEF2F2;
        }
        .data-table tbody tr.row-flagged td:first-child {
            box-shadow: inset 4px 0 0 #DC2626;
        }
        .data-table tbody tr.row-flagged:hover td {
            background: #FEE2E2;
        }
        .flag-badges-row {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 5px;
        }
        .flag-pill-danger {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            background: #FEE2E2;
            color: #B91C1C;
            border: 1px solid #FECACA;
        }
        .flag-pill-appeal {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            background: #FEF3C7;
            color: #B45309;
            border: 1px solid #FDE68A;
        }
        .review-filter-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }
        .review-filter-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--text-secondary);
            background: var(--surface);
            border: 1px solid var(--border);
            text-decoration: none;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .review-filter-pill:hover {
            border-color: var(--primary-border);
            color: var(--text-primary);
            background: var(--surface-subtle);
        }
        .review-filter-pill.is-active {
            background: var(--primary);
            border-color: var(--primary);
            color: #FFFFFF;
        }
        .review-filter-pill.is-danger.is-active {
            background: #DC2626;
            border-color: #DC2626;
            color: #FFFFFF;
        }
        .review-filter-count {
            font-size: 11px;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 999px;
            background: rgba(28, 25, 23, 0.08);
        }
        .review-filter-pill.is-active .review-filter-count {
            background: rgba(255, 255, 255, 0.22);
            color: #FFFFFF;
        }

        .upload-dropcard {
            border: 1px dashed var(--border-strong);
            border-radius: 12px;
            padding: 12px 14px;
            background: var(--surface-subtle);
        }

        .detail-spot-photo {
            width: 100%;
            max-height: 210px;
            object-fit: cover;
            border-radius: 14px;
            border: 1px solid var(--border);
            display: block;
        }

        /* Modal Preview Poster QR Spot (Pure white body, paw accents on orange header only, plain manual code, viewfinder QR) */
        .modal-box.modal-spot-qr { max-width: 820px; }
        .spot-poster-preview {
            background: #FFFFFF;
            border: 1.5px solid #E6DFD6;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 12px 28px rgba(28, 25, 23, 0.09);
        }
        .spot-poster-head {
            background: #EA580C;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='360' height='80' viewBox='0 0 360 80'%3E%3Cg fill='%23FFFFFF' fill-opacity='0.14'%3E%3Cg transform='translate(38,56) rotate(-18) scale(0.9)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(106,24) rotate(22) scale(1.05)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(178,52) rotate(-24) scale(1.18)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(248,24) rotate(16) scale(1.02)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3Cg transform='translate(314,54) rotate(-14) scale(1.25)'%3E%3Cpath d='M0 -5 C7.5 -5 11.5 1 10.5 6.5 C9.6 10.8 5.4 11.6 0 9.8 C-5.4 11.6 -9.6 10.8 -10.5 6.5 C-11.5 1 -7.5 -5 0 -5 Z'/%3E%3Cellipse cx='-11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3Cellipse cx='-4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='4' cy='-13.2' rx='3.8' ry='5.1'/%3E%3Cellipse cx='11.2' cy='-8.2' rx='3.6' ry='4.8'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right center;
            padding: 15px 22px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .spot-poster-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .spot-poster-logo {
            width: 44px;
            height: 44px;
            border-radius: 11px;
            overflow: hidden;
            background: #FFFFFF;
            border: 2px solid #FFFFFF;
            flex-shrink: 0;
        }
        .spot-poster-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: scale(1.30);
            display: block;
        }
        .spot-poster-title {
            font-size: 18px;
            font-weight: 800;
            color: #FFFFFF;
            line-height: 1.1;
            letter-spacing: -0.02em;
        }
        .spot-poster-sub {
            font-size: 10px;
            font-weight: 700;
            color: #FFEDD5;
            letter-spacing: 0.08em;
            margin-top: 2px;
        }
        .spot-poster-body {
            display: grid;
            grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
            gap: 26px;
            padding: 24px 26px 26px 26px;
            align-items: center;
        }
        .spot-poster-name {
            font-size: 22px;
            font-weight: 800;
            color: #1C1917;
            letter-spacing: -0.02em;
            line-height: 1.2;
        }
        .spot-poster-loc {
            font-size: 12.5px;
            font-weight: 600;
            color: #78716C;
            margin-top: 4px;
        }
        .spot-poster-divider {
            height: 1px;
            background: #EADFD2;
            margin: 14px 0;
        }
        .spot-poster-steps-title {
            font-size: 10.5px;
            font-weight: 800;
            color: #EA580C;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .spot-poster-steps {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .spot-poster-steps li {
            display: flex;
            align-items: flex-start;
            gap: 10px;
        }
        .spot-poster-num {
            width: 24px;
            height: 24px;
            border-radius: 999px;
            background: #EA580C;
            color: #FFFFFF;
            font-size: 12px;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            margin-top: 1px;
        }
        .spot-poster-step-t { font-size: 13px; font-weight: 700; color: #1C1917; line-height: 1.25; }
        .spot-poster-step-d { font-size: 11.5px; color: #57534E; margin-top: 1px; line-height: 1.35; }
        .spot-poster-manual {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #EAE4DC;
        }
        .spot-poster-manual-label {
            font-size: 9.5px;
            font-weight: 800;
            color: #78716C;
            letter-spacing: 0.06em;
            text-transform: uppercase;
        }
        .spot-poster-manual-val {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 19px;
            font-weight: 800;
            color: #1C1917;
            letter-spacing: 0.04em;
            margin-top: 2px;
        }
        .spot-poster-qr-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
        .spot-poster-scan-label {
            font-size: 11.5px;
            font-weight: 800;
            color: #EA580C;
            letter-spacing: 0.09em;
            margin-bottom: 6px;
        }
        .spot-poster-qr-frame {
            position: relative;
            padding: 10px;
            background: #FFFFFF;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .spot-poster-qr-frame .vf {
            position: absolute;
            width: 24px;
            height: 24px;
            border-color: #EA580C;
            border-style: solid;
            pointer-events: none;
        }
        .spot-poster-qr-frame .vf-tl { top: -2px; left: -2px; border-width: 3.5px 0 0 3.5px; border-top-left-radius: 10px; }
        .spot-poster-qr-frame .vf-tr { top: -2px; right: -2px; border-width: 3.5px 3.5px 0 0; border-top-right-radius: 10px; }
        .spot-poster-qr-frame .vf-bl { bottom: -2px; left: -2px; border-width: 0 0 3.5px 3.5px; border-bottom-left-radius: 10px; }
        .spot-poster-qr-frame .vf-br { bottom: -2px; right: -2px; border-width: 0 3.5px 3.5px 0; border-bottom-right-radius: 10px; }
        .spot-poster-qr-slot svg {
            width: 196px;
            height: 196px;
            display: block;
        }
        .spot-poster-qr-cap {
            margin-top: 10px;
            font-size: 11px;
            font-weight: 600;
            color: #78716C;
        }
        .spot-poster-stores {
            margin-top: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .store-badge-chip {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 10px;
            border-radius: 8px;
            background: #FAF9F7;
            border: 1px solid #E2DBD2;
            color: #111827;
            text-align: left;
            line-height: 1.1;
        }
        .store-badge-sub { display: block; font-size: 7.5px; font-weight: 600; color: #57534E; }
        .store-badge-main { display: block; font-size: 12px; font-weight: 700; color: #111827; letter-spacing: -0.02em; }
        @media (max-width: 720px) {
            .spot-poster-body { grid-template-columns: 1fr; }
        }

        .detail-spot-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 14px 16px;
            border-radius: 14px;
            background: linear-gradient(135deg, #FFFFFF 0%, #FFF7ED 100%);
            border: 1px solid var(--primary-border);
        }

        .clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            max-width: 260px;
        }
    </style>
</head>
<body>
@php
    $activeCount = (int) ($statusCounts['ACTIVE'] ?? 0);
    $tempCount = (int) ($statusCounts['TEMPORARILY_UNAVAILABLE'] ?? 0);
    $inactiveCount = (int) ($statusCounts['INACTIVE'] ?? 0);
    $pendingCount = (int) ($pendingCount ?? $pendingActivities->count());
    $pendingSuspiciousCount = (int) ($pendingSuspiciousCount ?? 0);
    $pendingNormalCount = (int) ($pendingNormalCount ?? 0);
    $activeReviewRisk = $reviewRisk ?? '';

    $statusLabels = [
        'ACTIVE' => 'Aktif',
        'TEMPORARILY_UNAVAILABLE' => 'Sementara Tutup',
        'INACTIVE' => 'Nonaktif',
    ];
    $selectedStatus = $filters['status'] ?? '';
    $selectedStatusLabel = $selectedStatus !== '' ? ($statusLabels[$selectedStatus] ?? $selectedStatus) : 'Semua Status';
    $hasSpotFilters = !empty($filters['search']) || $selectedStatus !== '';

    $spotActionLabels = [
        'CREATED' => 'Ditambah',
        'UPDATED' => 'Diubah',
        'DEACTIVATED' => 'Dinonaktifkan',
        'REACTIVATED' => 'Diaktifkan kembali',
        'MARKED_UNAVAILABLE' => 'Sementara tidak tersedia',
        'QR_REGENERATED' => 'QR diganti',
    ];
    $sFilters = $spotHistoryFilters ?? [];
    $rFilters = $reviewHistoryFilters ?? [];
@endphp

    @include('admin.partials.sidebar', [
        'activeNav' => $activeTab,
    ])

    <div class="main-wrapper">
        <main class="page-content">
            @if(request()->filled('notice'))
                <div class="alert alert-success" id="noticeBanner">
                    <span>{{ request()->query('notice') }}</span>
                    <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" title="Tutup" aria-label="Tutup">&times;</button>
                </div>
            @endif

            @if(request()->filled('error') || (isset($errors) && $errors->any()))
                <div class="alert alert-danger" id="errorBanner">
                    <span>
                        {{ request()->query('error') }}
                        @if(isset($errors) && $errors->any())
                            {{ implode(' ', $errors->all()) }}
                        @endif
                    </span>
                    <button type="button" class="alert-close" onclick="this.closest('.alert').remove()" aria-label="Tutup">&times;</button>
                </div>
            @endif

            <!-- ================= TAB 1: LOKASI FEEDING SPOT (WARM EDITORIAL THEME) ================= -->
            @if($canManageSpots)
            <section id="tabSection-spots" class="tab-section {{ $activeTab === 'spots' ? 'active' : '' }}">
                <section class="bento-hero bento-hero--spots">
                    <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                        <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/>
                    </svg>
                    <div class="bento-hero-left">
                        <h1 class="bento-hero-title">Lokasi Feeding Spot</h1>
                        <p class="bento-hero-sub">Kelola titik pakan resmi kampus, daftar kucing terkait, dan lembar QR spot.</p>
                    </div>
                    <div class="bento-hero-actions">
                        <a href="/admin/feeding/qr-sheet" target="_blank" class="btn btn-neutral">
                            Cetak Semua QR
                        </a>
                        <button type="button" class="btn btn-emerald" onclick="openCreateSpotModal()">
                            + Tambah Feeding Spot
                        </button>
                    </div>
                </section>

                <!-- CONTEXTUAL STAT CARDS -->
                <div class="stats-grid stats-grid-4">
                    <a href="/admin/feeding?tab=spots" class="stat-item stat-card-orange {{ empty($selectedStatus) ? 'active' : '' }}">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        </span>
                        <div class="stat-body">
                            <span class="stat-value">{{ $allSpotsCount }}</span>
                            <span class="stat-label">Total Spot</span>
                        </div>
                        <svg class="stat-watermark" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/>
                        </svg>
                    </a>
                    <a href="/admin/feeding?tab=spots&status=ACTIVE" class="stat-item stat-card-green {{ $selectedStatus === 'ACTIVE' ? 'active' : '' }}">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                        </span>
                        <div class="stat-body">
                            <span class="stat-value">{{ $activeCount }}</span>
                            <span class="stat-label">Aktif</span>
                        </div>
                        <svg class="stat-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                    </a>
                    <a href="/admin/feeding?tab=spots&status=TEMPORARILY_UNAVAILABLE" class="stat-item stat-card-amber {{ $selectedStatus === 'TEMPORARILY_UNAVAILABLE' ? 'active' : '' }}">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>
                        </span>
                        <div class="stat-body">
                            <span class="stat-value">{{ $tempCount }}</span>
                            <span class="stat-label">Sementara Tutup</span>
                        </div>
                        <svg class="stat-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/>
                        </svg>
                    </a>
                    <a href="/admin/feeding?tab=spots&status=INACTIVE" class="stat-item stat-card-slate {{ $selectedStatus === 'INACTIVE' ? 'active' : '' }}">
                        <span class="stat-icon-chip">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                        </span>
                        <div class="stat-body">
                            <span class="stat-value">{{ $inactiveCount }}</span>
                            <span class="stat-label">Nonaktif</span>
                        </div>
                        <svg class="stat-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                        </svg>
                    </a>
                </div>

                <div class="panel">
                    <form method="GET" action="/admin/feeding" id="spotFilterForm" class="toolbar">
                        <input type="hidden" name="tab" value="spots">
                        <div class="filter-row">
                            <div class="search-wrap" id="spotSearchWrap">
                                <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                                <input
                                    type="text"
                                    name="search"
                                    id="spotSearchInput"
                                    value="{{ $filters['search'] ?? '' }}"
                                    placeholder="Cari nama atau kode spot..."
                                    class="input input-search"
                                    autocomplete="off"
                                >
                            </div>

                            <div class="custom-dd {{ $selectedStatus !== '' ? 'has-value' : '' }}" data-dd="status">
                                <input type="hidden" name="status" value="{{ $selectedStatus }}">
                                <button type="button" class="custom-dd-trigger" aria-haspopup="listbox" aria-expanded="false">
                                    <span class="custom-dd-label">{{ $selectedStatusLabel }}</span>
                                    <svg class="custom-dd-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                                <div class="custom-dd-menu" role="listbox">
                                    <button type="button" class="custom-dd-option {{ $selectedStatus === '' ? 'selected' : '' }}" data-value="">
                                        <span>Semua Status</span>
                                    </button>
                                    @foreach($statusLabels as $sk => $sv)
                                        <button type="button" class="custom-dd-option {{ $selectedStatus === $sk ? 'selected' : '' }}" data-value="{{ $sk }}">
                                            <span>{{ $sv }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div id="spotResetSlot">
                            @if($hasSpotFilters)
                                <a href="/admin/feeding?tab=spots" class="btn btn-neutral btn-sm">Reset</a>
                            @endif
                        </div>
                    </form>

                    <div id="spotTableRegion">
                        <div class="table-scroll">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Spot</th>
                                        <th>Kucing Terkait</th>
                                        <th>Status</th>
                                        <th style="width: 175px;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($spots as $spot)
                                        @php
                                            $linkedCats = is_array($spot['cats'] ?? null) ? $spot['cats'] : [];
                                            $linkedCatIds = array_column($linkedCats, 'id');
                                        @endphp
                                        <tr>
                                            <td>
                                                <div class="spot-cell">
                                                    @if(!empty($spot['image_url']))
                                                        <img src="{{ $spot['image_url'] }}" alt="Foto {{ $spot['name'] }}" class="spot-thumb">
                                                    @else
                                                        <span class="spot-thumb-fallback" aria-hidden="true">
                                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                                        </span>
                                                    @endif
                                                    <div style="min-width: 0;">
                                                        <div class="spot-name">{{ $spot['name'] }}</div>
                                                        <div class="spot-code" style="color: var(--text-muted); margin-top: 2px;">{{ $spot['code'] }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                @php
                                                    $visibleCats = array_slice($linkedCats, 0, 3);
                                                    $overflowCount = max(0, count($linkedCats) - 3);
                                                    $allCatNamesTooltip = implode(', ', array_map(fn ($c) => ($c['name'] ?? '') . ' (' . ($c['unique_code'] ?? '') . ')', $linkedCats));
                                                @endphp
                                                <div class="spot-cats-readonly" title="{{ $allCatNamesTooltip ?: 'Belum ada kucing terkait — tambahkan lewat tombol Edit' }}">
                                                    @if(!empty($visibleCats))
                                                        @foreach($visibleCats as $lc)
                                                            <span class="cat-chip">
                                                                @if(!empty($lc['photo_url']))
                                                                    <img src="{{ $lc['photo_url'] }}" alt="{{ $lc['name'] }}" class="cat-chip-avatar">
                                                                @else
                                                                    <span class="cat-chip-initial">{{ strtoupper(substr((string) ($lc['name'] ?? 'K'), 0, 1)) }}</span>
                                                                @endif
                                                                <span>{{ $lc['name'] }}</span>
                                                            </span>
                                                        @endforeach
                                                        @if($overflowCount > 0)
                                                            <span class="cat-chip-more">+{{ $overflowCount }} lainnya</span>
                                                        @endif
                                                    @else
                                                        <span class="spot-cats-empty">Belum ada kucing</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td>
                                                @if($spot['status'] === 'ACTIVE')
                                                    <span class="status-label status-active">Aktif</span>
                                                @elseif($spot['status'] === 'TEMPORARILY_UNAVAILABLE')
                                                    <span class="status-label status-temp">Sementara Tutup</span>
                                                @else
                                                    <span class="status-label status-inactive">Nonaktif</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="actions-cell">
                                                    <button type="button" class="icon-btn icon-btn-detail" title="Detail spot" aria-label="Detail {{ $spot['code'] }}" onclick='openDetailSpotModal(@json($spot))'>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    </button>
                                                    <button type="button" class="icon-btn icon-btn-edit" title="Edit spot" aria-label="Edit {{ $spot['code'] }}" onclick='openEditSpotModal(@json($spot))'>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                                    </button>
                                                    <button type="button" class="icon-btn icon-btn-qr" title="Pratinjau QR Spot" aria-label="Pratinjau QR {{ $spot['code'] }}" onclick='openSpotQrModal(@json($spot))'>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/></svg>
                                                    </button>
                                                    @if($spot['status'] !== 'INACTIVE')
                                                        <form method="POST" action="/admin/feeding/spots/{{ $spot['id'] }}/update" onsubmit="return confirm('Nonaktifkan spot {{ $spot['code'] }}?');" style="display:inline;">
                                                            @csrf
                                                            <input type="hidden" name="status" value="INACTIVE">
                                                            <input type="hidden" name="status_reason" value="Dinonaktifkan oleh Admin">
                                                            <button type="submit" class="icon-btn icon-btn-delete" title="Nonaktifkan spot" aria-label="Nonaktifkan {{ $spot['code'] }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                                                            </button>
                                                        </form>
                                                    @else
                                                        <form method="POST" action="/admin/feeding/spots/{{ $spot['id'] }}/update" style="display:inline;">
                                                            @csrf
                                                            <input type="hidden" name="status" value="ACTIVE">
                                                            <button type="submit" class="icon-btn icon-btn-restore" title="Aktifkan spot" aria-label="Aktifkan {{ $spot['code'] }}">
                                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4">
                                                <div class="empty-state">
                                                    @if($hasSpotFilters)
                                                        <div class="empty-state-title">Spot tidak ditemukan.</div>
                                                        <p class="empty-state-desc">Tidak ada feeding spot yang cocok dengan pencarian atau filter status ini.</p>
                                                        <div style="margin-top: 14px;">
                                                            <a href="/admin/feeding?tab=spots" class="btn btn-neutral btn-sm">Reset Filter</a>
                                                        </div>
                                                    @else
                                                        <div class="empty-state-title">Belum ada lokasi feeding spot.</div>
                                                        <p class="empty-state-desc">Gunakan tombol + Tambah Feeding Spot di bagian atas untuk membuat spot pertama.</p>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @include('feeding-spot::filament.partials.pagination', [
                            'paginator' => $spotsPaginator,
                            'itemLabel' => 'spot',
                        ])

                        @foreach(($spotQrPreviewMap ?? []) as $spotId => $qrData)
                            <template id="spot-qr-svg-{{ $spotId }}">{!! $qrData['qr_svg'] !!}</template>
                            <div id="spot-qr-meta-{{ $spotId }}" data-location="{{ $qrData['location_name'] }}" style="display:none;"></div>
                        @endforeach
                    </div>
                </div>
            </section>
            @endif

            <!-- ================= TAB 2: ANTREAN REVIEW (SOFT SKY BLUE THEME) ================= -->
            @if($canReview)
            @php
                $suspiciousFlagMap = [
                    'PHOTO_REUSED' => 'Foto Duplikat',
                    'PHOTO_SIMILAR' => 'Foto Mirip',
                    'TIME_MISMATCH' => 'Waktu Foto Tidak Cocok',
                    'HIGH_DAILY_FREQUENCY' => 'Pengajuan Terlalu Sering',
                ];
            @endphp
            <section id="tabSection-reviews" class="tab-section {{ $activeTab === 'reviews' ? 'active' : '' }}">
                <section class="bento-hero bento-hero--reviews">
                    <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>
                    </svg>
                    <div class="bento-hero-left">
                        <div class="bento-hero-title-row">
                            <h1 class="bento-hero-title">Antrean Review</h1>
                            <span class="badge {{ $pendingCount > 0 ? 'badge-warning' : 'badge-success' }}">
                                {{ $pendingCount }} menunggu validasi
                            </span>
                        </div>
                        <p class="bento-hero-sub">Seluruh pengajuan wajib divalidasi manusia sebelum poin cair. Baris merah menandakan peringatan dini sistem.</p>
                    </div>
                </section>

                <div class="panel">
                    <div class="panel-header">
                        <div>
                            <h2 class="panel-title">Antrean Menunggu Pemeriksaan (Terlama di atas)</h2>
                        </div>
                        <span class="badge badge-neutral">{{ $reviewsPaginator->total() }} antrean</span>
                    </div>

                    <div class="toolbar">
                        <div class="review-filter-pills" role="navigation" aria-label="Filter status risiko antrean review">
                            <a href="/admin/feeding?tab=reviews" class="review-filter-pill {{ $activeReviewRisk === '' ? 'is-active' : '' }}">
                                <span>Semua</span>
                                <span class="review-filter-count">{{ $pendingCount }}</span>
                            </a>
                            <a href="/admin/feeding?tab=reviews&review_risk=suspicious" class="review-filter-pill is-danger {{ $activeReviewRisk === 'suspicious' ? 'is-active' : '' }}">
                                <span>Mencurigakan</span>
                                <span class="review-filter-count">{{ $pendingSuspiciousCount }}</span>
                            </a>
                            <a href="/admin/feeding?tab=reviews&review_risk=normal" class="review-filter-pill {{ $activeReviewRisk === 'normal' ? 'is-active' : '' }}">
                                <span>Tidak Mencurigakan</span>
                                <span class="review-filter-count">{{ $pendingNormalCount }}</span>
                            </a>
                        </div>
                        @if($activeReviewRisk !== '')
                            <a href="/admin/feeding?tab=reviews" class="btn btn-neutral btn-sm">Reset Filter</a>
                        @endif
                    </div>

                    <div class="table-scroll">
                        <table class="data-table" id="reviewQueueTable">
                            <thead>
                                <tr>
                                    <th>Referensi</th>
                                    <th>Relawan</th>
                                    <th>Lokasi Spot</th>
                                    <th>Waktu Pengajuan</th>
                                    <th style="width: 145px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pendingActivities as $item)
                                    @php
                                        $itemFlags = is_array($item->flags) ? $item->flags : [];
                                        $matchedSuspicious = array_values(array_intersect($itemFlags, array_keys($suspiciousFlagMap)));
                                        $isRowFlagged = !empty($matchedSuspicious);
                                        $isAppeal = ($item->appeal_status ?? 'NONE') === 'PENDING' || in_array('USER_APPEAL', $itemFlags, true);
                                        $submittedAt = $item->finalized_at ?? $item->created_at;
                                    @endphp
                                    <tr class="{{ $isRowFlagged ? 'row-flagged' : '' }}">
                                        <td>
                                            <span class="spot-code">{{ $item->feeding_record_ref }}</span>
                                            @if($isRowFlagged || $isAppeal)
                                                <div class="flag-badges-row">
                                                    @foreach($matchedSuspicious as $sf)
                                                        <span class="flag-pill-danger">{{ $suspiciousFlagMap[$sf] }}</span>
                                                    @endforeach
                                                    @if($isAppeal)
                                                        <span class="flag-pill-appeal">Banding Relawan</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <div style="font-weight: 600;">{{ $item->user?->name ?? 'Relawan' }}</div>
                                        </td>
                                        <td>{{ $item->spot?->name ?? '-' }}</td>
                                        <td>
                                            <div>{{ $submittedAt?->format('d M Y, H:i') ?? '-' }}</div>
                                            @if($submittedAt)
                                                <div style="font-size: 11.5px; color: var(--text-muted); margin-top: 2px;">{{ $submittedAt->diffForHumans() }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <a href="/admin/feeding/reviews/{{ $item->id }}" class="btn {{ $isRowFlagged ? 'btn-danger-solid' : 'btn-primary' }} btn-sm">
                                                Periksa Detail
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="empty-state">
                                                @if($activeReviewRisk === 'suspicious')
                                                    <div class="empty-state-title">Tidak ada pengajuan mencurigakan.</div>
                                                    <p class="empty-state-desc">Semua pengajuan yang menunggu pemeriksaan saat ini tidak memiliki peringatan dini.</p>
                                                    <div style="margin-top: 14px;">
                                                        <a href="/admin/feeding?tab=reviews" class="btn btn-neutral btn-sm">Tampilkan Semua</a>
                                                    </div>
                                                @elseif($activeReviewRisk === 'normal')
                                                    <div class="empty-state-title">Tidak ada pengajuan normal.</div>
                                                    <p class="empty-state-desc">Seluruh antrean yang tersisa saat ini memiliki peringatan dini.</p>
                                                    <div style="margin-top: 14px;">
                                                        <a href="/admin/feeding?tab=reviews" class="btn btn-neutral btn-sm">Tampilkan Semua</a>
                                                    </div>
                                                @else
                                                    <div class="empty-state-title">Semua antrean sudah diperiksa.</div>
                                                    <p class="empty-state-desc">Tidak ada antrean review yang menunggu pemeriksaan saat ini.</p>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @include('feeding-spot::filament.partials.pagination', [
                        'paginator' => $reviewsPaginator,
                        'itemLabel' => 'pengajuan',
                    ])
                </div>
            </section>
            @endif

            <!-- ================= TAB 3: RIWAYAT SPOT & REVIEW ================= -->
            @php
                $hasSpotHistoryFilters = collect($sFilters)->contains(fn ($v) => trim((string) $v) !== '');
                $hasReviewHistoryFilters = collect($rFilters)->contains(fn ($v) => trim((string) $v) !== '');
                $resetSpotHistoryQuery = array_filter([
                    'tab' => 'audit',
                    'review_volunteer' => $rFilters['volunteer_search'] ?? '',
                    'review_decision' => $rFilters['decision'] ?? '',
                    'review_spot_id' => $rFilters['spot_id'] ?? '',
                    'review_date_from' => $rFilters['date_from'] ?? '',
                    'review_date_to' => $rFilters['date_to'] ?? '',
                ], fn ($v) => $v !== '');
                $resetReviewHistoryQuery = array_filter([
                    'tab' => 'audit',
                    'history_spot_id' => $sFilters['spot_id'] ?? '',
                    'history_action' => $sFilters['action'] ?? '',
                    'history_date_from' => $sFilters['date_from'] ?? '',
                    'history_date_to' => $sFilters['date_to'] ?? '',
                ], fn ($v) => $v !== '');
                $spotActionBadgeMap = [
                    'CREATED' => 'status-active',
                    'REACTIVATED' => 'status-active',
                    'DEACTIVATED' => 'status-rejected',
                    'MARKED_UNAVAILABLE' => 'status-temp',
                    'QR_REGENERATED' => 'badge-info',
                    'UPDATED' => 'status-inactive',
                ];
                $auditFlagLabels = [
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
                ];
                $auditRiskFlags = \App\Modules\FeedingSpot\Services\FeedingRuleEngine::SUSPICIOUS_FLAGS;
                $auditRewardLabels = [
                    'PENDING' => 'Menunggu',
                    'CREDITED' => 'Poin Diberikan',
                    'GRANTED' => 'Poin Diberikan',
                    'NOT_ELIGIBLE' => 'Tidak Dapat Poin',
                    'REVERSED' => 'Poin Dibatalkan',
                ];
                $fieldLabels = [
                    'name' => 'Nama',
                    'status' => 'Status',
                    'latitude' => 'Latitude',
                    'longitude' => 'Longitude',
                    'territory_id' => 'Zona',
                    'description' => 'Deskripsi',
                    'status_reason' => 'Alasan',
                ];
            @endphp
            <section id="tabSection-audit" class="tab-section {{ $activeTab === 'audit' ? 'active' : '' }}">
                <section class="bento-hero bento-hero--audit">
                    <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>
                    </svg>
                    <div class="bento-hero-left">
                        <h1 class="bento-hero-title">Riwayat Spot &amp; Review</h1>
                        <p class="bento-hero-sub">Log perubahan titik pakan dan keputusan verifikasi relawan. Data hanya-baca dan tidak dapat diubah.</p>
                    </div>
                </section>

                @if($canManageSpots)
                <div class="panel audit-panel">
                    <div class="panel-header audit-panel-head">
                        <h2 class="panel-title">Riwayat Lokasi Spot (Read-only)</h2>
                        <div class="audit-panel-meta">
                            <span class="badge badge-neutral">{{ $spotHistoryPaginator->total() }} catatan</span>
                        </div>
                    </div>
                    <form method="GET" action="/admin/feeding" class="audit-filter-bar">
                        <input type="hidden" name="tab" value="audit">
                        @foreach($resetSpotHistoryQuery as $qk => $qv)
                            @if($qk !== 'tab')
                                <input type="hidden" name="{{ $qk }}" value="{{ $qv }}">
                            @endif
                        @endforeach
                        <div class="audit-filter-grid audit-filter-grid--4">
                            <div class="audit-field">
                                <label for="history_spot_id">Spot</label>
                                <select id="history_spot_id" name="history_spot_id" class="select-control">
                                    <option value="">Semua Spot</option>
                                    @foreach(($filterSpots ?? []) as $fs)
                                        <option value="{{ $fs->id }}" {{ ($sFilters['spot_id'] ?? '') === $fs->id ? 'selected' : '' }}>{{ $fs->code }} - {{ $fs->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="audit-field">
                                <label for="history_action">Aksi</label>
                                <select id="history_action" name="history_action" class="select-control">
                                    <option value="">Semua Aksi</option>
                                    @foreach($spotActionLabels as $actKey => $actLabel)
                                        @continue($actKey === 'QR_REGENERATED')
                                        <option value="{{ $actKey }}" {{ ($sFilters['action'] ?? '') === $actKey ? 'selected' : '' }}>{{ $actLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="audit-field">
                                <label for="history_date_from">Dari tanggal</label>
                                <input id="history_date_from" type="date" name="history_date_from" class="input-control" value="{{ $sFilters['date_from'] ?? '' }}">
                            </div>
                            <div class="audit-field">
                                <label for="history_date_to">Sampai tanggal</label>
                                <input id="history_date_to" type="date" name="history_date_to" class="input-control" value="{{ $sFilters['date_to'] ?? '' }}">
                            </div>
                            <div class="audit-filter-actions">
                                <button type="submit" class="btn btn-primary">Terapkan</button>
                                @if($hasSpotHistoryFilters)
                                    <a href="/admin/feeding?{{ http_build_query($resetSpotHistoryQuery) }}" class="btn btn-neutral">Reset</a>
                                @endif
                            </div>
                        </div>
                    </form>
                    <div class="table-scroll">
                        <table class="data-table audit-table">
                            <thead>
                                <tr>
                                    <th style="width: 150px;">Waktu</th>
                                    <th style="width: 155px;">Aksi</th>
                                    <th style="width: 230px;">Spot</th>
                                    <th>Ringkasan Perubahan</th>
                                    <th style="width: 230px;">Alasan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($spotHistory as $history)
                                    @php
                                        $rawChanges = is_array($history->changes ?? null) ? $history->changes : [];
                                        $diffEntries = [];
                                        if (isset($rawChanges['changed_fields']) && is_array($rawChanges['changed_fields'])) {
                                            $oldMap = is_array($rawChanges['old'] ?? null) ? $rawChanges['old'] : [];
                                            $newMap = is_array($rawChanges['new'] ?? null) ? $rawChanges['new'] : [];
                                            foreach ($rawChanges['changed_fields'] as $field) {
                                                if (isset($fieldLabels[$field])) {
                                                    $diffEntries[] = ['field' => $field, 'old' => $oldMap[$field] ?? null, 'new' => $newMap[$field] ?? null];
                                                }
                                            }
                                        } else {
                                            foreach ($rawChanges as $field => $pair) {
                                                if (isset($fieldLabels[$field]) && is_array($pair) && (array_key_exists('old', $pair) || array_key_exists('new', $pair))) {
                                                    $diffEntries[] = ['field' => $field, 'old' => $pair['old'] ?? null, 'new' => $pair['new'] ?? null];
                                                }
                                            }
                                        }
                                        $actionBadgeClass = $spotActionBadgeMap[$history->action] ?? 'status-inactive';
                                        $zoneMap = $territoryNames ?? [];
                                        $formatAuditVal = static function (string $field, mixed $val) use ($statusLabels, $zoneMap): string {
                                            if ($val === null || $val === '') return '-';
                                            if ($field === 'status') return $statusLabels[(string) $val] ?? (string) $val;
                                            if ($field === 'territory_id') return $zoneMap[(string) $val] ?? 'Zona lainnya';
                                            if (($field === 'latitude' || $field === 'longitude') && is_numeric($val)) {
                                                return number_format((float) $val, 5, '.', '');
                                            }
                                            return is_scalar($val) ? (string) $val : json_encode($val);
                                        };
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="audit-time">{{ $history->created_at?->format('d M Y') ?? '-' }}</div>
                                            <div class="audit-sub" style="font-variant-numeric: tabular-nums;">{{ $history->created_at?->format('H:i') }} WIB</div>
                                        </td>
                                        <td>
                                            <span class="status-label {{ $actionBadgeClass }}">{{ $spotActionLabels[$history->action] ?? $history->action }}</span>
                                        </td>
                                        <td>
                                            @php
                                                $spotCodeFallback = $rawChanges['new']['code'] ?? $rawChanges['old']['code'] ?? '-';
                                                $spotNameFallback = $rawChanges['new']['name'] ?? $rawChanges['old']['name'] ?? '-';
                                            @endphp
                                            <div class="spot-code">{{ $history->spot?->code ?? $spotCodeFallback }}</div>
                                            <div class="audit-sub" style="color: var(--text-secondary);">{{ $history->spot?->name ?? $spotNameFallback }}</div>
                                        </td>
                                        <td>
                                            <div class="audit-diff-list">
                                                @if($history->action === 'QR_REGENERATED')
                                                    <span style="color: var(--text-secondary);">Token QR diganti (token lama dicabut).</span>
                                                @elseif(!empty($diffEntries))
                                                    @foreach($diffEntries as $entry)
                                                        <div class="audit-diff-row">
                                                            <span class="audit-diff-key">{{ $fieldLabels[$entry['field']] }}:</span>
                                                            @if($entry['old'] !== null && $entry['old'] !== '')
                                                                <span class="audit-diff-old">{{ $formatAuditVal($entry['field'], $entry['old']) }}</span>
                                                                <span class="audit-diff-arrow" aria-hidden="true">&rarr;</span>
                                                            @endif
                                                            <span class="audit-diff-new">{{ $formatAuditVal($entry['field'], $entry['new']) }}</span>
                                                        </div>
                                                    @endforeach
                                                @else
                                                    <span style="color: var(--text-muted);">-</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <div class="clamp-2" style="font-size: 12.5px; color: var(--text-secondary);" title="{{ $history->reason ?: '' }}">{{ $history->reason ?: '-' }}</div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="empty-state">
                                                @if($hasSpotHistoryFilters)
                                                    <div class="empty-state-title">Tidak ada riwayat yang cocok.</div>
                                                    <p class="empty-state-desc">Ubah atau atur ulang filter untuk melihat catatan perubahan spot lainnya.</p>
                                                    <div style="margin-top: 14px;">
                                                        <a href="/admin/feeding?{{ http_build_query($resetSpotHistoryQuery) }}" class="btn btn-neutral btn-sm">Reset Filter</a>
                                                    </div>
                                                @else
                                                    <div class="empty-state-title">Belum ada riwayat perubahan lokasi.</div>
                                                    <p class="empty-state-desc">Setiap penambahan, pembaruan, atau penggantian QR spot akan tercatat otomatis di sini.</p>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @include('feeding-spot::filament.partials.pagination', [
                        'paginator' => $spotHistoryPaginator,
                        'itemLabel' => 'riwayat spot',
                    ])
                </div>
                @endif

                @if($canReview)
                <div class="panel audit-panel">
                    <div class="panel-header audit-panel-head">
                        <h2 class="panel-title">Riwayat Keputusan Review (Read-only)</h2>
                        <div class="audit-panel-meta">
                            <span class="badge badge-neutral">{{ $reviewHistoryPaginator->total() }} catatan</span>
                        </div>
                    </div>
                    <form method="GET" action="/admin/feeding" class="audit-filter-bar">
                        <input type="hidden" name="tab" value="audit">
                        @foreach($resetReviewHistoryQuery as $qk => $qv)
                            @if($qk !== 'tab')
                                <input type="hidden" name="{{ $qk }}" value="{{ $qv }}">
                            @endif
                        @endforeach
                        <div class="audit-filter-grid">
                            <div class="audit-field">
                                <label for="review_volunteer">Cari relawan</label>
                                <input id="review_volunteer" type="search" name="review_volunteer" class="input-control" placeholder="Nama relawan..." value="{{ $rFilters['volunteer_search'] ?? '' }}">
                            </div>
                            <div class="audit-field">
                                <label for="review_decision">Keputusan</label>
                                <select id="review_decision" name="review_decision" class="select-control">
                                    <option value="">Semua Keputusan</option>
                                    <option value="VERIFIED" {{ ($rFilters['decision'] ?? '') === 'VERIFIED' ? 'selected' : '' }}>Disetujui</option>
                                    <option value="REJECTED" {{ ($rFilters['decision'] ?? '') === 'REJECTED' ? 'selected' : '' }}>Ditolak</option>
                                </select>
                            </div>
                            <div class="audit-field">
                                <label for="review_spot_id">Spot</label>
                                <select id="review_spot_id" name="review_spot_id" class="select-control">
                                    <option value="">Semua Spot</option>
                                    @foreach(($filterSpots ?? []) as $fs)
                                        <option value="{{ $fs->id }}" {{ ($rFilters['spot_id'] ?? '') === $fs->id ? 'selected' : '' }}>{{ $fs->code }} - {{ $fs->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="audit-field">
                                <label for="review_date_from">Dari tanggal</label>
                                <input id="review_date_from" type="date" name="review_date_from" class="input-control" value="{{ $rFilters['date_from'] ?? '' }}">
                            </div>
                            <div class="audit-field">
                                <label for="review_date_to">Sampai tanggal</label>
                                <input id="review_date_to" type="date" name="review_date_to" class="input-control" value="{{ $rFilters['date_to'] ?? '' }}">
                            </div>
                            <div class="audit-filter-actions">
                                <button type="submit" class="btn btn-primary">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="11" cy="11" r="8"/>
                                        <path d="m21 21-4.3-4.3"/>
                                    </svg>
                                    Cari
                                </button>
                                @if($hasReviewHistoryFilters)
                                    <a href="/admin/feeding?{{ http_build_query($resetReviewHistoryQuery) }}" class="btn btn-neutral">Reset</a>
                                @endif
                            </div>
                        </div>
                    </form>
                    <div class="table-scroll">
                        <table class="data-table audit-table">
                            <thead>
                                <tr>
                                    <th style="width: 195px;">Referensi &amp; Waktu</th>
                                    <th style="width: 220px;">Spot &amp; Relawan</th>
                                    <th style="width: 215px;">Keputusan &amp; Poin</th>
                                    <th>Reviewer &amp; Catatan</th>
                                    <th style="width: 118px;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($reviewHistory as $review)
                                    @php
                                        $rwStatus = strtoupper((string) ($review->activity?->reward_status ?? ''));
                                        $awardedPts = (int) ($review->activity?->points_awarded ?? 0);
                                        $rwLabel = $auditRewardLabels[$rwStatus] ?? ($rwStatus !== '' ? ucwords(strtolower(str_replace('_', ' ', $rwStatus))) : '-');
                                        if ($review->decision === 'VERIFIED' && $awardedPts > 0) {
                                            $rwLabel .= ' (+' . $awardedPts . ' poin)';
                                        }
                                        $rowFlags = is_array($review->activity?->flags) ? $review->activity->flags : [];
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="spot-code">{{ $review->activity?->feeding_record_ref ?? '-' }}</div>
                                            <div class="audit-sub" style="font-variant-numeric: tabular-nums;">{{ $review->created_at?->format('d M Y, H:i') }} WIB</div>
                                        </td>
                                        <td>
                                            <div class="audit-primary">{{ $review->activity?->spot?->name ?? '-' }}</div>
                                            <div class="audit-sub">{{ $review->activity?->user?->name ?? 'Relawan' }}</div>
                                        </td>
                                        <td>
                                            <div>
                                                @if($review->decision === 'REJECTED')
                                                    <span class="status-label status-rejected">Ditolak</span>
                                                @else
                                                    <span class="status-label status-active">Disetujui</span>
                                                @endif
                                            </div>
                                            <div class="audit-reward-line">{{ $rwLabel }}</div>
                                            @if(!empty($rowFlags))
                                                <div class="audit-flags">
                                                    @foreach($rowFlags as $fl)
                                                        @php
                                                            $flKey = (string) $fl;
                                                            $flClass = in_array($flKey, $auditRiskFlags, true)
                                                                ? 'is-risk'
                                                                : ($flKey === 'USER_APPEAL' ? 'is-appeal' : '');
                                                        @endphp
                                                        <span class="audit-flag-tag {{ $flClass }}">{{ $auditFlagLabels[$flKey] ?? ucwords(strtolower(str_replace('_', ' ', $flKey))) }}</span>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="audit-primary">{{ $review->reviewer?->name ?? '-' }}</div>
                                            <div class="clamp-2 audit-sub" style="color: var(--text-secondary); font-size: 12.5px;" title="{{ $review->reason ?: '' }}">{{ $review->reason ?: '-' }}</div>
                                        </td>
                                        <td>
                                            @if($review->activity_id)
                                                <a href="/admin/feeding/reviews/{{ $review->activity_id }}?from=audit" class="btn btn-neutral btn-sm">Lihat Detail</a>
                                            @else
                                                <span style="color: var(--text-muted);">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="empty-state">
                                                @if($hasReviewHistoryFilters)
                                                    <div class="empty-state-title">Tidak ada keputusan review yang cocok.</div>
                                                    <p class="empty-state-desc">Ubah atau atur ulang filter untuk melihat riwayat keputusan lainnya.</p>
                                                    <div style="margin-top: 14px;">
                                                        <a href="/admin/feeding?{{ http_build_query($resetReviewHistoryQuery) }}" class="btn btn-neutral btn-sm">Reset Filter</a>
                                                    </div>
                                                @else
                                                    <div class="empty-state-title">Belum ada keputusan review.</div>
                                                    <p class="empty-state-desc">Pengajuan yang disetujui atau ditolak dari Antrean Review akan muncul di sini.</p>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @include('feeding-spot::filament.partials.pagination', [
                        'paginator' => $reviewHistoryPaginator,
                        'itemLabel' => 'riwayat review',
                    ])
                </div>
                @endif
            </section>

            <!-- ================= TAB 4: PENGATURAN FEEDING_SETTINGS (WARM SLATE THEME) ================= -->
            @if($canManageSpots)
            <section id="tabSection-settings" class="tab-section {{ $activeTab === 'settings' ? 'active' : '' }}">
                <section class="bento-hero bento-hero--settings">
                    <svg class="bento-hero-watermark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                    </svg>
                    <div class="bento-hero-left">
                        <h1 class="bento-hero-title">Pengaturan Feeding Spot</h1>
                        <p class="bento-hero-sub">Atur parameter operasional feeding spot yang langsung berlaku dan tercatat di audit log.</p>
                    </div>
                </section>

                <div class="panel">
                    <div class="panel-header">
                        <h2 class="panel-title">Pengaturan Parameter Feeding Spot</h2>
                    </div>
                    <form method="POST" action="/admin/feeding/settings" id="feedingSettingsForm" class="panel-body">
                        @csrf
                        <div class="form-grid">
                            @foreach(($settings ?? []) as $settingKey => $meta)
                                <div class="setting-card">
                                    <label class="form-label" for="setting_{{ $settingKey }}">{{ $meta['label'] }}</label>
                                    <input
                                        type="number"
                                        id="setting_{{ $settingKey }}"
                                        name="{{ $settingKey }}"
                                        class="input-control"
                                        value="{{ $meta['value'] }}"
                                        min="{{ $meta['min'] }}"
                                        max="{{ $meta['max'] }}"
                                        step="{{ $meta['step'] }}"
                                        required
                                    >
                                    <span class="field-hint">{{ $meta['description'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div style="margin-top: 20px; display: flex; justify-content: flex-end;">
                            <button type="submit" class="btn btn-primary" id="settingsSubmitBtn">Simpan Pengaturan</button>
                        </div>
                    </form>
                </div>
            </section>
            @endif
        </main>
    </div>

    <!-- ================= MODAL 1: TAMBAH / EDIT FEEDING SPOT ================= -->
    <div class="modal-backdrop" id="spotModal" role="dialog" aria-modal="true" aria-labelledby="spotModalTitle">
        <div class="modal-box">
            <div class="modal-header">
                <h3 id="spotModalTitle">Tambah Feeding Spot</h3>
                <button type="button" class="btn-icon-close" onclick="closeSpotModal()" title="Tutup" aria-label="Tutup">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18"/>
                        <path d="m6 6 12 12"/>
                    </svg>
                </button>
            </div>

            <form method="POST" action="/admin/feeding/spots" id="spotForm" enctype="multipart/form-data" class="modal-form-flex" onsubmit="return handleSpotFormSubmit(event);">
                @csrf
                <input type="hidden" id="inputLat" name="latitude" value="-6.9731000" required>
                <input type="hidden" id="inputLng" name="longitude" value="107.6300000" required>
                <input type="hidden" id="inputTerritoryCode" name="territory_code" value="GKU">
                <input type="hidden" id="inputRemovePhoto" name="remove_photo" value="0">

                <div class="modal-body">
                    <div class="alert alert-danger" id="modalValidationBanner" style="display: none; margin-bottom: 14px;">
                        <span id="modalValidationText">Mohon lengkapi kolom wajib dan pilih titik di dalam area kampus.</span>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="inputCode">Kode Spot (Otomatis)</label>
                            <input type="text" id="inputCode" name="code" class="input-control" placeholder="Otomatis dibuat sistem (mis. SPOT-GKU-01)" readonly style="cursor: not-allowed; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 600;" maxlength="64">
                            <span class="field-hint">Kode unik dibuat otomatis saat spot disimpan.</span>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="inputStatus">Status *</label>
                            <select id="inputStatus" name="status" class="select-control" onchange="handleStatusReasonRequirement()">
                                <option value="ACTIVE">Aktif</option>
                                <option value="TEMPORARILY_UNAVAILABLE">Sementara Tutup</option>
                                <option value="INACTIVE">Nonaktif</option>
                            </select>
                        </div>

                        <div class="form-group full">
                            <label class="form-label" for="inputName">Nama Lokasi Spot *</label>
                            <input type="text" id="inputName" name="name" class="input-control" placeholder="Otomatis terisi saat klik peta atau ketik manual" required maxlength="255" oninput="markNameAsManual()">
                        </div>

                        <div class="form-group full">
                            <input type="hidden" name="cats_submitted" value="1">
                            <div class="multi-cat-box" id="inputCatId">
                                <div class="multi-cat-header">
                                    <label class="form-label" for="multiCatSearchInput" style="margin: 0;">Kucing Terkait di Spot Ini (Bisa Pilih Lebih dari 1)</label>
                                    <span class="multi-cat-count" id="multiCatCountBadge">0 kucing dipilih</span>
                                </div>
                                <div class="spot-cats-chips" id="multiCatSelectedChips" style="display: none;"></div>
                                <input type="text" id="multiCatSearchInput" class="input-control multi-cat-search" placeholder="Cari nama atau kode kucing (mis. Oyen atau CAT001)..." oninput="filterModalCatOptions(this.value)">
                                <div class="multi-cat-list" id="multiCatCheckboxList">
                                    @foreach($availableCats as $cat)
                                        <label class="multi-cat-option" data-cat-search="{{ strtolower($cat->name . ' ' . $cat->unique_code) }}">
                                            <input
                                                type="checkbox"
                                                name="cat_ids[]"
                                                value="{{ $cat->id }}"
                                                data-cat-name="{{ $cat->name }}"
                                                data-cat-code="{{ $cat->unique_code }}"
                                                data-cat-photo="{{ $cat->photo_url ?? '' }}"
                                                onchange="syncModalMultiCatUi()"
                                            >
                                            @if(!empty($cat->photo_url))
                                                <img src="{{ $cat->photo_url }}" alt="{{ $cat->name }}" class="cat-chip-avatar">
                                            @else
                                                <span class="cat-chip-initial">{{ strtoupper(substr((string) $cat->name, 0, 1)) }}</span>
                                            @endif
                                            <span style="min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                <strong>{{ $cat->name }}</strong>
                                                <span style="font-size: 11px; color: var(--text-muted);">({{ $cat->unique_code }})</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <div class="form-group full" id="statusReasonGroup" style="display: none;">
                            <label class="form-label" for="inputStatusReason">Alasan Status *</label>
                            <input type="text" id="inputStatusReason" name="status_reason" class="input-control" placeholder="Tuliskan alasan penutupan sementara atau penonaktifan" maxlength="500">
                        </div>

                        <div class="form-group full">
                            <label class="form-label" for="inputDescription">Deskripsi Singkat</label>
                            <input type="text" id="inputDescription" name="description" class="input-control" placeholder="Patokan posisi tempat makan (opsional)" maxlength="1000">
                        </div>

                        <!-- SPOT PHOTO UPLOAD -->
                        <div class="form-group full">
                            <label class="form-label" for="inputSpotPhoto">Foto Dokumentasi Lokasi Spot (Opsional)</label>
                            <input
                                type="file"
                                id="inputSpotPhoto"
                                name="photo"
                                accept="image/jpeg,image/png,image/webp"
                                style="display: none;"
                                onchange="handleSpotPhotoChange(this)"
                            >
                            <div id="spotPhotoUploadCard" class="upload-dropcard">
                                <div id="spotPhotoEmptyState" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                                    <div>
                                        <div style="font-size: 13px; font-weight: 600; color: var(--text-primary);">Unggah foto lokasi feeding spot</div>
                                        <div style="font-size: 11.5px; color: var(--text-muted);">Format JPG, PNG, atau WEBP &bull; Maksimal 5 MB</div>
                                    </div>
                                    <button type="button" class="btn btn-neutral btn-sm" id="btnChooseSpotPhoto" onclick="triggerSpotPhotoPicker()">
                                        Pilih Foto
                                    </button>
                                </div>

                                <div id="spotPhotoPreviewBox" style="display: none; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <img id="spotPhotoPreviewImg" src="" alt="Preview Foto Spot" style="width: 68px; height: 68px; border-radius: 10px; object-fit: cover; border: 1px solid var(--border);">
                                        <div>
                                            <div id="spotPhotoFileName" style="font-size: 13px; font-weight: 600; color: var(--text-primary);">Foto terpilih</div>
                                            <div id="spotPhotoFileSize" style="font-size: 11.5px; color: var(--text-muted);">Siap disimpan</div>
                                        </div>
                                    </div>
                                    <div class="row-actions">
                                        <button type="button" class="btn btn-edit btn-sm" id="btnReplaceSpotPhoto" onclick="triggerSpotPhotoPicker()">
                                            Ganti
                                        </button>
                                        <button type="button" class="btn btn-danger btn-sm" id="btnRemoveSpotPhoto" onclick="clearSpotPhotoSelection()">
                                            Hapus
                                        </button>
                                    </div>
                                </div>

                                <div id="spotPhotoErrorText" style="display: none; color: var(--danger); font-size: 12px; font-weight: 500; margin-top: 8px;"></div>
                            </div>
                        </div>

                        <!-- MAP PICKER -->
                        <div class="form-group full">
                            <div style="display: flex; align-items: center; justify-content: space-between;">
                                <label class="form-label">Pilih Titik Lokasi pada Peta *</label>
                                <button type="button" class="btn-icon-only" id="btnCenterMap" onclick="resetMapToCampusCenter()" title="Pusatkan Peta" aria-label="Pusatkan Peta">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <line x1="2" x2="5" y1="12" y2="12"/>
                                        <line x1="19" x2="22" y1="12" y2="12"/>
                                        <line x1="12" x2="12" y1="2" y2="5"/>
                                        <line x1="12" x2="12" y1="19" y2="22"/>
                                        <circle cx="12" cy="12" r="7"/>
                                        <circle cx="12" cy="12" r="2.5"/>
                                    </svg>
                                </button>
                            </div>
                            <div id="spotPickerMap"></div>
                            <div class="map-info-bar">
                                <span id="polygonCheckLabel" style="color: var(--text-secondary);">Klik pada area kampus untuk memilih lokasi.</span>
                                <span class="area-identified-tag" id="mapAreaBadge">Area Gedung Kuliah Umum (GKU)</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-neutral" onclick="closeSpotModal()">Batal</button>
                    <button type="submit" class="btn btn-primary" id="spotSubmitBtn">
                        <span id="spotSubmitBtnText">Tambah Feeding Spot</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL 2: DETAIL SPOT (UX HEURISTIC — BREATHABLE SPEC GRID) ================= -->
    <div class="modal-backdrop" id="detailModal" role="dialog" aria-modal="true" aria-labelledby="detailModalTitle">
        <div class="modal-box modal-md">
            <div class="modal-header">
                <h3 id="detailModalTitle">Detail Spot</h3>
                <button type="button" class="btn-icon-close" onclick="closeDetailSpotModal()" title="Tutup" aria-label="Tutup">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 6 6 18"/>
                        <path d="m6 6 12 12"/>
                    </svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="detail-stack">
                    <div id="detailSpotPhotoContainer" style="display: none;">
                        <img id="detailSpotPhotoImg" src="" alt="Foto Dokumentasi Spot" class="detail-spot-photo">
                    </div>

                    <div class="detail-spot-head">
                        <div>
                            <div id="detailSpotName" style="font-size: 18px; font-weight: 800; color: var(--text-primary); letter-spacing: -0.02em;"></div>
                            <div id="detailSpotCode" class="mono-code" style="color: var(--text-muted); margin-top: 2px;"></div>
                        </div>
                        <span id="detailSpotStatusPill" class="status-label status-active"></span>
                    </div>

                    <div class="detail-section">
                        <div class="detail-section-title">Informasi Lokasi &amp; Kucing</div>
                        <div class="spec-grid" id="detailSpotGrid"></div>
                    </div>

                    <div class="detail-section" id="detailSpotDescWrap" style="display: none;">
                        <div class="detail-section-title">Deskripsi &amp; Patokan</div>
                        <div class="note-callout" id="detailSpotDesc"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer" style="justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn btn-neutral btn-sm" onclick="closeDetailSpotModal()">Tutup</button>
                <button type="button" class="btn btn-neutral btn-sm" id="detailPreviewQrBtn" onclick="openQrFromDetailSpot()">Pratinjau QR</button>
                <a href="#" id="detailPrintQrBtn" download class="btn btn-primary btn-sm">Unduh PDF</a>
            </div>
        </div>
    </div>

    <!-- MODAL PRATINJAU POSTER QR SPOT -->
    <div class="modal-backdrop" id="spotQrModal" role="dialog" aria-modal="true" aria-labelledby="spotQrModalTitle">
        <div class="modal-box modal-spot-qr">
            <div class="modal-header">
                <h2 class="modal-title" id="spotQrModalTitle">Poster QR Feeding Spot</h2>
                <button type="button" class="btn-icon-close" onclick="closeSpotQrModal()" aria-label="Tutup">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>
            <div class="modal-body" style="background: #F4EDE4; padding: 20px;">
                <div class="spot-poster-preview">
                    <div class="spot-poster-head">
                        <div class="spot-poster-brand">
                            <div class="spot-poster-logo">
                                <img src="/api/v1/feeding/assets/logo.jpg" alt="Logo Meowtopia">
                            </div>
                            <div>
                                <div class="spot-poster-title">MEOWTOPIA</div>
                                <div class="spot-poster-sub">TITIK PAKAN RESMI KAMPUS</div>
                            </div>
                        </div>
                    </div>
                    <div class="spot-poster-body">
                        <div>
                            <div class="spot-poster-name" id="spotQrName">-</div>
                            <div class="spot-poster-loc" id="spotQrLocation">Area Kampus</div>
                            <div class="spot-poster-divider"></div>
                            <div class="spot-poster-steps-title">Cara Memberi Pakan</div>
                            <ol class="spot-poster-steps">
                                <li>
                                    <span class="spot-poster-num">1</span>
                                    <div>
                                        <div class="spot-poster-step-t">Buka aplikasi Meowtopia</div>
                                        <div class="spot-poster-step-d">Pilih menu Pindai QR di halaman utama.</div>
                                    </div>
                                </li>
                                <li>
                                    <span class="spot-poster-num">2</span>
                                    <div>
                                        <div class="spot-poster-step-t">Pindai QR di samping</div>
                                        <div class="spot-poster-step-d">Atau ketik kode manual di bawah.</div>
                                    </div>
                                </li>
                                <li>
                                    <span class="spot-poster-num">3</span>
                                    <div>
                                        <div class="spot-poster-step-t">Beri makan &amp; foto buktinya</div>
                                        <div class="spot-poster-step-d">Ambil foto pakan langsung dari kamera aplikasi.</div>
                                    </div>
                                </li>
                                <li>
                                    <span class="spot-poster-num">4</span>
                                    <div>
                                        <div class="spot-poster-step-t">Dapatkan poin &amp; tukar hadiah</div>
                                        <div class="spot-poster-step-d">Kumpulkan poin untuk ditukar berbagai hadiah menarik.</div>
                                    </div>
                                </li>
                            </ol>
                            <div class="spot-poster-manual">
                                <div class="spot-poster-manual-label">Kode Manual Spot</div>
                                <div class="spot-poster-manual-val" id="spotQrManualCode">-</div>
                            </div>
                        </div>
                        <div class="spot-poster-qr-col">
                            <div class="spot-poster-scan-label">PINDAI DI SINI</div>
                            <div class="spot-poster-qr-frame">
                                <span class="vf vf-tl"></span>
                                <span class="vf vf-tr"></span>
                                <span class="vf vf-bl"></span>
                                <span class="vf vf-br"></span>
                                <div class="spot-poster-qr-slot" id="spotQrSvgSlot"></div>
                            </div>
                            <div class="spot-poster-qr-cap">Arahkan kamera aplikasi Meowtopia</div>
                            <div class="spot-poster-stores">
                                <span class="store-badge-chip">
                                    <svg width="18" height="20" viewBox="0 0 25 27" aria-hidden="true">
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
                                    <svg width="17" height="20" viewBox="0 0 20 22" fill="#111827" aria-hidden="true">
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
                </div>
            </div>
            <div class="modal-footer" style="justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                <a href="#" id="spotQrDownloadPng" download class="btn btn-neutral btn-sm">Unduh QR (PNG)</a>
                <a href="#" id="spotQrPrintSheet" target="_blank" class="btn btn-neutral btn-sm">Halaman Cetak</a>
                <a href="#" id="spotQrDownloadPdf" download class="btn btn-primary btn-sm">Unduh PDF</a>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script>
        const TELKOM_POLYGON = @json($telkomBoundary);
        const CAMPUS_CENTER = [-6.9731000, 107.6300000];
        const EXISTING_SPOT_CODES = @json($existingSpotCodes ?? []);
        const EXISTING_MAP_SPOTS = @json($mapSpots ?? []);

        function computeNextSequentialSpotCode(prefix) {
            const cleanPrefix = String(prefix || 'SPOT-TELU').trim().toUpperCase().replace(/-$/, '');
            const regex = new RegExp('^' + cleanPrefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '-(\\d+)$', 'i');
            let maxSeq = 0;
            const existingSet = new Set(EXISTING_SPOT_CODES.map((c) => String(c).toUpperCase()));

            for (const code of existingSet) {
                const match = code.match(regex);
                if (match) {
                    const num = parseInt(match[1], 10);
                    if (num > maxSeq) maxSeq = num;
                }
            }

            let nextSeq = maxSeq + 1;
            while (true) {
                const candidate = `${cleanPrefix}-${String(nextSeq).padStart(2, '0')}`;
                if (!existingSet.has(candidate)) {
                    return candidate;
                }
                nextSeq++;
            }
        }

        // Referensi Resmi 38 Lokasi Denah Kampus Telkom University (Area Gedung TULT, Area Asrama Putri, dll.)
        const RAW_CAMPUS_LOCATIONS = @json($campusLocations ?? []);
        const TELKOM_CAMPUS_AREAS = RAW_CAMPUS_LOCATIONS.map((loc) => ({
            number: loc.number,
            name: loc.name,
            shortName: loc.short_name || loc.name,
            codePrefix: loc.code_prefix,
            territoryCode: loc.territory_code,
            lat: Number(loc.lat),
            lng: Number(loc.lng)
        }));

        function identifyCampusArea(lat, lng, spotCode = '') {
            if (spotCode) {
                const upperCode = String(spotCode).trim().toUpperCase();
                for (const area of TELKOM_CAMPUS_AREAS) {
                    const prefix = String(area.codePrefix).toUpperCase();
                    const altPrefix = prefix.replace(/^SPOT-/, 'FS-');
                    if (upperCode.startsWith(prefix + '-') || upperCode.startsWith(altPrefix + '-')) {
                        return area;
                    }
                }
            }

            let bestMatch = null;
            let minDistance = Infinity;

            for (const area of TELKOM_CAMPUS_AREAS) {
                const dLat = lat - area.lat;
                const dLng = lng - area.lng;
                const dist = Math.sqrt(dLat * dLat + dLng * dLng);
                if (dist < minDistance) {
                    minDistance = dist;
                    bestMatch = area;
                }
            }

            if (bestMatch) {
                return bestMatch;
            }

            return {
                number: 0,
                name: 'Area Kampus Telkom University',
                shortName: 'Kampus Telkom University',
                codePrefix: 'SPOT-TELU',
                territoryCode: 'GKU'
            };
        }

        // ================= ZERO-RELOAD LIVE SEARCH & CUSTOM DROPDOWN =================
        let spotSearchAbort = null;

        function buildSpotUrl() {
            const form = document.getElementById('spotFilterForm');
            const params = new URLSearchParams();
            const fd = new FormData(form);
            fd.forEach(function (val, key) {
                const trimmed = String(val || '').trim();
                if (trimmed !== '') params.set(key, trimmed);
            });
            if (!params.has('tab')) params.set('tab', 'spots');
            return '/admin/feeding?' + params.toString();
        }

        async function refreshSpotsTableInPlace() {
            const url = buildSpotUrl();
            const wrap = document.getElementById('spotSearchWrap');
            if (spotSearchAbort) spotSearchAbort.abort();
            spotSearchAbort = new AbortController();
            if (wrap) wrap.classList.add('is-searching');

            try {
                const res = await fetch(url, {
                    signal: spotSearchAbort.signal,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextTable = doc.getElementById('spotTableRegion');
                const nextReset = doc.getElementById('spotResetSlot');
                if (nextTable) document.getElementById('spotTableRegion').innerHTML = nextTable.innerHTML;
                if (nextReset) document.getElementById('spotResetSlot').innerHTML = nextReset.innerHTML;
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
                    const form = dd.closest('form');
                    if (form) form.submit();
                });
            });
        });

        document.addEventListener('click', closeAllDropdowns);

        (function initSpotLiveSearch() {
            const form = document.getElementById('spotFilterForm');
            const searchInput = document.getElementById('spotSearchInput');
            if (!searchInput || !form) return;
            let timer = null;
            searchInput.addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(function () {
                    refreshSpotsTableInPlace();
                }, 320);
            });
            form.addEventListener('submit', function (e) {
                if (document.activeElement === searchInput) {
                    e.preventDefault();
                    clearTimeout(timer);
                    refreshSpotsTableInPlace();
                }
            });
        })();

        // ================= SETTINGS SUBMIT LOADING =================
        (function initSettingsFormLoading() {
            const form = document.getElementById('feedingSettingsForm');
            const btn = document.getElementById('settingsSubmitBtn');
            if (!form || !btn) return;
            form.addEventListener('submit', function () {
                if (!form.checkValidity()) return;
                btn.disabled = true;
                btn.innerHTML = '<span class="btn-spinner"></span> Menyimpan...';
            });
        })();

        // ================= MULTI-CAT MODAL HANDLERS =================
        function setModalSelectedCatIds(ids) {
            const selectedSet = new Set((ids || []).map((x) => String(x)));
            document.querySelectorAll('#multiCatCheckboxList input[type="checkbox"]').forEach(function (cb) {
                cb.checked = selectedSet.has(String(cb.value));
            });
            const searchEl = document.getElementById('multiCatSearchInput');
            if (searchEl) {
                searchEl.value = '';
                filterModalCatOptions('');
            }
            syncModalMultiCatUi();
        }

        function filterModalCatOptions(query) {
            const q = String(query || '').trim().toLowerCase();
            document.querySelectorAll('#multiCatCheckboxList .multi-cat-option').forEach(function (label) {
                const hay = label.dataset.catSearch || '';
                label.style.display = (!q || hay.includes(q)) ? 'flex' : 'none';
            });
        }

        function uncheckModalCat(catId) {
            const cb = document.querySelector(`#multiCatCheckboxList input[type="checkbox"][value="${catId}"]`);
            if (cb) {
                cb.checked = false;
                syncModalMultiCatUi();
            }
        }

        function syncModalMultiCatUi() {
            const boxes = document.querySelectorAll('#multiCatCheckboxList input[type="checkbox"]');
            const selected = [];
            boxes.forEach(function (cb) {
                const label = cb.closest('.multi-cat-option');
                if (label) label.classList.toggle('is-checked', cb.checked);
                if (cb.checked) {
                    selected.push({
                        id: cb.value,
                        name: cb.dataset.catName || '',
                        code: cb.dataset.catCode || '',
                        photo: cb.dataset.catPhoto || ''
                    });
                }
            });

            const badge = document.getElementById('multiCatCountBadge');
            if (badge) {
                badge.textContent = `${selected.length} kucing dipilih`;
            }

            const chipsWrap = document.getElementById('multiCatSelectedChips');
            if (chipsWrap) {
                if (selected.length === 0) {
                    chipsWrap.style.display = 'none';
                    chipsWrap.innerHTML = '';
                } else {
                    chipsWrap.style.display = 'flex';
                    chipsWrap.innerHTML = selected.map(function (c) {
                        const avatar = c.photo
                            ? `<img src="${escapeHtml(c.photo)}" alt="${escapeHtml(c.name)}" class="cat-chip-avatar">`
                            : `<span class="cat-chip-initial">${escapeHtml((c.name || 'K').charAt(0).toUpperCase())}</span>`;
                        return `<span class="cat-chip">${avatar}<span>${escapeHtml(c.name)}</span><span class="cat-chip-code">(${escapeHtml(c.code)})</span><button type="button" class="cat-chip-remove" onclick="uncheckModalCat('${escapeHtml(c.id)}')" aria-label="Hapus ${escapeHtml(c.name)}">&times;</button></span>`;
                    }).join('');
                }
            }
        }

        // ================= RAY-CASTING POLYGON CHECK =================
        function isPointInsidePolygon(lat, lng, polygon) {
            let inside = false;
            const n = polygon.length;
            for (let i = 0, j = n - 1; i < n; j = i++) {
                const yi = polygon[i][0], xi = polygon[i][1];
                const yj = polygon[j][0], xj = polygon[j][1];
                const intersect = ((yi > lat) !== (yj > lat))
                    && (lng < (xj - xi) * (lat - yi) / ((yj - yi) || 1e-12) + xi);
                if (intersect) inside = !inside;
            }
            return inside;
        }

        // ================= LEAFLET PICKER MAP =================
        let pickerMap = null;
        let pickerMarker = null;
        let existingSpotsLayer = null;
        let isCreateMode = true;
        let isNameAutoSuggested = true;

        function markNameAsManual() {
            const val = document.getElementById('inputName').value.trim();
            isNameAutoSuggested = (val === '');
        }

        function renderExistingSpotMarkers(excludeSpotId = null) {
            if (!pickerMap || !existingSpotsLayer) return;
            existingSpotsLayer.clearLayers();

            EXISTING_MAP_SPOTS.forEach((spot) => {
                if (excludeSpotId && String(spot.id) === String(excludeSpotId)) {
                    return;
                }
                const lat = Number(spot.latitude);
                const lng = Number(spot.longitude);
                if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

                const status = String(spot.status || 'ACTIVE').toUpperCase();
                let fillColor = '#16A34A';
                let borderColor = '#14532D';
                let statusLabel = 'Aktif';
                if (status === 'TEMPORARILY_UNAVAILABLE' || status === 'MAINTENANCE') {
                    fillColor = '#D97706';
                    borderColor = '#78350F';
                    statusLabel = 'Sementara tutup';
                } else if (status === 'INACTIVE') {
                    fillColor = '#9CA3AF';
                    borderColor = '#4B5563';
                    statusLabel = 'Nonaktif';
                }

                const marker = L.circleMarker([lat, lng], {
                    radius: status === 'INACTIVE' ? 6 : 7,
                    color: borderColor,
                    weight: 2,
                    fillColor: fillColor,
                    fillOpacity: 0.9
                }).addTo(existingSpotsLayer);

                marker.bindTooltip(`${spot.name} (${spot.code}) · ${statusLabel}`, {
                    direction: 'top',
                    offset: [0, -7]
                });
            });
        }

        function ensurePickerMapInitialized() {
            if (pickerMap) {
                setTimeout(() => pickerMap.invalidateSize(), 60);
                return;
            }

            pickerMap = L.map('spotPickerMap', {
                center: CAMPUS_CENTER,
                zoom: 16
            });

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(pickerMap);

            const outerWorld = [
                [-6.940, 107.595],
                [-6.940, 107.665],
                [-7.010, 107.665],
                [-7.010, 107.595]
            ];

            L.polygon([outerWorld, TELKOM_POLYGON], {
                color: 'transparent',
                fillColor: '#1C1917',
                fillOpacity: 0.22,
                interactive: false
            }).addTo(pickerMap);

            L.polygon(TELKOM_POLYGON, {
                color: '#EA580C',
                weight: 2.2,
                fillColor: '#FB923C',
                fillOpacity: 0.06,
                interactive: false
            }).addTo(pickerMap);

            existingSpotsLayer = L.layerGroup().addTo(pickerMap);

            pickerMarker = L.marker(CAMPUS_CENTER, { draggable: true }).addTo(pickerMap);

            pickerMarker.on('dragend', function (e) {
                const pos = e.target.getLatLng();
                selectMapCoordinates(pos.lat, pos.lng, false, true);
            });

            pickerMap.on('click', function (e) {
                selectMapCoordinates(e.latlng.lat, e.latlng.lng, true, true);
            });

            setTimeout(() => pickerMap.invalidateSize(), 100);
        }

        function selectMapCoordinates(lat, lng, moveMarker = true, autoFillFields = false) {
            const latFixed = Number(lat).toFixed(7);
            const lngFixed = Number(lng).toFixed(7);
            document.getElementById('inputLat').value = latFixed;
            document.getElementById('inputLng').value = lngFixed;

            if (moveMarker && pickerMarker) {
                pickerMarker.setLatLng([lat, lng]);
            }

            const inside = isPointInsidePolygon(Number(lat), Number(lng), TELKOM_POLYGON);
            const label = document.getElementById('polygonCheckLabel');
            const areaBadge = document.getElementById('mapAreaBadge');
            const submitBtn = document.getElementById('spotSubmitBtn');
            const banner = document.getElementById('modalValidationBanner');

            if (!inside) {
                label.textContent = 'Titik berada di luar batas wilayah Kampus Telkom University.';
                label.style.color = 'var(--danger)';
                areaBadge.textContent = 'Di Luar Area Kampus';
                areaBadge.style.color = 'var(--danger)';
                submitBtn.disabled = true;
                return;
            }

            const detectedArea = identifyCampusArea(Number(lat), Number(lng));
            label.textContent = `Koordinat dipilih (${latFixed}, ${lngFixed})`;
            label.style.color = 'var(--text-secondary)';
            areaBadge.textContent = detectedArea.number
                ? `${detectedArea.number}. ${detectedArea.name}`
                : detectedArea.name;
            areaBadge.style.color = '#C2410C';
            document.getElementById('inputTerritoryCode').value = detectedArea.territoryCode;
            submitBtn.disabled = false;
            if (banner) banner.style.display = 'none';

            if (autoFillFields && isCreateMode) {
                const nameInput = document.getElementById('inputName');
                if (isNameAutoSuggested || nameInput.value.trim() === '') {
                    nameInput.value = 'Spot Pakan ' + detectedArea.shortName;
                    isNameAutoSuggested = true;
                }
                const codeInput = document.getElementById('inputCode');
                if (codeInput.value.trim() === '' || codeInput.dataset.autoGenerated === '1') {
                    codeInput.value = computeNextSequentialSpotCode(detectedArea.codePrefix);
                    codeInput.dataset.autoGenerated = '1';
                }
            }
        }

        function resetMapToCampusCenter() {
            selectMapCoordinates(CAMPUS_CENTER[0], CAMPUS_CENTER[1], true, isCreateMode);
            if (pickerMap) pickerMap.setView(CAMPUS_CENTER, 16);
        }

        function handleStatusReasonRequirement() {
            const status = document.getElementById('inputStatus').value;
            const reasonGroup = document.getElementById('statusReasonGroup');
            const reasonInput = document.getElementById('inputStatusReason');

            if (status === 'TEMPORARILY_UNAVAILABLE' || status === 'INACTIVE') {
                reasonGroup.style.display = 'flex';
                reasonInput.required = (status === 'TEMPORARILY_UNAVAILABLE');
            } else {
                reasonGroup.style.display = 'none';
                reasonInput.required = false;
            }
        }

        let currentSpotPhotoObjectUrl = null;
        let hasPhotoValidationError = false;

        function triggerSpotPhotoPicker() {
            const fileInput = document.getElementById('inputSpotPhoto');
            if (fileInput) fileInput.click();
        }

        function revokeSpotPhotoObjectUrl() {
            if (currentSpotPhotoObjectUrl) {
                URL.revokeObjectURL(currentSpotPhotoObjectUrl);
                currentSpotPhotoObjectUrl = null;
            }
        }

        function handleSpotPhotoChange(fileInput) {
            const errEl = document.getElementById('spotPhotoErrorText');
            const emptyState = document.getElementById('spotPhotoEmptyState');
            const previewBox = document.getElementById('spotPhotoPreviewBox');
            const previewImg = document.getElementById('spotPhotoPreviewImg');
            const nameEl = document.getElementById('spotPhotoFileName');
            const sizeEl = document.getElementById('spotPhotoFileSize');
            const removeFlag = document.getElementById('inputRemovePhoto');

            errEl.style.display = 'none';
            errEl.textContent = '';
            hasPhotoValidationError = false;

            if (!fileInput.files || fileInput.files.length === 0) return;

            const file = fileInput.files[0];
            const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            const allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

            if (!allowedTypes.includes(file.type) && !allowedExts.includes(ext)) {
                fileInput.value = '';
                hasPhotoValidationError = true;
                errEl.textContent = 'Format file tidak didukung. Pilih foto berformat JPG, PNG, atau WEBP.';
                errEl.style.display = 'block';
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                fileInput.value = '';
                hasPhotoValidationError = true;
                errEl.textContent = 'Ukuran file melebihi batas maksimal 5 MB. Pilih foto dengan ukuran lebih kecil.';
                errEl.style.display = 'block';
                return;
            }

            revokeSpotPhotoObjectUrl();
            currentSpotPhotoObjectUrl = URL.createObjectURL(file);
            previewImg.src = currentSpotPhotoObjectUrl;
            nameEl.textContent = file.name;
            sizeEl.textContent = `${(file.size / 1024).toFixed(1)} KB • Siap diunggah`;
            if (removeFlag) removeFlag.value = '0';

            emptyState.style.display = 'none';
            previewBox.style.display = 'flex';
        }

        function clearSpotPhotoSelection() {
            const fileInput = document.getElementById('inputSpotPhoto');
            const emptyState = document.getElementById('spotPhotoEmptyState');
            const previewBox = document.getElementById('spotPhotoPreviewBox');
            const previewImg = document.getElementById('spotPhotoPreviewImg');
            const errEl = document.getElementById('spotPhotoErrorText');
            const removeFlag = document.getElementById('inputRemovePhoto');

            if (fileInput) fileInput.value = '';
            revokeSpotPhotoObjectUrl();
            previewImg.src = '';
            errEl.style.display = 'none';
            errEl.textContent = '';
            hasPhotoValidationError = false;

            if (removeFlag) removeFlag.value = isCreateMode ? '0' : '1';
            previewBox.style.display = 'none';
            emptyState.style.display = 'flex';
        }

        function handleSpotFormSubmit(e) {
            const name = document.getElementById('inputName').value.trim();
            const status = document.getElementById('inputStatus').value;
            const reason = document.getElementById('inputStatusReason').value.trim();
            const lat = parseFloat(document.getElementById('inputLat').value);
            const lng = parseFloat(document.getElementById('inputLng').value);
            const banner = document.getElementById('modalValidationBanner');
            const bannerText = document.getElementById('modalValidationText');
            const fileInput = document.getElementById('inputSpotPhoto');

            if (hasPhotoValidationError) {
                e.preventDefault();
                bannerText.textContent = 'Perbaiki pilihan foto spot sebelum menyimpan.';
                banner.style.display = 'flex';
                return false;
            }

            if (!name || isNaN(lat) || isNaN(lng)) {
                e.preventDefault();
                bannerText.textContent = 'Nama lokasi dan titik peta wajib diisi.';
                banner.style.display = 'flex';
                return false;
            }

            if (status === 'TEMPORARILY_UNAVAILABLE' && !reason) {
                e.preventDefault();
                bannerText.textContent = 'Alasan status wajib diisi ketika status Sementara Tutup.';
                banner.style.display = 'flex';
                document.getElementById('inputStatusReason').focus();
                return false;
            }

            if (!isPointInsidePolygon(lat, lng, TELKOM_POLYGON)) {
                e.preventDefault();
                bannerText.textContent = 'Titik lokasi berada di luar wilayah Kampus Telkom University.';
                banner.style.display = 'flex';
                return false;
            }

            banner.style.display = 'none';
            const submitBtn = document.getElementById('spotSubmitBtn');
            const submitText = document.getElementById('spotSubmitBtnText');
            submitBtn.disabled = true;
            const hasUploadingFile = fileInput && fileInput.files && fileInput.files.length > 0;
            submitText.innerHTML = '<span class="btn-spinner"></span> ' + (hasUploadingFile ? 'Mengunggah & Menyimpan...' : 'Menyimpan...');
            return true;
        }

        function openCreateSpotModal() {
            isCreateMode = true;
            isNameAutoSuggested = true;
            document.getElementById('spotModalTitle').textContent = 'Tambah Feeding Spot';
            document.getElementById('spotForm').action = '/admin/feeding/spots';
            document.getElementById('spotSubmitBtnText').textContent = 'Tambah Feeding Spot';
            document.getElementById('spotSubmitBtn').disabled = false;
            document.getElementById('modalValidationBanner').style.display = 'none';

            const codeInput = document.getElementById('inputCode');
            codeInput.value = '';
            codeInput.dataset.autoGenerated = '1';
            codeInput.oninput = function () { codeInput.dataset.autoGenerated = '0'; };

            document.getElementById('inputName').value = '';
            document.getElementById('inputDescription').value = '';
            document.getElementById('inputStatus').value = 'ACTIVE';
            document.getElementById('inputStatusReason').value = '';
            setModalSelectedCatIds([]);
            clearSpotPhotoSelection();
            document.getElementById('inputRemovePhoto').value = '0';
            handleStatusReasonRequirement();

            document.getElementById('spotModal').classList.add('open');
            document.body.style.overflow = 'hidden';
            ensurePickerMapInitialized();
            renderExistingSpotMarkers(null);
            resetMapToCampusCenter();
        }

        function openEditSpotModal(spot) {
            isCreateMode = false;
            isNameAutoSuggested = false;
            document.getElementById('spotModalTitle').textContent = `Edit Spot: ${spot.code}`;
            document.getElementById('spotForm').action = `/admin/feeding/spots/${spot.id}/update`;
            document.getElementById('spotSubmitBtnText').textContent = 'Simpan Perubahan';
            document.getElementById('spotSubmitBtn').disabled = false;
            document.getElementById('modalValidationBanner').style.display = 'none';

            const codeInput = document.getElementById('inputCode');
            codeInput.value = spot.code || '';
            codeInput.dataset.autoGenerated = '0';

            document.getElementById('inputName').value = spot.name || '';
            document.getElementById('inputDescription').value = spot.description || '';
            document.getElementById('inputStatus').value = spot.status || 'ACTIVE';
            document.getElementById('inputStatusReason').value = spot.status_reason || '';
            setModalSelectedCatIds((spot.cats || []).map((c) => c.id));
            clearSpotPhotoSelection();
            document.getElementById('inputRemovePhoto').value = '0';

            if (spot.image_url) {
                document.getElementById('spotPhotoPreviewImg').src = spot.image_url;
                document.getElementById('spotPhotoFileName').textContent = 'Foto dokumentasi spot tersimpan';
                document.getElementById('spotPhotoFileSize').textContent = 'Klik Ganti untuk memperbarui atau Hapus';
                document.getElementById('spotPhotoEmptyState').style.display = 'none';
                document.getElementById('spotPhotoPreviewBox').style.display = 'flex';
            }
            handleStatusReasonRequirement();

            document.getElementById('spotModal').classList.add('open');
            document.body.style.overflow = 'hidden';
            ensurePickerMapInitialized();
            renderExistingSpotMarkers(spot.id);

            const lat = parseFloat(spot.latitude) || CAMPUS_CENTER[0];
            const lng = parseFloat(spot.longitude) || CAMPUS_CENTER[1];
            selectMapCoordinates(lat, lng, true, false);
            if (pickerMap) {
                setTimeout(() => pickerMap.setView([lat, lng], 17), 80);
            }
        }

        function closeSpotModal() {
            document.getElementById('spotModal').classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        let currentDetailSpotObj = null;

        function openDetailSpotModal(spot) {
            currentDetailSpotObj = spot;
            document.getElementById('detailModalTitle').textContent = 'Detail Feeding Spot';
            document.getElementById('detailSpotName').textContent = spot.name || '-';
            document.getElementById('detailSpotCode').textContent = spot.code || '-';
            document.getElementById('detailPrintQrBtn').href = `/admin/feeding/spots/${spot.id}/qr-download?format=pdf`;

            const pill = document.getElementById('detailSpotStatusPill');
            if (spot.status === 'ACTIVE') {
                pill.textContent = 'Aktif';
                pill.className = 'status-label status-active';
            } else if (spot.status === 'TEMPORARILY_UNAVAILABLE') {
                pill.textContent = 'Sementara Tutup';
                pill.className = 'status-label status-temp';
            } else {
                pill.textContent = 'Nonaktif';
                pill.className = 'status-label status-inactive';
            }

            const photoContainer = document.getElementById('detailSpotPhotoContainer');
            const photoImg = document.getElementById('detailSpotPhotoImg');
            if (spot.image_url) {
                photoImg.src = spot.image_url;
                photoContainer.style.display = 'block';
            } else {
                photoImg.src = '';
                photoContainer.style.display = 'none';
            }

            const areaInfo = identifyCampusArea(parseFloat(spot.latitude), parseFloat(spot.longitude), spot.code);
            const resolvedAreaName = spot.location_name || areaInfo.name;
            const linkedCats = Array.isArray(spot.cats) ? spot.cats : [];
            const catsHtml = linkedCats.length > 0
                ? `<div class="detail-cats-wrap">${linkedCats.map((c) => {
                    const av = c.photo_url
                        ? `<img src="${escapeHtml(c.photo_url)}" alt="${escapeHtml(c.name)}" class="cat-chip-avatar">`
                        : `<span class="cat-chip-initial">${escapeHtml((c.name || 'K').charAt(0).toUpperCase())}</span>`;
                    return `<span class="cat-chip">${av}<span>${escapeHtml(c.name)}</span><span class="cat-chip-code">(${escapeHtml(c.unique_code)})</span></span>`;
                }).join('')}</div>`
                : 'Belum ada kucing terkait';

            const gridEl = document.getElementById('detailSpotGrid');
            let gridHtml = `
                <div class="spec-item"><span class="spec-label">Area Kampus</span><span class="spec-value">${escapeHtml(resolvedAreaName)}</span></div>
                <div class="spec-item"><span class="spec-label">Jumlah Kucing</span><span class="spec-value">${linkedCats.length} kucing</span></div>
                <div class="spec-item span-full"><span class="spec-label">Kucing Terkait</span><span class="spec-value">${catsHtml}</span></div>
                <div class="spec-item span-full"><span class="spec-label">Koordinat Lokasi</span><span class="spec-value mono-code">${escapeHtml(spot.latitude)}, ${escapeHtml(spot.longitude)}</span></div>
            `;
            if (spot.status_reason) {
                gridHtml += `<div class="spec-item span-full"><span class="spec-label">Alasan Status</span><span class="spec-value">${escapeHtml(spot.status_reason)}</span></div>`;
            }
            gridEl.innerHTML = gridHtml;

            const descWrap = document.getElementById('detailSpotDescWrap');
            const descEl = document.getElementById('detailSpotDesc');
            if (spot.description) {
                descEl.textContent = spot.description;
                descWrap.style.display = 'block';
            } else {
                descEl.textContent = '';
                descWrap.style.display = 'none';
            }

            document.getElementById('detailModal').classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        function closeDetailSpotModal() {
            document.getElementById('detailModal').classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }

        function openQrFromDetailSpot() {
            if (!currentDetailSpotObj) return;
            const spot = currentDetailSpotObj;
            closeDetailSpotModal();
            openSpotQrModal(spot);
        }

        function openSpotQrModal(spot) {
            if (!spot || !spot.id) return;
            const svgTpl = document.getElementById('spot-qr-svg-' + spot.id);
            const metaEl = document.getElementById('spot-qr-meta-' + spot.id);
            const areaInfo = identifyCampusArea(parseFloat(spot.latitude), parseFloat(spot.longitude), spot.code);
            const rawLoc = (metaEl && metaEl.dataset.location) || spot.location_name || areaInfo.name || '';
            const cleanLoc = String(rawLoc).replace(/\s*[-·|]\s*Telkom University.*$/i, '').trim();
            const rawNameStr = String(spot.name || '-').trim();
            const spotNameStr = /^Spot Pakan(?!\s+Kucing\b)\s+/i.test(rawNameStr)
                ? rawNameStr.replace(/^Spot Pakan\s+/i, 'Spot Pakan Kucing ')
                : rawNameStr;
            const showLoc = cleanLoc !== ''
                && cleanLoc.toLowerCase() !== 'telkom university'
                && cleanLoc.toLowerCase() !== 'area kampus'
                && !spotNameStr.toLowerCase().includes(cleanLoc.toLowerCase());

            document.getElementById('spotQrModalTitle').textContent = 'Poster QR — ' + (spot.name || spot.code);
            document.getElementById('spotQrName').textContent = spotNameStr;
            const locEl = document.getElementById('spotQrLocation');
            locEl.textContent = showLoc ? cleanLoc : '';
            locEl.style.display = showLoc ? 'block' : 'none';
            document.getElementById('spotQrManualCode').textContent = spot.code || '-';
            document.getElementById('spotQrSvgSlot').innerHTML = svgTpl
                ? svgTpl.innerHTML
                : `<img src="/admin/feeding/spots/${encodeURIComponent(spot.id)}/qr-download?format=png" alt="QR Spot" style="width:214px;height:214px;display:block;">`;

            document.getElementById('spotQrDownloadPng').href = `/admin/feeding/spots/${spot.id}/qr-download?format=png`;
            document.getElementById('spotQrPrintSheet').href = `/admin/feeding/spots/${spot.id}/qr-sheet`;
            document.getElementById('spotQrDownloadPdf').href = `/admin/feeding/spots/${spot.id}/qr-download?format=pdf`;

            document.getElementById('spotQrModal').classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        function closeSpotQrModal() {
            document.getElementById('spotQrModal').classList.remove('open');
            if (!document.querySelector('.modal-backdrop.open')) {
                document.body.style.overflow = '';
            }
        }

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeAllDropdowns();
                closeSpotModal();
                closeDetailSpotModal();
                closeSpotQrModal();
            }
        });

        document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
            backdrop.addEventListener('click', function (e) {
                if (e.target === backdrop) {
                    closeSpotModal();
                    closeDetailSpotModal();
                    closeSpotQrModal();
                }
            });
        });
    </script>
</body>
</html>
