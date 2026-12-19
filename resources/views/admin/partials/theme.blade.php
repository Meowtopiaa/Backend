<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@600;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        /* Unified Warm Meowtopia Canvas & Surfaces */
        --bg-page: #F6F2EC;
        --surface: #FFFFFF;
        --surface-subtle: #FAF7F2;
        --surface-warm: #FFF7ED;
        --border: #EAE2D7;
        --border-strong: #D8CCB9;

        /* Warm Espresso Typography */
        --text-primary: #1C1917;
        --text-secondary: #57534E;
        --text-muted: #78716C;

        /* Unified Warm Floating Bento Sidebar (Subtle Soft Orange Tint) */
        --sidebar-bg: linear-gradient(180deg, #FFFDFB 0%, #FFF7EE 55%, #FFEDD8 100%);
        --sidebar-border: #F3DEC5;
        --sidebar-hover: rgba(234, 88, 12, 0.09);
        --sidebar-text: #44403C;
        --sidebar-text-muted: #8C7A6B;
        --sidebar-active-bg: #EA580C;
        --sidebar-w: 252px;
        --sidebar-collapsed-w: 76px;
        --sidebar-gap: 14px;

        /* Brand & Functional Accents */
        --primary: #EA580C;
        --primary-hover: #C2410C;
        --primary-soft: #FFF3E6;
        --primary-border: #FED7AA;

        --edit: #1D4ED8;
        --edit-bg: #EFF6FF;
        --edit-border: #BFDBFE;
        --success: #15803D;
        --success-hover: #166534;
        --success-bg: #ECFDF5;
        --success-border: #A7F3D0;
        --warning: #B45309;
        --warning-bg: #FFFBEB;
        --warning-border: #FDE68A;
        --danger: #DC2626;
        --danger-hover: #B91C1C;
        --danger-bg: #FEF2F2;
        --danger-border: #FECACA;

        --radius-bento: 20px;
        --shadow-bento: 0 4px 20px rgba(28, 25, 23, 0.045);
        --shadow-sidebar: 0 12px 32px rgba(154, 52, 18, 0.08);
    }

    * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        background: var(--bg-page);
        color: var(--text-primary);
        font-size: 14px;
        line-height: 1.5;
        min-height: 100vh;
        display: flex;
        -webkit-font-smoothing: antialiased;
    }

    /* ================= UNIFIED FLOATING WARM BENTO SIDEBAR ================= */
    .sidebar {
        width: var(--sidebar-w);
        background: var(--sidebar-bg);
        color: var(--text-primary);
        border: 1px solid var(--sidebar-border);
        display: flex;
        flex-direction: column;
        position: fixed;
        top: var(--sidebar-gap);
        left: var(--sidebar-gap);
        bottom: var(--sidebar-gap);
        z-index: 60;
        border-radius: 22px;
        box-shadow: var(--shadow-sidebar);
        overflow: visible;
        transition: width 0.24s cubic-bezier(0.4, 0, 0.2, 1), transform 0.24s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .sidebar-edge-toggle {
        position: fixed;
        top: 34px;
        left: calc(var(--sidebar-w) + var(--sidebar-gap) - 12px);
        z-index: 65;
        width: 26px;
        height: 26px;
        background: #FFFFFF;
        color: var(--primary-hover);
        border: 1px solid var(--sidebar-border);
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        font-size: 12px;
        font-weight: 700;
        line-height: 1;
        box-shadow: 0 3px 10px rgba(154, 52, 18, 0.12);
        transition: left 0.24s cubic-bezier(0.4, 0, 0.2, 1), background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
        user-select: none;
    }

    .sidebar-edge-toggle:hover {
        background: var(--primary);
        color: #FFFFFF;
        border-color: var(--primary);
    }

    .sidebar-mobile-backdrop {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(28, 25, 23, 0.36);
        backdrop-filter: blur(2px);
        z-index: 55;
    }

    .sidebar-mobile-backdrop.open {
        display: block;
    }

    .sidebar-brand {
        position: relative;
        padding: 18px 18px 16px;
        border-bottom: 1px solid var(--sidebar-border);
        background: linear-gradient(135deg, rgba(249, 115, 22, 0.13) 0%, rgba(255, 237, 213, 0.55) 100%);
        border-radius: 21px 21px 0 0;
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 76px;
    }

    .sidebar-logo {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        object-fit: cover;
        flex-shrink: 0;
        background: #FFFFFF;
        border: 1.5px solid rgba(234, 88, 12, 0.28);
        box-shadow: 0 4px 12px rgba(234, 88, 12, 0.16);
        transition: border-radius 0.24s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.24s ease;
    }

    .sidebar-brand-text {
        display: flex;
        flex-direction: column;
        min-width: 0;
        overflow: hidden;
        white-space: nowrap;
    }

    .sidebar-brand-title {
        font-size: 15px;
        font-weight: 800;
        letter-spacing: 0.03em;
        color: var(--text-primary);
        line-height: 1.2;
    }

    .sidebar-brand-sub {
        font-size: 11.5px;
        color: var(--sidebar-text-muted);
        font-weight: 600;
        margin-top: 2px;
    }

    .sidebar-nav {
        padding: 12px 12px;
        display: flex;
        flex-direction: column;
        gap: 4px;
        flex: 1;
        overflow-y: auto;
        overflow-x: visible;
    }

    .nav-section-label {
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        color: var(--sidebar-text-muted);
        padding: 10px 12px 4px;
        white-space: nowrap;
        overflow: hidden;
    }

    .nav-section-label:first-child {
        padding-top: 4px;
    }

    .nav-item {
        position: relative;
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        min-height: 42px;
        padding: 9px 13px;
        border: 1px solid transparent;
        border-radius: 12px;
        background: transparent;
        color: var(--sidebar-text);
        font-family: inherit;
        font-size: 13.5px;
        font-weight: 500;
        text-decoration: none;
        cursor: pointer;
        text-align: left;
        transition: background 0.16s ease, color 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .nav-item:hover {
        background: var(--sidebar-hover);
        color: var(--primary-hover);
    }

    .nav-item.active {
        background: var(--sidebar-active-bg);
        color: #FFFFFF;
        font-weight: 600;
        box-shadow: 0 6px 16px rgba(234, 88, 12, 0.26);
    }

    .nav-item-label {
        display: flex;
        align-items: center;
        gap: 11px;
        min-width: 0;
        overflow: hidden;
        white-space: nowrap;
    }

    .nav-icon {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
        stroke: currentColor;
        opacity: 0.86;
    }

    .nav-item.active .nav-icon {
        opacity: 1;
    }

    /* ================= MASTER MENU ACCORDION (MODULAR SIDEBAR) ================= */
    .nav-group {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .nav-group-trigger {
        justify-content: space-between;
    }

    .nav-group-trigger.has-active {
        background: var(--primary-soft);
        color: var(--primary-hover);
        font-weight: 600;
    }

    .nav-chevron {
        width: 15px;
        height: 15px;
        flex-shrink: 0;
        stroke: currentColor;
        opacity: 0.6;
        transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.15s ease;
    }

    .nav-group.open > .nav-group-trigger .nav-chevron {
        transform: rotate(180deg);
        opacity: 0.95;
    }

    .nav-sublist {
        display: none;
        flex-direction: column;
        gap: 2px;
        margin: 2px 0 4px 21px;
        padding: 2px 0 2px 10px;
        border-left: 1.5px solid var(--sidebar-border);
    }

    .nav-group.open > .nav-sublist {
        display: flex;
    }

    .nav-subitem {
        min-height: 36px;
        padding: 7px 11px;
        font-size: 13px;
        border-radius: 10px;
    }

    .nav-subitem .nav-icon {
        width: 15px;
        height: 15px;
    }

    .nav-sub-empty {
        padding: 7px 11px;
        font-size: 12px;
        color: var(--sidebar-text-muted);
        font-style: italic;
        user-select: none;
    }

    .sidebar-footer {
        padding: 12px 12px 14px;
        border-top: 1px solid var(--sidebar-border);
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .sidebar-user {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 10px;
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.72);
        border: 1px solid var(--sidebar-border);
        min-width: 0;
    }

    .sidebar-user-avatar {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: var(--primary-soft);
        border: 1px solid var(--primary-border);
        color: var(--primary-hover);
        font-weight: 800;
        font-size: 13px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .sidebar-user-info {
        min-width: 0;
        overflow: hidden;
    }

    .sidebar-user-name {
        font-size: 12.5px;
        font-weight: 600;
        color: var(--text-primary);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .sidebar-user-role {
        font-size: 11px;
        color: var(--sidebar-text-muted);
    }

    .sidebar-logout-btn {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 8px 12px;
        border-radius: 10px;
        border: 1px solid var(--sidebar-border);
        background: rgba(255, 255, 255, 0.82);
        color: var(--text-secondary);
        font-family: inherit;
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
    }

    .sidebar-logout-btn:hover {
        background: var(--danger-bg);
        border-color: var(--danger-border);
        color: var(--danger);
    }

    /* ================= COLLAPSED SIDEBAR + TOOLTIPS ================= */
    @media (min-width: 1025px) {
        body.sidebar-collapsed .sidebar {
            width: var(--sidebar-collapsed-w);
        }

        body.sidebar-collapsed .sidebar-edge-toggle {
            left: calc(var(--sidebar-collapsed-w) + var(--sidebar-gap) - 12px);
        }

        body.sidebar-collapsed .sidebar-brand-text,
        body.sidebar-collapsed .nav-item-text,
        body.sidebar-collapsed .nav-section-label,
        body.sidebar-collapsed .nav-chevron,
        body.sidebar-collapsed .nav-sublist,
        body.sidebar-collapsed .sidebar-user-info,
        body.sidebar-collapsed .logout-text {
            display: none;
        }

        body.sidebar-collapsed .sidebar-brand,
        body.sidebar-collapsed .sidebar-user {
            justify-content: center;
            padding-left: 0;
            padding-right: 0;
        }

        body.sidebar-collapsed .sidebar-logo {
            border-radius: 50%;
            box-shadow: 0 4px 12px rgba(234, 88, 12, 0.22);
        }

        body.sidebar-collapsed .nav-item {
            justify-content: center;
            padding: 10px 0;
        }

        body.sidebar-collapsed .sidebar-nav {
            overflow: visible;
        }

        body.sidebar-collapsed .sidebar .nav-item[data-tooltip]::after,
        body.sidebar-collapsed .sidebar .sidebar-brand[data-tooltip]::after {
            content: attr(data-tooltip);
            position: absolute;
            left: calc(100% + 14px);
            top: 50%;
            transform: translateY(-50%) translateX(-4px);
            background: #1C1917;
            color: #FAF7F2;
            padding: 6px 11px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            box-shadow: 0 10px 24px rgba(28, 25, 23, 0.22);
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            z-index: 120;
            transition: opacity 0.15s ease, transform 0.15s ease, visibility 0.15s ease;
        }

        body.sidebar-collapsed .sidebar .nav-item[data-tooltip]:hover::after,
        body.sidebar-collapsed .sidebar .nav-item[data-tooltip]:focus-visible::after,
        body.sidebar-collapsed .sidebar .sidebar-brand[data-tooltip]:hover::after {
            opacity: 1;
            visibility: visible;
            transform: translateY(-50%) translateX(0);
        }
    }

    /* ================= CENTERED MAIN CONTENT AREA ================= */
    .main-wrapper {
        margin-left: calc(var(--sidebar-w) + (var(--sidebar-gap) * 2));
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        transition: margin-left 0.24s cubic-bezier(0.4, 0, 0.2, 1);
    }

    @media (min-width: 1025px) {
        body.sidebar-collapsed .main-wrapper {
            margin-left: calc(var(--sidebar-collapsed-w) + (var(--sidebar-gap) * 2));
        }
    }

    .page-content {
        max-width: 1200px;
        width: 100%;
        margin: 0 auto;
        padding: 20px 24px 48px;
    }

    /* ================= PER-MENU DISTINCT BENTO HERO BANNERS ================= */
    .bento-hero {
        position: relative;
        overflow: hidden;
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF7ED 58%, #FFEDD5 100%);
        border: 1px solid var(--primary-border);
        border-radius: var(--radius-bento);
        padding: 22px 26px;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        box-shadow: var(--shadow-bento);
    }

    .bento-hero--cats {
        background: linear-gradient(135deg, #FFFFFF 0%, #FFF7ED 56%, #FFEDD5 100%);
        border-color: #FED7AA;
    }
    .bento-hero--cats .bento-hero-watermark { color: #FB923C; }

    .bento-hero--spots {
        background: linear-gradient(135deg, #FFFFFF 0%, #ECFDF5 56%, #D1FAE5 100%);
        border-color: #A7F3D0;
    }
    .bento-hero--spots .bento-hero-watermark { color: #10B981; opacity: 0.12; }

    .bento-hero--reviews {
        background: linear-gradient(135deg, #FFFFFF 0%, #EFF6FF 56%, #DBEAFE 100%);
        border-color: #BFDBFE;
    }
    .bento-hero--reviews .bento-hero-watermark { color: #3B82F6; opacity: 0.11; }

    .bento-hero--audit {
        background: linear-gradient(135deg, #FFFFFF 0%, #F5F3FF 56%, #EDE9FE 100%);
        border-color: #DDD6FE;
    }
    .bento-hero--audit .bento-hero-watermark { color: #8B5CF6; }

    .bento-hero--settings {
        background: linear-gradient(135deg, #FFFFFF 0%, #F5F2EC 56%, #E8E1D6 100%);
        border-color: #D6CBC0;
    }
    .bento-hero--settings .bento-hero-watermark { color: #78716C; }

    .bento-hero-watermark {
        position: absolute;
        right: 20%;
        bottom: -24px;
        width: 142px;
        height: 142px;
        opacity: 0.14;
        pointer-events: none;
        transform: rotate(-12deg);
    }

    .bento-hero-left {
        position: relative;
        z-index: 2;
    }

    .bento-hero-title-row {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .bento-hero-title {
        font-size: 22px;
        font-weight: 800;
        letter-spacing: -0.025em;
        color: var(--text-primary);
        line-height: 1.25;
    }

    .bento-hero-sub {
        font-size: 13.5px;
        color: var(--text-secondary);
        margin-top: 4px;
    }

    .bento-hero-actions {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    /* ================= ALERTS ================= */
    .alert {
        padding: 13px 18px;
        border-radius: 14px;
        border: 1px solid var(--border);
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        font-size: 13.5px;
        font-weight: 500;
        box-shadow: 0 2px 10px rgba(28, 25, 23, 0.04);
    }

    .alert-success { background: var(--success-bg); border-color: var(--success-border); color: var(--success); }
    .alert-danger  { background: var(--danger-bg); border-color: var(--danger-border); color: var(--danger); }

    .alert-close {
        background: none;
        border: none;
        font-size: 19px;
        line-height: 1;
        color: inherit;
        cursor: pointer;
        opacity: 0.7;
        padding: 2px 6px;
    }

    .alert-close:hover { opacity: 1; }

    /* ================= BENTO STAT CARDS ================= */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 18px;
    }

    .stats-grid.stats-grid-4 {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    .stat-item {
        position: relative;
        overflow: hidden;
        border-radius: 18px;
        padding: 16px 18px 18px;
        text-decoration: none;
        color: inherit;
        display: flex;
        flex-direction: column;
        gap: 10px;
        border: 1px solid transparent;
        box-shadow: var(--shadow-bento);
        transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        --card-accent: #EA580C;
        --chip-bg: #FFEDD5;
    }

    .stat-item:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 24px rgba(28, 25, 23, 0.08);
    }

    .stat-item.active {
        box-shadow: 0 0 0 2px var(--card-accent), 0 8px 20px rgba(28, 25, 23, 0.09);
    }

    .stat-card-orange { background: linear-gradient(145deg, #FFFFFF 0%, #FFF3E6 100%); border-color: #FED7AA; --card-accent: #EA580C; --chip-bg: #FFEDD5; }
    .stat-card-teal   { background: linear-gradient(145deg, #FFFFFF 0%, #E6FAF7 100%); border-color: #99F6E4; --card-accent: #0F766E; --chip-bg: #CCFBF1; }
    .stat-card-green  { background: linear-gradient(145deg, #FFFFFF 0%, #E8FBF1 100%); border-color: #A7F3D0; --card-accent: #15803D; --chip-bg: #DCFCE7; }
    .stat-card-amber  { background: linear-gradient(145deg, #FFFFFF 0%, #FFFBEB 100%); border-color: #FDE68A; --card-accent: #B45309; --chip-bg: #FEF3C7; }
    .stat-card-rose   { background: linear-gradient(145deg, #FFFFFF 0%, #FFF0F1 100%); border-color: #FECDD3; --card-accent: #E11D48; --chip-bg: #FFE4E6; }
    .stat-card-blue   { background: linear-gradient(145deg, #FFFFFF 0%, #EAF3FF 100%); border-color: #BFDBFE; --card-accent: #1D4ED8; --chip-bg: #DBEAFE; }
    .stat-card-violet { background: linear-gradient(145deg, #FFFFFF 0%, #F3EEFF 100%); border-color: #DDD6FE; --card-accent: #6D28D9; --chip-bg: #EDE9FE; }
    .stat-card-slate  { background: linear-gradient(145deg, #FFFFFF 0%, #F5F2ED 100%); border-color: #DDD5CA; --card-accent: #57534E; --chip-bg: #EAE3D9; }

    .stat-top {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .stat-icon-chip {
        position: relative;
        z-index: 2;
        width: 36px;
        height: 36px;
        border-radius: 11px;
        background: var(--chip-bg);
        color: var(--card-accent);
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .stat-icon-chip svg { width: 19px; height: 19px; }

    .stat-body { position: relative; z-index: 2; }

    .stat-value {
        font-size: 28px;
        font-weight: 800;
        letter-spacing: -0.03em;
        color: var(--text-primary);
        line-height: 1.1;
        font-variant-numeric: tabular-nums;
        display: block;
    }

    .stat-label {
        font-size: 12.5px;
        font-weight: 600;
        color: var(--text-secondary);
        margin-top: 4px;
        display: block;
    }

    .stat-watermark {
        position: absolute;
        right: -10px;
        bottom: -14px;
        width: 78px;
        height: 78px;
        color: var(--card-accent);
        opacity: 0.22;
        pointer-events: none;
        transform: rotate(-14deg);
        transition: transform 0.2s ease, opacity 0.2s ease;
    }

    .stat-item:hover .stat-watermark {
        opacity: 0.34;
        transform: rotate(-8deg) scale(1.05);
    }

    /* ================= BENTO PANEL & TOOLBAR ================= */
    .panel {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: var(--radius-bento);
        overflow: visible;
        box-shadow: var(--shadow-bento);
    }

    .panel-header {
        padding: 16px 20px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }

    .panel-title {
        font-size: 15px;
        font-weight: 700;
        color: var(--text-primary);
    }

    .panel-body { padding: 20px; }

    .toolbar {
        padding: 15px 20px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }

    .filter-row {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        flex: 1;
    }

    .search-wrap {
        position: relative;
        flex: 1;
        min-width: 200px;
        max-width: 290px;
    }

    .search-icon {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        width: 15px;
        height: 15px;
        color: var(--text-muted);
        pointer-events: none;
    }

    .search-wrap.is-searching .search-icon {
        color: var(--primary);
    }

    .input, .select, .textarea, .input-control, .select-control {
        font-family: inherit;
        font-size: 13px;
        color: var(--text-primary);
        background: var(--surface-subtle);
        border: 1px solid var(--border);
        border-radius: 11px;
        padding: 8px 12px;
        height: 38px;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
    }

    .input-search {
        width: 100%;
        padding-left: 36px;
    }

    .textarea, .textarea-control {
        width: 100%;
        font-family: inherit;
        font-size: 13.5px;
        color: var(--text-primary);
        background: var(--surface-subtle);
        border: 1px solid var(--border);
        border-radius: 11px;
        padding: 10px 12px;
        height: auto;
        min-height: 84px;
        resize: vertical;
        line-height: 1.5;
        transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
    }

    .input:focus, .select:focus, .textarea:focus,
    .input-control:focus, .select-control:focus, .textarea-control:focus {
        outline: none;
        background: var(--surface);
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.12);
    }

    .select, .select-control {
        appearance: none;
        -webkit-appearance: none;
        padding-right: 34px;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2378716C' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 11px center;
        background-size: 15px 15px;
        cursor: pointer;
    }

    /* ================= CUSTOM DROPDOWNS ================= */
    .custom-dd { position: relative; min-width: 156px; }

    .custom-dd-trigger {
        width: 100%;
        height: 38px;
        padding: 0 14px;
        border-radius: 11px;
        border: 1px solid var(--border);
        background: var(--surface-subtle);
        color: var(--text-primary);
        font-family: inherit;
        font-size: 13px;
        font-weight: 500;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        cursor: pointer;
        transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
        white-space: nowrap;
    }

    .custom-dd-trigger:hover { background: var(--surface); border-color: var(--border-strong); }

    .custom-dd.open .custom-dd-trigger {
        background: var(--surface);
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.12);
    }

    .custom-dd.has-value .custom-dd-trigger {
        background: var(--primary-soft);
        border-color: var(--primary-border);
        color: #9A3412;
        font-weight: 600;
    }

    .custom-dd-label { overflow: hidden; text-overflow: ellipsis; max-width: 170px; }

    .custom-dd-chevron {
        width: 15px;
        height: 15px;
        flex-shrink: 0;
        color: var(--text-muted);
        transition: transform 0.18s ease;
    }

    .custom-dd.open .custom-dd-chevron { transform: rotate(180deg); color: var(--primary); }

    .custom-dd-menu {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        min-width: 100%;
        width: max-content;
        max-width: 280px;
        max-height: 260px;
        overflow-y: auto;
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 13px;
        padding: 6px;
        box-shadow: 0 14px 32px rgba(28, 25, 23, 0.12);
        z-index: 90;
        display: none;
    }

    .custom-dd.open .custom-dd-menu { display: block; }

    .custom-dd-option {
        width: 100%;
        border: none;
        background: transparent;
        color: var(--text-primary);
        font-family: inherit;
        font-size: 13px;
        font-weight: 500;
        padding: 8px 11px;
        border-radius: 8px;
        text-align: left;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        cursor: pointer;
        transition: background 0.12s ease;
    }

    .custom-dd-option:hover { background: var(--surface-subtle); }
    .custom-dd-option.selected { background: var(--primary-soft); color: var(--primary); font-weight: 600; }

    /* ================= BUTTONS & COMPACT ICON ACTIONS ================= */
    .btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        height: 38px;
        padding: 0 16px;
        border-radius: 10px;
        border: 1px solid transparent;
        font-family: inherit;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        white-space: nowrap;
        transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.12s ease;
    }

    .btn:disabled { opacity: 0.55; cursor: not-allowed; }
    .btn-sm { height: 32px; padding: 0 12px; font-size: 12px; border-radius: 9px; }

    .btn-primary { background: var(--primary); color: #FFFFFF; box-shadow: 0 4px 12px rgba(234, 88, 12, 0.22); }
    .btn-primary:hover:not(:disabled) { background: var(--primary-hover); }

    .btn-emerald { background: #0F766E; color: #FFFFFF; box-shadow: 0 4px 12px rgba(15, 118, 110, 0.22); }
    .btn-emerald:hover:not(:disabled) { background: #115E59; }

    .btn-neutral { background: var(--surface); color: var(--text-primary); border-color: var(--border-strong); }
    .btn-neutral:hover:not(:disabled) { background: var(--surface-subtle); }

    .btn-edit { background: var(--edit-bg); color: var(--edit); border-color: var(--edit-border); }
    .btn-edit:hover:not(:disabled) { background: #DBEAFE; }

    .btn-success { background: var(--success); color: #FFFFFF; border-color: var(--success); }
    .btn-success:hover:not(:disabled) { background: var(--success-hover); }

    .btn-danger { background: var(--danger-bg); color: var(--danger); border-color: var(--danger-border); }
    .btn-danger:hover:not(:disabled) { background: #FEE2E2; }

    .btn-danger-solid { background: var(--danger); color: #FFFFFF; border-color: var(--danger); }
    .btn-danger-solid:hover:not(:disabled) { background: var(--danger-hover); }

    .actions-cell, .row-actions { display: flex; align-items: center; gap: 6px; flex-wrap: nowrap; }

    .icon-btn {
        width: 34px;
        height: 34px;
        border-radius: 9px;
        border: 1px solid transparent;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        text-decoration: none;
        transition: background 0.14s ease, border-color 0.14s ease, transform 0.12s ease;
    }

    .icon-btn:hover { transform: translateY(-1px); }
    .icon-btn svg { width: 16px; height: 16px; }

    .icon-btn-detail  { background: #F5F2ED; color: #44403C; border-color: #E5DDD2; }
    .icon-btn-detail:hover { background: #EAE3D9; color: #1C1917; }
    .icon-btn-edit    { background: var(--edit-bg); color: var(--edit); border-color: var(--edit-border); }
    .icon-btn-edit:hover { background: #DBEAFE; }
    .icon-btn-qr      { background: var(--primary-soft); color: var(--primary); border-color: var(--primary-border); }
    .icon-btn-qr:hover { background: #FFEDD5; }
    .icon-btn-regen   { background: var(--warning-bg); color: var(--warning); border-color: var(--warning-border); }
    .icon-btn-regen:hover { background: #FEF3C7; }
    .icon-btn-delete  { background: var(--danger-bg); color: var(--danger); border-color: var(--danger-border); }
    .icon-btn-delete:hover { background: #FEE2E2; }
    .icon-btn-restore { background: var(--success-bg); color: var(--success); border-color: var(--success-border); }
    .icon-btn-restore:hover { background: #DCFCE7; }

    .btn-icon-close, .btn-icon-only {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border-radius: 9px;
        border: 1px solid var(--border);
        background: var(--surface);
        color: var(--text-secondary);
        cursor: pointer;
        padding: 0;
        flex-shrink: 0;
        transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
    }

    .btn-icon-close:hover { background: var(--surface-subtle); color: var(--text-primary); border-color: var(--border-strong); }
    .btn-icon-only:hover  { background: var(--primary-soft); color: var(--primary); border-color: var(--primary-border); }

    /* ================= CLEAN SCANNABLE TABLES ================= */
    .table-wrap, .table-scroll {
        width: 100%;
        overflow-x: auto;
        border-radius: 0 0 var(--radius-bento) var(--radius-bento);
    }

    table.data-table, table.clean-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
    }

    table.data-table th, table.clean-table th {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--text-muted);
        background: var(--surface-subtle);
        padding: 12px 18px;
        border-bottom: 1px solid var(--border);
        white-space: nowrap;
    }

    table.data-table td, table.clean-table td {
        padding: 14px 18px;
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
        font-size: 13.5px;
    }

    table.data-table tbody tr:last-child td,
    table.clean-table tbody tr:last-child td { border-bottom: none; }

    table.data-table tbody tr:hover,
    table.clean-table tbody tr:hover { background: #FCF9F5; }

    .mono-code, .spot-code {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12px;
        font-weight: 600;
        color: var(--text-primary);
    }

    /* ================= PILL BADGES ================= */
    .badge-group { display: flex; flex-wrap: wrap; gap: 6px; }

    .badge, .status-label {
        display: inline-flex;
        align-items: center;
        padding: 3px 10px;
        border-radius: 999px;
        font-size: 11.5px;
        font-weight: 600;
        border: 1px solid transparent;
        white-space: nowrap;
    }

    .badge-success, .status-active   { background: var(--success-bg); color: var(--success); border-color: var(--success-border); }
    .badge-warning, .status-temp     { background: var(--warning-bg); color: var(--warning); border-color: var(--warning-border); }
    .badge-danger, .status-rejected  { background: var(--danger-bg); color: var(--danger); border-color: var(--danger-border); }
    .badge-info                      { background: var(--edit-bg); color: var(--edit); border-color: var(--edit-border); }
    .badge-neutral, .status-inactive { background: var(--surface-subtle); color: var(--text-secondary); border-color: var(--border); }

    /* ================= PAGINATION ================= */
    .pagination-bar, .table-footer {
        padding: 14px 20px;
        border-top: 1px solid var(--border);
        background: var(--surface-subtle);
        border-radius: 0 0 var(--radius-bento) var(--radius-bento);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        font-size: 12.5px;
        color: var(--text-muted);
    }

    .pagination-info { font-size: 12.5px; color: var(--text-muted); font-weight: 500; }
    .pagination-links { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }

    .page-btn {
        min-width: 34px;
        height: 34px;
        padding: 0 11px;
        border-radius: 9px;
        border: 1px solid var(--border);
        background: var(--surface);
        color: var(--text-primary);
        font-size: 12.5px;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: background 0.15s ease, border-color 0.15s ease;
    }

    .page-btn:hover:not(.disabled):not(.active) { background: var(--surface-subtle); border-color: var(--border-strong); }
    .page-btn.active { background: var(--primary); color: #FFFFFF; border-color: var(--primary); }
    .page-btn.disabled { opacity: 0.45; pointer-events: none; }

    .empty-state { padding: 52px 24px; text-align: center; color: var(--text-muted); }
    .empty-state-title { font-size: 15px; font-weight: 700; color: var(--text-primary); margin-bottom: 6px; }
    .empty-state-desc { font-size: 13px; color: var(--text-muted); max-width: 360px; margin: 0 auto; }

    /* ================= BENTO MODALS ================= */
    .modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(28, 25, 23, 0.48);
        backdrop-filter: blur(2px);
        z-index: 120;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }

    .modal-backdrop.open { display: flex; }

    .modal-box {
        background: var(--surface);
        border-radius: 20px;
        border: 1px solid var(--border);
        width: 100%;
        max-width: 780px;
        max-height: 90vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 26px 52px rgba(28, 25, 23, 0.22);
    }

    .modal-box.modal-md { max-width: 660px; }
    .modal-box.modal-sm { max-width: 580px; }

    .modal-form, .modal-form-flex {
        display: flex;
        flex-direction: column;
        flex: 1 1 auto;
        min-height: 0;
        overflow: hidden;
    }

    .modal-header {
        padding: 18px 24px;
        border-bottom: 1px solid var(--border);
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-shrink: 0;
    }

    .modal-title, .modal-header h3 { font-size: 16.5px; font-weight: 700; color: var(--text-primary); }

    .modal-body {
        padding: 22px 24px;
        overflow-y: auto;
        flex: 1 1 auto;
        min-height: 0;
        -webkit-overflow-scrolling: touch;
    }

    .modal-footer {
        padding: 14px 24px;
        border-top: 1px solid var(--border);
        background: var(--surface-subtle);
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }

    /* ================= HEURISTIC SPEC DETAIL PRIMITIVES (BREATHABLE, NO TEXT COLLISION) ================= */
    .detail-stack {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .detail-section {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 16px;
        padding: 16px 18px;
    }

    .detail-section-soft {
        background: var(--surface-subtle);
        border: 1px solid var(--border);
        border-radius: 16px;
        padding: 16px 18px;
    }

    .detail-section-title {
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-muted);
        padding-bottom: 10px;
        margin-bottom: 14px;
        border-bottom: 1px solid var(--border);
    }

    .spec-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px 20px;
    }

    .spec-grid.spec-grid-3 {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .spec-item {
        display: flex;
        flex-direction: column;
        gap: 3px;
        min-width: 0;
    }

    .spec-item.span-full {
        grid-column: 1 / -1;
    }

    .spec-label {
        font-size: 11.5px;
        font-weight: 500;
        color: var(--text-muted);
    }

    .spec-value {
        font-size: 13.5px;
        font-weight: 600;
        color: var(--text-primary);
        line-height: 1.45;
        word-break: break-word;
    }

    .note-callout {
        background: var(--surface-subtle);
        border: 1px solid var(--border);
        border-radius: 12px;
        padding: 12px 15px;
        font-size: 13.5px;
        color: var(--text-secondary);
        line-height: 1.65;
    }

    /* ================= FORM SECTIONS ================= */
    .form-section { margin-bottom: 20px; padding-bottom: 18px; border-bottom: 1px solid var(--border); }
    .form-section:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: none; }

    .form-section-title {
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--text-muted);
        margin-bottom: 12px;
    }

    .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 14px; }
    .form-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }

    .field, .form-group { display: flex; flex-direction: column; gap: 5px; }
    .field.span-2, .form-group.full { grid-column: span 2; }
    .field label, .form-label { font-size: 12.5px; font-weight: 600; color: var(--text-secondary); }
    .field-hint { font-size: 11.5px; color: var(--text-muted); }

    /* ================= INLINE SPINNER ================= */
    .btn-spinner {
        width: 14px;
        height: 14px;
        border: 2px solid rgba(255, 255, 255, 0.35);
        border-top-color: #FFFFFF;
        border-radius: 50%;
        animation: meowSpin 0.7s linear infinite;
        display: inline-block;
        flex-shrink: 0;
    }

    @keyframes meowSpin { to { transform: rotate(360deg); } }

    /* ================= RESPONSIVE ================= */
    @media (max-width: 1120px) {
        .stats-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .stats-grid.stats-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 1024px) {
        .sidebar { top: 0; left: 0; bottom: 0; border-radius: 0 22px 22px 0; transform: translateX(-100%); }
        .sidebar.mobile-open { transform: translateX(0); }
        .sidebar-edge-toggle { left: 10px; top: 18px; }
        .sidebar.mobile-open + .sidebar-edge-toggle { left: calc(var(--sidebar-w) - 13px); }
        .main-wrapper { margin-left: 0 !important; }
        .page-content { padding: 18px 16px 36px 24px; }
    }

    @media (max-width: 768px) {
        .stats-grid, .stats-grid.stats-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .form-grid, .form-grid-3, .spec-grid, .spec-grid.spec-grid-3 { grid-template-columns: 1fr; }
        .field.span-2, .form-group.full { grid-column: span 1; }
    }
</style>
