@php
    $navUser = auth()->user();
    $navCanCats = $navUser && ($navUser->can('cat.edit') || $navUser->can('cat.curate'));
    $navCanSpots = $navUser && $navUser->can('spot.manage');
    $navCanReviews = $navUser && $navUser->can('feeding.review');
    $navCanGame = $navUser && $navUser->can('game.config');
    $navCanIncidents = $navUser && $navUser->can('incident.view') && $navUser->can('incident.dispatch');
    $navCanSocial = $navUser && $navUser->can('cat.curate');
    $activeKey = $activeNav ?? '';

    $navUserName = $navUser?->name ?? 'Administrator';
    $navUserInitial = strtoupper(mb_substr($navUserName, 0, 1));

    // Daftar Master Menu per Modul.
    // Setiap tim modul cukup menambahkan item ke array 'items' milik modulnya di sini.
    $feedingItems = [];
    if ($navCanSpots) {
        $feedingItems[] = [
            'key' => 'spots',
            'label' => 'Lokasi Feeding Spot',
            'href' => '/admin/feeding?tab=spots',
            'icon' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
        ];
    }
    if ($navCanReviews) {
        $feedingItems[] = [
            'key' => 'reviews',
            'label' => 'Antrean Review',
            'href' => '/admin/feeding?tab=reviews',
            'icon' => '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="m9 14 2 2 4-4"/>',
        ];
    }
    if ($navCanSpots || $navCanReviews) {
        $feedingItems[] = [
            'key' => 'audit',
            'label' => 'Riwayat Spot & Review',
            'href' => '/admin/feeding?tab=audit',
            'icon' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
        ];
    }
    if ($navCanSpots) {
        $feedingItems[] = [
            'key' => 'settings',
            'label' => 'Pengaturan',
            'href' => '/admin/feeding?tab=settings',
            'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
        ];
    }

    $moduleMenus = [];

    if (!empty($feedingItems)) {
        $moduleMenus[] = [
            'id' => 'feeding',
            'label' => 'Feeding Spot',
            'icon' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
            'items' => $feedingItems,
        ];
    }

    // Slot Master Menu untuk modul-modul lain (isi array 'items' saat halaman modul siap)
    $moduleMenus[] = [
        'id' => 'adoption',
        'label' => 'Adoption',
        'icon' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'items' => [],
    ];

    // CatCare: penanganan insiden kucing (modul IncidentReport, tim Optimind).
    $catCareItems = [];
    if ($navCanIncidents) {
        $catCareItems = [
            [
                'key' => 'incidents-queue',
                'label' => 'Antrean Insiden',
                'href' => '/admin/incidents?tab=queue',
                'icon' => '<path d="M12 2 4 5v6c0 5 3.4 9.7 8 11 4.6-1.3 8-6 8-11V5l-8-3Z"/><path d="M12 8v4"/><path d="M12 16h.01"/>',
            ],
            [
                'key' => 'incidents-caretakers',
                'label' => 'Relawan',
                'href' => '/admin/incidents?tab=caretakers',
                'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
            ],
            [
                'key' => 'incidents-vets',
                'label' => 'Dokter Hewan',
                'href' => '/admin/incidents?tab=vets',
                'icon' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
            ],
            [
                'key' => 'incidents-hotspots',
                'label' => 'Hotspot Insiden',
                'href' => '/admin/incidents?tab=hotspots',
                'icon' => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
            ],
        ];
    }

    $moduleMenus[] = [
        'id' => 'catcare',
        'label' => 'CatCare',
        'icon' => '<path d="M11 2a2 2 0 0 0-2 2v5H4a2 2 0 0 0-2 2v2c0 1.1.9 2 2 2h5v5c0 1.1.9 2 2 2h2a2 2 0 0 0 2-2v-5h5a2 2 0 0 0 2-2v-2a2 2 0 0 0-2-2h-5V4a2 2 0 0 0-2-2h-2Z"/>',
        'items' => $catCareItems,
    ];

    $catHunterItems = [];
    if ($navCanGame) {
        $catHunterItems = [
            [
                'key' => 'cathunter-overview',
                'label' => 'Ringkasan & Zona',
                'href' => '/admin/cat-hunter?tab=overview',
                'icon' => '<circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>',
            ],
            [
                'key' => 'cathunter-encounters',
                'label' => 'Log Pertemuan',
                'href' => '/admin/cat-hunter?tab=encounters',
                'icon' => '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/>',
            ],
            [
                'key' => 'cathunter-dex',
                'label' => 'Nama Kucing & Pemain',
                'href' => '/admin/cat-hunter?tab=dex',
                'icon' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
            ],
        ];
    }

    $moduleMenus[] = [
        'id' => 'cathunter',
        'label' => 'CatHunter',
        'icon' => '<circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/>',
        'items' => $catHunterItems,
    ];

    if ($navCanSocial) {
        $moduleMenus[] = [
            'id' => 'social',
            'key' => 'social',
            'label' => 'Social',
            'href' => '/admin/social',
            'icon' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        ];
    }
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

        @if(!empty($moduleMenus))
            <div class="nav-section-label">Modul</div>

            @foreach($moduleMenus as $group)
                @if(!empty($group['href']))
                    @php
                        $directKey = $group['key'] ?? $group['id'];
                        $isDirectActive = $activeKey === $directKey;
                    @endphp
                    <a
                        href="{{ $group['href'] }}"
                        class="nav-item {{ $isDirectActive ? 'active' : '' }}"
                        @if($isDirectActive) aria-current="page" @endif
                        data-tooltip="{{ $group['label'] }}"
                        aria-label="{{ $group['label'] }}"
                    >
                        <span class="nav-item-label">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                {!! $group['icon'] !!}
                            </svg>
                            <span class="nav-item-text">{{ $group['label'] }}</span>
                        </span>
                    </a>
                @else
                    @php
                        $groupKeys = array_column($group['items'] ?? [], 'key');
                        $groupHasActive = in_array($activeKey, $groupKeys, true);
                    @endphp
                    <div class="nav-group {{ $groupHasActive ? 'open' : '' }}" data-nav-group="{{ $group['id'] }}">
                    <button
                        type="button"
                        class="nav-item nav-group-trigger {{ $groupHasActive ? 'has-active' : '' }}"
                        onclick="toggleNavGroup('{{ $group['id'] }}')"
                        aria-expanded="{{ $groupHasActive ? 'true' : 'false' }}"
                        data-tooltip="{{ $group['label'] }}"
                        aria-label="{{ $group['label'] }}"
                    >
                        <span class="nav-item-label">
                            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                {!! $group['icon'] !!}
                            </svg>
                            <span class="nav-item-text">{{ $group['label'] }}</span>
                        </span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="6 9 12 15 18 9"/>
                        </svg>
                    </button>

                    <div class="nav-sublist">
                        @forelse($group['items'] as $sub)
                            <a
                                href="{{ $sub['href'] }}"
                                class="nav-item nav-subitem {{ $activeKey === $sub['key'] ? 'active' : '' }}"
                                @if($activeKey === $sub['key']) aria-current="page" @endif
                                data-tooltip="{{ $sub['label'] }}"
                                aria-label="{{ $sub['label'] }}"
                            >
                                <span class="nav-item-label">
                                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        {!! $sub['icon'] !!}
                                    </svg>
                                    <span class="nav-item-text">{{ $sub['label'] }}</span>
                                </span>
                            </a>
                        @empty
                            <div class="nav-sub-empty">Belum ada submenu</div>
                        @endforelse
                    </div>
                </div>
                @endif
            @endforeach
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
    function getSavedOpenGroups() {
        try {
            const raw = localStorage.getItem('meowtopia_open_nav_groups');
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    }

    function saveOpenGroups() {
        try {
            const openIds = Array.from(document.querySelectorAll('.nav-group.open'))
                .map(function (el) { return el.getAttribute('data-nav-group'); })
                .filter(Boolean);
            localStorage.setItem('meowtopia_open_nav_groups', JSON.stringify(openIds));
        } catch (_) {}
    }

    function toggleNavGroup(groupId) {
        const groupEl = document.querySelector('.nav-group[data-nav-group="' + groupId + '"]');
        if (!groupEl) return;

        // Jika sidebar sedang collapsed di desktop, perluas dulu lalu pastikan grup terbuka
        if (window.innerWidth > 1024 && document.body.classList.contains('sidebar-collapsed')) {
            document.body.classList.remove('sidebar-collapsed');
            localStorage.setItem('meowtopia_sidebar_collapsed', '0');
            syncSidebarToggleSymbol();
            groupEl.classList.add('open');
        } else {
            groupEl.classList.toggle('open');
        }

        const trigger = groupEl.querySelector('.nav-group-trigger');
        if (trigger) {
            trigger.setAttribute('aria-expanded', groupEl.classList.contains('open') ? 'true' : 'false');
        }
        saveOpenGroups();
    }

    function restoreSavedNavGroups() {
        const saved = getSavedOpenGroups();
        saved.forEach(function (groupId) {
            const el = document.querySelector('.nav-group[data-nav-group="' + groupId + '"]');
            if (el) {
                el.classList.add('open');
                const trigger = el.querySelector('.nav-group-trigger');
                if (trigger) trigger.setAttribute('aria-expanded', 'true');
            }
        });
    }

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

    restoreSavedNavGroups();
    syncSidebarToggleSymbol();
    window.addEventListener('resize', syncSidebarToggleSymbol);
</script>
