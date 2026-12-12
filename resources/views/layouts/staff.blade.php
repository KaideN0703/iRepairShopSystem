<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('color-scheme');
                document.querySelector('meta[name="color-scheme"]').content = saved === 'dark' ? 'dark' : 'light';
                if (localStorage.getItem('sidebar-collapsed') === '1') {
                    document.documentElement.dataset.sidebar = 'collapsed';
                }
            } catch (e) {}
        })();
    </script>
    <title>@yield('title', 'Dashboard') — {{ $shopSettings['shop_name'] ?? 'RepairDesk' }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700&family=Hanken+Grotesk:wght@400;500;600&display=swap">
    @include('partials.skeleton-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="m-0 theme-aware">
@php
    $navUser = auth()->user();
    $staffNav = new \App\Support\StaffNavigation($navUser, request(), [
        'openRepairsCount' => $openRepairsCount ?? 0,
        'myDiagnosesCount' => $myDiagnosesCount ?? 0,
        'assignedRepairsCount' => $assignedRepairsCount ?? 0,
        'awaitingAssignmentNavCount' => $awaitingAssignmentNavCount ?? 0,
        'paymentQueueCount' => $paymentQueueCount ?? 0,
        'lowStockCount' => $lowStockCount ?? 0,
        'unreadNotificationsCount' => $unreadNotificationsCount ?? 0,
        'unreadInquiriesCount' => $unreadInquiriesCount ?? 0,
        'warrantyClaimsNavCount' => $warrantyClaimsNavCount ?? 0,
    ]);
    $navGroups = $staffNav->groups();
    $canRepairsNav = ! $navUser->isCashier() && $navUser->hasModuleAccess('Repairs');
    $canScan = $staffNav->canScan();
    $unreadCount = (int) ($unreadNotificationsCount ?? 0);
    $unreadLabel = $unreadCount > 99 ? '99+' : (string) $unreadCount;
    $showShopSettingsShortcut = $navUser->hasModuleAccess('Settings') && ! $staffNav->hasPage(route('settings.index'));

    $recentKinds = [
        'repairs.show' => ['Repair', 'wrench'],
        'repair-orders.show' => ['Repair order', 'clipboard-list'],
        'invoices.show' => ['Invoice', 'receipt'],
        'warranty.claims.show' => ['Warranty claim', 'shield-check'],
    ];
    $recentKind = collect($recentKinds)->first(fn ($kind, $routeName) => request()->routeIs($routeName));
    $recentTitle = html_entity_decode(trim($__env->yieldContent('recent')), ENT_QUOTES);
    $recentNote = html_entity_decode(trim($__env->yieldContent('recent_note')), ENT_QUOTES);

    $paletteConfig = [
        'searchUrl' => route('search.global'),
        'storageKey' => 'recent-records:'.$navUser->id,
        'pages' => $staffNav->palettePages(),
        'actions' => $staffNav->quickActions(),
        'account' => array_values(array_filter([
            ['label' => 'Account settings', 'icon' => 'user', 'url' => route('account.show'), 'keywords' => 'password profile my account'],
            $showShopSettingsShortcut ? ['label' => 'Shop settings', 'icon' => 'settings', 'url' => route('settings.index'), 'keywords' => 'shop preferences'] : null,
            ['label' => 'Switch light or dark theme', 'icon' => 'moon', 'action' => 'theme', 'keywords' => 'dark mode appearance colour color'],
            ['label' => 'Open customer portal', 'icon' => 'external-link', 'url' => route('portal.track'), 'external' => true, 'keywords' => 'track tracking public'],
            ['label' => 'Sign out', 'icon' => 'log-out', 'action' => 'logout', 'keywords' => 'logout log out'],
        ])),
        'current' => $recentKind && $recentTitle !== '' ? [
            'title' => $recentTitle,
            'subtitle' => $recentKind[0].($recentNote !== '' ? ' · '.$recentNote : ''),
            'icon' => $recentKind[1],
            'url' => request()->url(),
        ] : null,
        'icons' => \App\Support\LucideIcons::only([
            'clock', 'plus', 'scan-barcode', 'package', 'user', 'settings', 'moon', 'external-link', 'log-out',
            'layout-dashboard', 'message-square', 'clipboard-list', 'wrench', 'smartphone', 'history', 'shield-check', 'users',
            'bell', 'wallet', 'receipt', 'user-check', 'hourglass', 'package-check', 'user-round', 'chart-column', 'star',
            'activity', 'truck', 'tag', 'user-cog', 'database', 'file-text',
        ]),
    ];
@endphp
<div class="app-shell" x-data="staffShell" @shell-scan.window="scanOpen = true">
    <a href="#main-content" class="lp-skip-link visually-hidden no-print">Skip to main content</a>

    {{-- DESKTOP SIDEBAR (icon-only when collapsed) --}}
    <aside id="staff-sidebar" class="side no-print" aria-label="Workspace navigation">
        <div class="side-inner">
            <div class="side-head">
                <a href="{{ route('dashboard') }}" class="side-brand" data-tip="RepairDesk dashboard" data-tip-when="collapsed">
                    <img src="{{ asset('assets/logo.jpg') }}" alt="" class="side-logo">
                    <span class="side-brand-text">
                        <span class="hd side-brand-name">RepairDesk</span>
                        @if(!empty($shopSettings['branch_name']))
                            <span class="side-brand-branch">{{ $shopSettings['branch_name'] }}</span>
                        @endif
                    </span>
                    <span class="visually-hidden">RepairDesk dashboard</span>
                </a>
            </div>
            @include('partials.staff-sidebar-nav', ['navIdPrefix' => 'side'])
        </div>
    </aside>

    {{-- MOBILE NAVIGATION SHEET --}}
    <dialog id="staff-nav-sheet" class="nav-sheet no-print" x-modal="navOpen" @close="navOpen = false" closedby="any" aria-label="Workspace navigation">
        <div class="side-head">
            <a href="{{ route('dashboard') }}" class="side-brand">
                <img src="{{ asset('assets/logo.jpg') }}" alt="" class="side-logo">
                <span class="side-brand-text">
                    <span class="hd side-brand-name">RepairDesk</span>
                    @if(!empty($shopSettings['branch_name']))
                        <span class="side-brand-branch">{{ $shopSettings['branch_name'] }}</span>
                    @endif
                </span>
            </a>
            <button type="button" class="ib ml-auto" @click="navOpen = false" aria-label="Close menu">
                <x-icon name="x" />
            </button>
        </div>
        @include('partials.staff-sidebar-nav', ['navIdPrefix' => 'sheet'])
    </dialog>

    {{-- MAIN WORKSPACE --}}
    <div class="flex-1 min-w-0 flex flex-col">
        <header class="topbar no-print">
            <button type="button" class="ib only-desktop"
                    @click="toggleSidebar()"
                    aria-controls="staff-sidebar"
                    :aria-expanded="String(!collapsed)"
                    :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    data-tip="Toggle sidebar">
                <x-icon name="panel-left" />
            </button>
            <button type="button" class="ib only-mobile"
                    @click="navOpen = true"
                    aria-haspopup="dialog"
                    aria-controls="staff-nav-sheet"
                    :aria-expanded="String(navOpen)"
                    aria-label="Open menu">
                <x-icon name="menu" />
            </button>
            <span class="topbar-divider only-desktop" aria-hidden="true"></span>

            <nav aria-label="Breadcrumb" class="crumbs">
                <ol>
                    @unless(request()->routeIs('dashboard'))
                        <li class="crumb-home"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                        <li class="crumb-home" aria-hidden="true"><x-icon name="chevron-right" class="crumb-sep" /></li>
                    @endunless
                    <li class="crumb-current" aria-current="page">@yield('crumb', 'Dashboard')</li>
                </ol>
            </nav>

            <div class="topbar-actions">
                <button type="button" class="search-trigger"
                        @click="openPalette()"
                        aria-haspopup="dialog"
                        aria-label="Search and commands">
                    <x-icon name="search" />
                    <span class="search-trigger-label">Search…</span>
                </button>

                {{-- Notifications --}}
                <div class="relative" x-data="dropdown">
                    <button type="button" class="ib" x-ref="button"
                            @click="toggle()"
                            :aria-expanded="String(open)"
                            aria-controls="notif-dropdown"
                            aria-label="Notifications{{ $unreadCount > 0 ? ', '.$unreadCount.' unread' : '' }}"
                            data-tip="Notifications">
                        <x-icon name="bell" />
                        @if($unreadCount > 0)
                            <span class="nb" aria-hidden="true">{{ $unreadLabel }}</span>
                        @endif
                    </button>

                    <div id="notif-dropdown" x-ref="panel" x-show="open" x-cloak
                         x-transition:enter="pop-enter" x-transition:enter-start="pop-enter-start" x-transition:enter-end="pop-enter-end"
                         class="menu-pop notif-pop" @keydown="onPanelKeydown($event)">
                        <div class="notif-head">
                            <span class="font-semibold text-sm">Notifications</span>
                            @if($unreadCount > 0)
                                <span class="hint text-xs">{{ $unreadCount }} unread</span>
                                <form action="{{ route('notifications.read-all') }}" method="POST" class="m-0 ml-auto">
                                    @csrf
                                    <button type="submit" class="lk text-xs bg-transparent border-0 p-0 cursor-pointer" data-menu-item>Mark all read</button>
                                </form>
                            @endif
                        </div>

                        <ul class="notif-list">
                            @forelse(($topbarNotifications ?? collect()) as $tn)
                                @php
                                    $tnRead = $tn->isReadBy($navUser);
                                    $tnUrl = null;
                                    if ($tn->type === 'Customer Review' && $navUser->hasModuleAccess('Customer reviews')) {
                                        $tnUrl = route('reviews.index');
                                    } elseif ($navUser->isCashier() && $tn->repairTicket?->invoice) {
                                        $tnUrl = route('invoices.show', $tn->repairTicket->invoice);
                                    } elseif ($tn->repairTicket && $navUser->can('view', $tn->repairTicket)) {
                                        $tnUrl = route('repairs.show', $tn->repairTicket);
                                    } elseif ($tn->type === 'Low inventory alert' && $navUser->hasModuleAccess('Parts inventory')) {
                                        $tnUrl = route('parts.index', ['status' => 'reorder']);
                                    } elseif (in_array($tn->type, ['Customer Inquiry', 'Inquiry Reply'], true) && $navUser->hasModuleAccess('Inquiries')) {
                                        $tnUrl = route('inquiries.index');
                                    } elseif (str_starts_with($tn->type, 'Warranty') && $navUser->hasModuleAccess('Warranty')) {
                                        $tnUrl = route('warranty.index');
                                    }
                                @endphp
                                <li>
                                    @if($tnUrl)<a href="{{ $tnUrl }}" class="notif-item {{ $tnRead ? '' : 'is-unread' }}" data-menu-item>@else<div class="notif-item {{ $tnRead ? '' : 'is-unread' }}">@endif
                                        <span class="notif-dot" aria-hidden="true"></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="flex items-baseline justify-between gap-2">
                                                <span class="font-semibold text-[13px] text-[var(--ink-primary)]">{{ $tn->type }}@unless($tnRead)<span class="visually-hidden"> (unread)</span>@endunless</span>
                                                <span class="hint text-[11px] whitespace-nowrap">{{ $tn->created_at?->diffForHumans(short: true) ?? 'Now' }}</span>
                                            </span>
                                            <span class="block text-xs text-[var(--ink-muted)] leading-snug mt-0.5">{{ $tn->message }}</span>
                                        </span>
                                    @if($tnUrl)</a>@else</div>@endif
                                </li>
                            @empty
                                <li class="notif-empty">
                                    <x-icon name="inbox" />
                                    <span>You're all caught up.</span>
                                </li>
                            @endforelse
                        </ul>

                        <a href="{{ route('notifications.index') }}" class="notif-foot" data-menu-item>View all notifications</a>
                    </div>
                </div>

                {{-- Profile --}}
                <div class="relative" x-data="dropdown">
                    <button type="button" class="avatar-btn" x-ref="button"
                            @click="toggle()"
                            :aria-expanded="String(open)"
                            aria-controls="profile-menu"
                            aria-haspopup="menu"
                            aria-label="Account menu for {{ $navUser->name }}">
                        <span class="avatar" aria-hidden="true">{{ $navUser->initials() }}</span>
                    </button>

                    <div id="profile-menu" x-ref="panel" x-show="open" x-cloak role="menu" aria-label="Account"
                         x-transition:enter="pop-enter" x-transition:enter-start="pop-enter-start" x-transition:enter-end="pop-enter-end"
                         class="menu-pop profile-pop" @keydown="onPanelKeydown($event)">
                        <div class="menu-head" role="presentation">
                            <span class="font-semibold text-sm truncate">{{ $navUser->name }}</span>
                            <span class="hint text-xs truncate">{{ $navUser->email }}</span>
                            <span class="hint text-xs">{{ $navUser->role }}</span>
                        </div>
                        <div class="menu-sep" role="separator"></div>
                        <a href="{{ route('account.show') }}" class="menu-item" role="menuitem" data-menu-item>
                            <x-icon name="user" /> Account settings
                        </a>
                        @if($showShopSettingsShortcut)
                            <a href="{{ route('settings.index') }}" class="menu-item" role="menuitem" data-menu-item>
                                <x-icon name="settings" /> Shop settings
                            </a>
                        @endif
                        <x-staff-theme-toggle label="theme" class="menu-item" role="menuitem" data-menu-item />
                        <div class="menu-sep" role="separator"></div>
                        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="m-0">
                            @csrf
                            <button type="submit" class="menu-item" role="menuitem" data-menu-item>
                                <x-icon name="log-out" /> Sign out
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        {{-- SKELETON PLACEHOLDERS --}}
        @include('partials.skeleton-staff')

        {{-- GLOBAL TOAST NOTIFICATIONS --}}
        @include('partials.toast')

        {{-- LIVE WORKSPACE --}}
        <div id="main-content" class="workspace-live-content flex-1 min-w-0 flex flex-col">
            @yield('content')
        </div>
    </div>

    {{-- COMMAND PALETTE --}}
    <dialog class="cmd-dialog no-print" x-data="commandPalette(@js($paletteConfig))" x-modal="open" @close="open = false" @palette-open.window="show()" closedby="any" aria-label="Search and commands">
        <div class="cmd-input-row">
            <x-icon name="search" />
            <input x-ref="input" type="text" role="combobox" class="cmd-input"
                   aria-label="Search records, pages and commands"
                   aria-autocomplete="list" aria-expanded="true" aria-controls="cmd-list"
                   :aria-activedescendant="flat.length ? 'cmd-opt-' + active : null"
                   x-model="query" @keydown="onInputKeydown($event)"
                   placeholder="Search jobs, customers, invoices, parts or pages…"
                   autocomplete="off" autocorrect="off" spellcheck="false" enterkeyhint="go">
            <x-icon name="loader-circle" class="cmd-spinner" x-show="loading" />
        </div>
        <div id="cmd-list" class="cmd-list" role="listbox" aria-label="Results">
            <template x-for="section in sections" :key="section.label">
                <div role="group" :aria-label="section.label">
                    <div class="cmd-group-label" aria-hidden="true" x-text="section.label"></div>
                    <template x-for="item in section.items" :key="item.key">
                        <div role="option" class="cmd-item" :id="'cmd-opt-' + item.idx"
                             :aria-selected="String(item.idx === active)"
                             @mousemove="active = item.idx" @click="run(item)">
                            <span class="cmd-item-icon" x-html="icon(item.icon)"></span>
                            <span class="cmd-item-text">
                                <span class="cmd-item-label" x-text="item.label"></span>
                                <span class="cmd-item-sub" x-show="item.sub" x-text="item.sub"></span>
                            </span>
                            <span class="cmd-item-enter" aria-hidden="true"><x-icon name="corner-down-left" /></span>
                        </div>
                    </template>
                </div>
            </template>
            <div class="cmd-empty" x-show="emptyText" x-cloak>
                <x-icon name="search" />
                <p class="m-0 font-medium" x-text="emptyText"></p>
                <p class="m-0 hint text-xs">Try a job number such as JOB-12-1, a customer name, a phone number or a part code.</p>
            </div>
        </div>
        <p class="visually-hidden" aria-live="polite" x-text="liveText"></p>
    </dialog>


    @if($canRepairsNav)
        @include('partials.ticket-drawer')
    @endif
    @if($canScan)
        @include('partials.scan-modal')
    @endif
</div>
</body>
</html>
