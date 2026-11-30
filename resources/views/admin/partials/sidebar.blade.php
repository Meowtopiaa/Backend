@php
    $navUser = auth()->user();
    $navCanCats = $navUser && ($navUser->can('cat.edit') || $navUser->can('cat.curate'));
    $navCanSpots = $navUser && $navUser->can('spot.manage');
    $navCanReviews = $navUser && $navUser->can('feeding.review');
    $activeKey = $activeNav ?? '';

    $navUserName = $navUser?->name ?? 'Administrator';
    $navUserInitial = strtoupper(mb_substr($navUserName, 0, 1));
@endphp

<script>
    (function () {
        if (window.innerWidth > 1024 && localStorage.getItem('meowtopia_sidebar_collapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
        }
    })();
</script>

<div class="sidebar-mobile-backdrop" id="sidebarMobileBackdrop" onclick="closeMobileSidebar()"></div>

<aside class="sidebar" id="appSidebar" aria-label="Navigasi Admin Meowtopia">
    <div class="sidebar-brand" data-tooltip="MEOWTOPIA — Admin Portal">
        <img src="/api/v1/feeding/assets/logo.jpg" alt="Meowtopia" class="sidebar-logo">
        <div class="sidebar-brand-text">
            <div class="sidebar-brand-title">MEOWTOPIA</div>
            <div class="sidebar-brand-sub">Admin Portal</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        @if($navCanCats)
            <div class="nav-section-label">Master Data</div>
            <a
                href="/admin/cats"
                class="nav-item {{ $activeKey === 'cats' ? 'active' : '' }}"
                @if($activeKey === 'cats') aria-current="page" @endif
                data-tooltip="Katalog Kucing"
                aria-label="Katalog Kucing"
            >
                <span class="nav-item-label">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="4" r="2"/>
                        <circle cx="18" cy="8" r="2"/>
                        <circle cx="20" cy="16" r="2"/>
                        <path d="M9 10a5 5 0 0 1 5 5v3.5a3.5 3.5 0 0 1-6.84 1.045Q6.52 17.48 4.46 16.84A3.5 3.5 0 0 1 5.5 10Z"/>
                    </svg>
                    <span class="nav-item-text">Katalog Kucing</span>
                </span>
            </a>
        @endif

        @if($navCanSpots || $navCanReviews)
            <div class="nav-section-label">Operasional Spot</div>

            @if($navCanSpots)
                <a
                    href="/admin/feeding?tab=spots"
                    class="nav-item {{ $activeKey === 'spots' ? 'active' : '' }}"
                    @if($activeKey === 'spots') aria-current="page" @endif
                    data-tooltip="Lokasi Feeding Spot"
                    aria-label="Lokasi Feeding Spot"
                >
                    <span class="nav-item-label">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                            <circle cx="12" cy="10" r="3"/>
                        </svg>
                        <span class="nav-item-text">Lokasi Feeding Spot</span>
                    </span>
                </a>
            @endif

            @if($navCanReviews)
                <a
                    href="/admin/feeding?tab=reviews"
                    class="nav-item {{ $activeKey === 'reviews' ? 'active' : '' }}"
                    @if($activeKey === 'reviews') aria-current="page" @endif
                    data-tooltip="Antrean Review"
                    aria-label="Antrean Review"
                >
                    <span class="nav-item-label">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect width="8" height="4" x="8" y="2" rx="1" ry="1"/>
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
                            <path d="m9 14 2 2 4-4"/>
                        </svg>
                        <span class="nav-item-text">Antrean Review</span>
                    </span>
                </a>
            @endif

            <a
                href="/admin/feeding?tab=audit"
                class="nav-item {{ $activeKey === 'audit' ? 'active' : '' }}"
                @if($activeKey === 'audit') aria-current="page" @endif
                data-tooltip="Riwayat Spot & Review"
                aria-label="Riwayat Spot dan Review"
            >
                <span class="nav-item-label">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
                        <path d="M3 3v5h5"/>
                        <path d="M12 7v5l4 2"/>
                    </svg>
                    <span class="nav-item-text">Riwayat Spot &amp; Review</span>
                </span>
            </a>

            @if($navCanSpots)
                <a
                    href="/admin/feeding?tab=settings"
                    class="nav-item {{ $activeKey === 'settings' ? 'active' : '' }}"
                    @if($activeKey === 'settings') aria-current="page" @endif
                    data-tooltip="Pengaturan"
                    aria-label="Pengaturan"
                >
                    <span class="nav-item-label">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="3"/>
                            <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>
                        </svg>
                        <span class="nav-item-text">Pengaturan</span>
                    </span>
                </a>
            @endif
        @endif
    </nav>

    <div class="sidebar-footer">
        <div class="sidebar-user" title="{{ $navUserName }}">
            <span class="sidebar-user-avatar">{{ $navUserInitial }}</span>
            <div class="sidebar-user-info">
                <div class="sidebar-user-name">{{ $navUserName }}</div>
                <div class="sidebar-user-role">Administrator</div>
            </div>
        </div>
        <form method="POST" action="/admin/feeding/logout">
            @csrf
            <button type="submit" class="sidebar-logout-btn" title="Keluar" aria-label="Keluar">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                    <polyline points="16 17 21 12 16 7"/>
                    <line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                <span class="logout-text">Keluar</span>
            </button>
        </form>
    </div>
</aside>

<button type="button" class="sidebar-edge-toggle" id="sidebarToggleBtn" onclick="toggleSidebar()" title="Kecilkan Sidebar" aria-label="Toggle Sidebar">&lt;</button>

<script>
    function syncSidebarToggleSymbol() {
        const btn = document.getElementById('sidebarToggleBtn');
        const sidebar = document.getElementById('appSidebar');
        if (!btn || !sidebar) return;

        if (window.innerWidth <= 1024) {
            const isOpen = sidebar.classList.contains('mobile-open');
            btn.innerHTML = isOpen ? '&lt;' : '&gt;';
            btn.title = isOpen ? 'Tutup Sidebar' : 'Buka Sidebar';
        } else {
            const isCollapsed = document.body.classList.contains('sidebar-collapsed');
            btn.innerHTML = isCollapsed ? '&gt;' : '&lt;';
            btn.title = isCollapsed ? 'Perluas Sidebar' : 'Kecilkan Sidebar';
        }
    }

    function closeMobileSidebar() {
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarMobileBackdrop');
        if (sidebar) sidebar.classList.remove('mobile-open');
        if (backdrop) backdrop.classList.remove('open');
        syncSidebarToggleSymbol();
    }

    function toggleSidebar() {
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarMobileBackdrop');
        if (window.innerWidth <= 1024) {
            const isOpen = sidebar.classList.toggle('mobile-open');
            if (backdrop) backdrop.classList.toggle('open', isOpen);
        } else {
            const isCollapsed = document.body.classList.toggle('sidebar-collapsed');
            localStorage.setItem('meowtopia_sidebar_collapsed', isCollapsed ? '1' : '0');
        }
        syncSidebarToggleSymbol();
        if (typeof pickerMap !== 'undefined' && pickerMap) {
            setTimeout(function () { pickerMap.invalidateSize(); }, 260);
        }
    }

    syncSidebarToggleSymbol();
    window.addEventListener('resize', syncSidebarToggleSymbol);
</script>
