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
    $isManager = $navUser->isManager();
    $isCashier = $navUser->isCashier();
    $isTechnician = $navUser->isTechnician();
    $canInquiriesNav = $navUser->hasModuleAccess('Inquiries');
    $canRepairsNav = ! $isCashier && $navUser->hasModuleAccess('Repairs');
    $canCreateRepairsNav = $navUser->can('create', \App\Models\RepairTicket::class);
    $canCustomersNav = ! $isCashier && $navUser->hasModuleAccess('Customers');
    $canPartsNav = ! $isCashier && $navUser->hasModuleAccess('Parts inventory');
    $canSuppliersNav = ! $isCashier && $navUser->hasModuleAccess('Suppliers');
    $canInvoicesNav = ! $isTechnician && $navUser->hasModuleAccess('Job orders and invoices');
    $canWarrantyNav = $navUser->hasModuleAccess('Warranty');
    $canTechsNav = $navUser->hasModuleAccess('Technicians');
    $canReportsNav = $navUser->hasModuleAccess('Reports');
    $canScan = $canRepairsNav || $canPartsNav || $isCashier;
@endphp
<div class="app-shell" x-data="{ scanOpen: false, mobileNavOpen: false }">
    <a href="#main-content" class="lp-skip-link visually-hidden no-print">Skip to main content</a>

    {{-- SIDEBAR --}}
    <aside class="side no-print" :class="{ 'is-open': mobileNavOpen }" aria-label="Workspace navigation">
        <div class="side-sticky-inner">
        <div class="h-14 shrink-0 flex items-center justify-between gap-2.5 px-4 border-b border-[var(--sidebar-border)]">
            <div class="flex items-center gap-2.5 min-w-0">
                <img src="{{ asset('assets/logo.jpg') }}" alt="iRepair Gadget Service Center logo" class="w-9 h-9 rounded-full block shadow-[0_0_0_2px_#F5A623] object-cover shrink-0">
                <div class="min-w-0">
                    <div class="hd text-[19px] leading-none text-[var(--sidebar-brand-ink)]">RepairDesk</div>
                    @if(!empty($shopSettings['branch_name']))
                        <div class="text-[11px] text-[var(--sidebar-muted)] mt-0.5 truncate">{{ $shopSettings['branch_name'] }}</div>
                    @endif
                </div>
            </div>
            <button type="button"
                    class="side-toggle-btn"
                    :aria-expanded="String(mobileNavOpen)"
                    aria-controls="staff-primary-nav"
                    @click="mobileNavOpen = !mobileNavOpen">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
                <span x-text="mobileNavOpen ? 'Close' : 'Menu'">Menu</span>
            </button>
        </div>

        <div id="staff-primary-nav" class="side-collapsible flex-1 flex flex-col min-h-0 px-3 py-3">
            <nav aria-label="Main" class="flex-1 overflow-y-auto">
                {{-- TECHNICIAN NAVIGATION --}}
                @if($isTechnician)
                    <div class="grp">Intake &amp; Diagnosis</div>
                    <a href="{{ route('dashboard') }}" class="ni {{ request()->routeIs('dashboard') ? 'on' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>
                        <span class="flex-1">Dashboard</span>
                    </a>
                    @if($canInquiriesNav)
                        <a href="{{ route('inquiries.index') }}" class="ni {{ request()->routeIs('inquiries.*') ? 'on' : '' }}" @if(request()->routeIs('inquiries.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <span class="flex-1">Inquiries</span>
                            @if(($unreadInquiriesCount ?? 0) > 0)<span class="bd">{{ $unreadInquiriesCount }}</span>@endif
                        </a>
                    @endif
                    @if($canRepairsNav)
                        <a href="{{ route('repairs.create') }}" class="ni {{ request()->routeIs('repairs.create') ? 'on' : '' }}" @if(request()->routeIs('repairs.create')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
                            <span class="flex-1">Device Intake</span>
                        </a>
                        <a href="{{ route('repairs.index', ['scope' => 'diagnoses']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('scope') === 'diagnoses') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m21 21-4.3-4.3"></path></svg>
                            <span class="flex-1">Intake &amp; Diagnoses</span>
                            @if(($myDiagnosesCount ?? 0) > 0)<span class="bd">{{ $myDiagnosesCount }}</span>@endif
                        </a>

                        <div class="grp">Repair Bench</div>
                        <a href="{{ route('repairs.index', ['scope' => 'assigned']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('scope') === 'assigned') || (request()->routeIs('repairs.index') && !request()->has('scope') && !request()->has('status')) || request()->routeIs('repairs.show') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"></path></svg>
                            <span class="flex-1">Assigned Repairs</span>
                            @if(($assignedRepairsCount ?? 0) > 0)<span class="bd">{{ $assignedRepairsCount }}</span>@endif
                        </a>
                        <a href="{{ route('devices.index') }}" class="ni {{ request()->routeIs('devices.*') ? 'on' : '' }}" @if(request()->routeIs('devices.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"></rect><path d="M11 18h2"></path></svg>
                            <span class="flex-1">Devices</span>
                        </a>
                        <a href="{{ route('repairs.index', ['status' => 'history']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('status') === 'history') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
                            <span class="flex-1">Repair History</span>
                        </a>
                        @if($canWarrantyNav)
                            <a href="{{ route('warranty.index') }}" class="ni {{ request()->routeIs('warranty.*') ? 'on' : '' }}" @if(request()->routeIs('warranty.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"></path><path d="M8.5 12l2.5 2.5L16 9.5"></path></svg>
                                <span class="flex-1">Warranty Claims</span>
                                @if(($warrantyClaimsNavCount ?? 0) > 0)<span class="bd">{{ $warrantyClaimsNavCount }}</span>@endif
                            </a>
                        @endif
                    @endif

                    <div class="grp">Reference</div>
                    @if($canCustomersNav)
                        <a href="{{ route('customers.index') }}" class="ni {{ request()->routeIs('customers.*') ? 'on' : '' }}" @if(request()->routeIs('customers.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"></circle><path d="M2.5 20c.5-3.5 3.2-5.5 6.5-5.5s6 2 6.5 5.5"></path><path d="M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.8c2 .6 3.2 2.3 3.5 5.2"></path></svg>
                            <span class="flex-1">Customers</span>
                        </a>
                    @endif
                    @if($canPartsNav)
                        <a href="{{ route('parts.index') }}" class="ni {{ request()->routeIs('parts.*') ? 'on' : '' }}" @if(request()->routeIs('parts.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"></path><path d="M3 8l9 5 9-5M12 13v8"></path></svg>
                            <span class="flex-1">Available Parts</span>
                        </a>
                    @endif
                    <a href="{{ route('notifications.index') }}" class="ni {{ request()->routeIs('notifications.*') ? 'on' : '' }}" @if(request()->routeIs('notifications.*')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.7 21a2 2 0 0 1-3.4 0"></path></svg>
                        <span class="flex-1">Notifications</span>
                        @if(($unreadNotificationsCount ?? 0) > 0)<span class="bd">{{ $unreadNotificationsCount }}</span>@endif
                    </a>

                {{-- CASHIER NAVIGATION --}}
                @elseif($isCashier)
                    <div class="grp">Counter</div>
                    <a href="{{ route('dashboard') }}" class="ni {{ request()->routeIs('dashboard') ? 'on' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>
                        <span class="flex-1">Dashboard</span>
                    </a>
                    @if($canInquiriesNav)
                        <a href="{{ route('inquiries.index') }}" class="ni {{ request()->routeIs('inquiries.*') ? 'on' : '' }}" @if(request()->routeIs('inquiries.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <span class="flex-1">Inquiries</span>
                            @if(($unreadInquiriesCount ?? 0) > 0)<span class="bd">{{ $unreadInquiriesCount }}</span>@endif
                        </a>
                    @endif
                    @if($canInvoicesNav)
                        @php
                            $routeInvoice = request()->route('invoice');
                            $cashierOnQueue = (request()->routeIs('invoices.index') && request()->query('tab', 'queue') === 'queue')
                                || (request()->routeIs('invoices.show') && $routeInvoice?->repairTicket?->status !== 'Released');
                            $cashierOnHistory = (request()->routeIs('invoices.index') && in_array(request()->query('tab'), ['history', 'receipts'], true))
                                || (request()->routeIs('invoices.show') && $routeInvoice?->repairTicket?->status === 'Released');
                        @endphp
                        <a href="{{ route('invoices.index', ['tab' => 'queue']) }}" class="ni {{ ($cashierOnQueue || request()->routeIs('repair-orders.*')) ? 'on' : '' }}"{!! ($cashierOnQueue || request()->routeIs('repair-orders.*')) ? ' aria-current="page"' : '' !!}>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l5 5v13H6z"></path><path d="M14 3v5h5M9 13h7M9 17h7"></path></svg>
                            <span class="flex-1">Ready for Pickup</span>
                            @if(($paymentQueueCount ?? 0) > 0)<span class="bd">{{ $paymentQueueCount }}</span>@endif
                        </a>
                        <a href="{{ route('invoices.index', ['tab' => 'history']) }}" class="ni {{ $cashierOnHistory ? 'on' : '' }}"{!! $cashierOnHistory ? ' aria-current="page"' : '' !!}>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h12v20l-3-2-3 2-3-2-3 2V2z"></path><path d="M9 8h6M9 12h6"></path></svg>
                            <span class="flex-1">Transactions &amp; Receipts</span>
                        </a>
                    @endif
                    @if($canWarrantyNav)
                        <a href="{{ route('warranty.index') }}" class="ni {{ request()->routeIs('warranty.*') ? 'on' : '' }}" @if(request()->routeIs('warranty.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"></path><path d="M8.5 12l2.5 2.5L16 9.5"></path></svg>
                            <span class="flex-1">Warranty Claims</span>
                            @if(($warrantyClaimsNavCount ?? 0) > 0)<span class="bd">{{ $warrantyClaimsNavCount }}</span>@endif
                        </a>
                    @endif

                {{-- MANAGER NAVIGATION --}}
                @elseif($isManager)
                    <div class="grp">Operations</div>
                    <a href="{{ route('dashboard') }}" class="ni {{ request()->routeIs('dashboard') ? 'on' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>
                        <span class="flex-1">Dashboard</span>
                    </a>
                    @if($canInquiriesNav)
                        <a href="{{ route('inquiries.index') }}" class="ni {{ request()->routeIs('inquiries.*') ? 'on' : '' }}" @if(request()->routeIs('inquiries.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <span class="flex-1">Inquiries</span>
                            @if(($unreadInquiriesCount ?? 0) > 0)<span class="bd">{{ $unreadInquiriesCount }}</span>@endif
                        </a>
                    @endif
                    <a href="{{ route('assignments.index') }}" class="ni {{ request()->routeIs('assignments.*') ? 'on' : '' }}" @if(request()->routeIs('assignments.*')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="m16 11 2 2 4-4"></path></svg>
                        <span class="flex-1">Technician Assignments</span>
                        @if(($awaitingAssignmentNavCount ?? 0) > 0)<span class="bd">{{ $awaitingAssignmentNavCount }}</span>@endif
                    </a>
                    @if($canWarrantyNav)
                        <a href="{{ route('warranty.index') }}" class="ni {{ request()->routeIs('warranty.*') ? 'on' : '' }}" @if(request()->routeIs('warranty.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"></path><path d="M8.5 12l2.5 2.5L16 9.5"></path></svg>
                            <span class="flex-1">Warranty Claims</span>
                            @if(($warrantyClaimsNavCount ?? 0) > 0)<span class="bd">{{ $warrantyClaimsNavCount }}</span>@endif
                        </a>
                    @endif
                    @if($canRepairsNav)
                        <a href="{{ route('repairs.index') }}" class="ni {{ (request()->routeIs('repairs.index') && !request()->has('status')) || request()->routeIs('repairs.show') || request()->routeIs('repair-orders.*') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"></path></svg>
                            <span class="flex-1">All Repair Jobs</span>
                            @if(($openRepairsCount ?? 0) > 0)<span class="bd">{{ $openRepairsCount }}</span>@endif
                        </a>
                        <a href="{{ route('repairs.index', ['status' => 'diagnosis']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('status') === 'diagnosis') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m21 21-4.3-4.3"></path></svg>
                            <span class="flex-1">Diagnosis Monitoring</span>
                        </a>
                        <a href="{{ route('repairs.index', ['status' => 'Awaiting Customer Approval']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('status') === 'Awaiting Customer Approval') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                            <span class="flex-1">Estimate Monitoring</span>
                        </a>
                        <a href="{{ route('repairs.index', ['status' => 'ongoing']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('status') === 'ongoing') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
                            <span class="flex-1">Ongoing Repairs</span>
                        </a>
                        <a href="{{ route('repairs.index', ['status' => 'Ready for Pickup']) }}" class="ni {{ (request()->routeIs('repairs.index') && request()->query('status') === 'Ready for Pickup') ? 'on' : '' }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>
                            <span class="flex-1">Completed Repairs</span>
                        </a>
                    @endif

                    @if($canCustomersNav || $canPartsNav || $canInvoicesNav)
                        <div class="grp">Shop Oversight</div>
                        @if($canCustomersNav)
                            <a href="{{ route('customers.index') }}" class="ni {{ request()->routeIs('customers.*') ? 'on' : '' }}" @if(request()->routeIs('customers.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"></circle><path d="M2.5 20c.5-3.5 3.2-5.5 6.5-5.5s6 2 6.5 5.5"></path><path d="M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.8c2 .6 3.2 2.3 3.5 5.2"></path></svg>
                                <span class="flex-1">Customers</span>
                            </a>
                        @endif
                        @if($canPartsNav)
                            <a href="{{ route('parts.index') }}" class="ni {{ request()->routeIs('parts.*') ? 'on' : '' }}" @if(request()->routeIs('parts.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"></path><path d="M3 8l9 5 9-5M12 13v8"></path></svg>
                                <span class="flex-1">Parts inventory</span>
                                @if(($lowStockCount ?? 0) > 0)<span class="bd">{{ $lowStockCount }}</span>@endif
                            </a>
                        @endif
                        @if($canInvoicesNav)
                            <a href="{{ route('invoices.index') }}" class="ni {{ request()->routeIs('invoices.*') ? 'on' : '' }}" @if(request()->routeIs('invoices.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l5 5v13H6z"></path><path d="M14 3v5h5M9 13h7M9 17h7"></path></svg>
                                <span class="flex-1">Invoices &amp; Payments</span>
                            </a>
                        @endif
                    @endif

                    @if($canTechsNav || $canReportsNav || $navUser->hasModuleAccess('Customer reviews') || $navUser->hasModuleAccess('Audit trail'))
                        <div class="grp">Team &amp; Reports</div>
                        @if($canTechsNav)
                            <a href="{{ route('technicians.index') }}" class="ni {{ request()->routeIs('technicians.*') ? 'on' : '' }}" @if(request()->routeIs('technicians.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c.7-4 4-6 8-6s7.3 2 8 6"></path></svg>
                                <span class="flex-1">Technician Workload</span>
                            </a>
                        @endif
                        @if($canReportsNav)
                            <a href="{{ route('reports.index') }}" class="ni {{ request()->routeIs('reports.*') ? 'on' : '' }}" @if(request()->routeIs('reports.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M6 21V11M12 21V4M18 21v-8"></path></svg>
                                <span class="flex-1">Reports</span>
                            </a>
                        @endif
                        @if($navUser->hasModuleAccess('Customer reviews'))
                            <a href="{{ route('reviews.index') }}" class="ni {{ request()->routeIs('reviews.*') ? 'on' : '' }}" @if(request()->routeIs('reviews.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                <span class="flex-1">Customer reviews</span>
                            </a>
                        @endif
                        @if($navUser->hasModuleAccess('Audit trail'))
                            <a href="{{ route('audit.index') }}" class="ni {{ request()->routeIs('audit.*') ? 'on' : '' }}" @if(request()->routeIs('audit.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"></rect><path d="M9 4h6v3H9zM9 12h6M9 16h6"></path></svg>
                                <span class="flex-1">Activity Logs</span>
                            </a>
                        @endif
                    @endif

                {{-- INVENTORY STAFF & ADMINISTRATOR NAVIGATION --}}
                @else
                    <div class="grp">Work</div>
                    <a href="{{ route('dashboard') }}" class="ni {{ request()->routeIs('dashboard') ? 'on' : '' }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect></svg>
                        <span class="flex-1">Dashboard</span>
                    </a>
                    @if($canInquiriesNav)
                        <a href="{{ route('inquiries.index') }}" class="ni {{ request()->routeIs('inquiries.*') ? 'on' : '' }}" @if(request()->routeIs('inquiries.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <span class="flex-1">Inquiries</span>
                            @if(($unreadInquiriesCount ?? 0) > 0)<span class="bd">{{ $unreadInquiriesCount }}</span>@endif
                        </a>
                    @endif
                    @if($canCreateRepairsNav)
                        <a href="{{ route('repairs.create') }}" class="ni {{ request()->routeIs('repairs.create') ? 'on' : '' }}" @if(request()->routeIs('repairs.create')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg>
                            <span class="flex-1">Device Intake</span>
                        </a>
                    @endif
                    @if($navUser->isAdministrator())
                        <a href="{{ route('assignments.index') }}" class="ni {{ request()->routeIs('assignments.*') ? 'on' : '' }}" @if(request()->routeIs('assignments.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="m16 11 2 2 4-4"></path></svg>
                            <span class="flex-1">Technician Assignments</span>
                            @if(($awaitingAssignmentNavCount ?? 0) > 0)<span class="bd">{{ $awaitingAssignmentNavCount }}</span>@endif
                        </a>
                    @endif
                    @if($canRepairsNav)
                        <a href="{{ route('repairs.index') }}" class="ni {{ (request()->routeIs('repairs.index') || request()->routeIs('repairs.show') || request()->routeIs('repair-orders.*')) ? 'on' : '' }}" @if(request()->routeIs('repairs.index')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"></path></svg>
                            <span class="flex-1">All Repair Jobs</span>
                            @if(($openRepairsCount ?? 0) > 0)<span class="bd">{{ $openRepairsCount }}</span>@endif
                        </a>
                        <a href="{{ route('devices.index') }}" class="ni {{ request()->routeIs('devices.*') ? 'on' : '' }}" @if(request()->routeIs('devices.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"></rect><path d="M11 18h2"></path></svg>
                            <span class="flex-1">Devices</span>
                        </a>
                    @endif
                    @if($canCustomersNav)
                        <a href="{{ route('customers.index') }}" class="ni {{ request()->routeIs('customers.*') ? 'on' : '' }}" @if(request()->routeIs('customers.*')) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"></circle><path d="M2.5 20c.5-3.5 3.2-5.5 6.5-5.5s6 2 6.5 5.5"></path><path d="M16 4.7a3.5 3.5 0 0 1 0 6.6M18 14.8c2 .6 3.2 2.3 3.5 5.2"></path></svg>
                            <span class="flex-1">Customers</span>
                        </a>
                    @endif

                    @if($canPartsNav || $canSuppliersNav)
                        <div class="grp">Stock</div>
                        @if($canPartsNav)
                            <a href="{{ route('parts.index') }}" class="ni {{ request()->routeIs('parts.*') ? 'on' : '' }}" @if(request()->routeIs('parts.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 8l-9-5-9 5v8l9 5 9-5z"></path><path d="M3 8l9 5 9-5M12 13v8"></path></svg>
                                <span class="flex-1">Parts inventory</span>
                                @if(($lowStockCount ?? 0) > 0)<span class="bd">{{ $lowStockCount }}</span>@endif
                            </a>
                        @endif
                        @if($canSuppliersNav)
                            <a href="{{ route('suppliers.index') }}" class="ni {{ request()->routeIs('suppliers.*') ? 'on' : '' }}" @if(request()->routeIs('suppliers.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"></path><circle cx="7" cy="18" r="2"></circle><circle cx="17" cy="18" r="2"></circle></svg>
                                <span class="flex-1">Suppliers</span>
                            </a>
                        @endif
                    @endif

                    @if($canInvoicesNav || $canWarrantyNav)
                        <div class="grp">Transactions</div>
                        @if($canInvoicesNav)
                            <a href="{{ route('invoices.index') }}" class="ni {{ request()->routeIs('invoices.*') ? 'on' : '' }}" @if(request()->routeIs('invoices.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l5 5v13H6z"></path><path d="M14 3v5h5M9 13h7M9 17h7"></path></svg>
                                <span class="flex-1">Invoices &amp; Payments</span>
                            </a>
                        @endif
                        @if($canWarrantyNav)
                            <a href="{{ route('warranty.index') }}" class="ni {{ request()->routeIs('warranty.*') ? 'on' : '' }}" @if(request()->routeIs('warranty.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"></path><path d="M8.5 12l2.5 2.5L16 9.5"></path></svg>
                                <span class="flex-1">Warranty Claims</span>
                                @if(($warrantyClaimsNavCount ?? 0) > 0)<span class="bd">{{ $warrantyClaimsNavCount }}</span>@endif
                            </a>
                        @endif
                    @endif

                    @if($canTechsNav || $canReportsNav)
                        <div class="grp">Team &amp; Analytics</div>
                        @if($canTechsNav)
                            <a href="{{ route('technicians.index') }}" class="ni {{ request()->routeIs('technicians.*') ? 'on' : '' }}" @if(request()->routeIs('technicians.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c.7-4 4-6 8-6s7.3 2 8 6"></path></svg>
                                <span class="flex-1">Technicians</span>
                            </a>
                        @endif
                        @if($canReportsNav)
                            <a href="{{ route('reports.index') }}" class="ni {{ request()->routeIs('reports.*') ? 'on' : '' }}" @if(request()->routeIs('reports.*')) aria-current="page" @endif>
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M6 21V11M12 21V4M18 21v-8"></path></svg>
                                <span class="flex-1">Reports</span>
                            </a>
                        @endif
                    @endif

                    @if(
                        $navUser->hasModuleAccess('Services')
                        || $navUser->hasModuleAccess('Customer reviews')
                        || $navUser->hasModuleAccess('Users and roles')
                        || $navUser->hasModuleAccess('Audit trail')
                        || $navUser->hasModuleAccess('Backup and restore')
                        || $navUser->hasModuleAccess('Settings')
                    )
                        @php
                            $isAdminNavActive = request()->routeIs('services.*')
                                || request()->routeIs('reviews.*')
                                || request()->routeIs('users.*')
                                || request()->routeIs('audit.*')
                                || request()->routeIs('backups.*')
                                || request()->routeIs('settings.*');
                        @endphp
                        <div class="grp">Admin</div>
                        <div x-data="{ adminOpen: @js($isAdminNavActive) }">
                            <button type="button"
                                    class="ni w-full text-left border-0 bg-transparent cursor-pointer {{ $isAdminNavActive ? 'on' : '' }}"
                                    @click="adminOpen = !adminOpen"
                                    :aria-expanded="adminOpen.toString()"
                                    aria-controls="staff-admin-subnav">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l7 4v6c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V6z"></path><circle cx="12" cy="11" r="2.5"></circle></svg>
                                <span class="flex-1">Admin</span>
                                <svg class="w-4 h-4 shrink-0 transition-transform duration-150" :class="adminOpen ? 'rotate-180' : ''" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>
                            </button>
                            <div id="staff-admin-subnav" x-show="adminOpen" x-cloak class="mt-1 pl-3 ml-3 border-l border-[#2A2A2A] flex flex-col gap-0.5">
                                @if($navUser->hasModuleAccess('Services'))
                                    <a href="{{ route('services.index') }}" class="ni {{ request()->routeIs('services.*') ? 'on' : '' }}" @if(request()->routeIs('services.*')) aria-current="page" @endif>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"></path></svg>
                                        <span class="flex-1">Services</span>
                                    </a>
                                @endif
                                @if($navUser->hasModuleAccess('Customer reviews'))
                                    <a href="{{ route('reviews.index') }}" class="ni {{ request()->routeIs('reviews.*') ? 'on' : '' }}" @if(request()->routeIs('reviews.*')) aria-current="page" @endif>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                        <span class="flex-1">Customer reviews</span>
                                    </a>
                                @endif
                                @if($navUser->hasModuleAccess('Users and roles'))
                                    <a href="{{ route('users.index') }}" class="ni {{ request()->routeIs('users.*') ? 'on' : '' }}" @if(request()->routeIs('users.*')) aria-current="page" @endif>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="4"></circle><path d="M11 12l9-9M16 7l3 3"></path></svg>
                                        <span class="flex-1">Users and roles</span>
                                    </a>
                                @endif
                                @if($navUser->hasModuleAccess('Audit trail'))
                                    <a href="{{ route('audit.index') }}" class="ni {{ request()->routeIs('audit.*') ? 'on' : '' }}" @if(request()->routeIs('audit.*')) aria-current="page" @endif>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"></rect><path d="M9 4h6v3H9zM9 12h6M9 16h6"></path></svg>
                                        <span class="flex-1">Audit trail</span>
                                    </a>
                                @endif
                                @if($navUser->hasModuleAccess('Backup and restore'))
                                    <a href="{{ route('backups.index') }}" class="ni {{ request()->routeIs('backups.*') ? 'on' : '' }}" @if(request()->routeIs('backups.*')) aria-current="page" @endif>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><ellipse cx="12" cy="6" rx="8" ry="3"></ellipse><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"></path></svg>
                                        <span class="flex-1">Backup and restore</span>
                                    </a>
                                @endif
                                @if($navUser->hasModuleAccess('Settings'))
                                    <a href="{{ route('settings.index') }}" class="ni {{ request()->routeIs('settings.*') ? 'on' : '' }}" @if(request()->routeIs('settings.*')) aria-current="page" @endif>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h8M18 6h2M4 12h2M12 12h8M4 18h10M20 18h0"></path><circle cx="15" cy="6" r="2"></circle><circle cx="9" cy="12" r="2"></circle><circle cx="17" cy="18" r="2"></circle></svg>
                                        <span class="flex-1">Settings</span>
                                    </a>
                                @endif
                            </div>
                        </div>
                    @endif
                @endif

                <a href="{{ route('portal.track') }}" target="_blank" rel="noopener" class="ni mt-3 border border-[var(--sidebar-border)]">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"></path></svg>
                    <span class="flex-1">Customer portal</span>
                </a>
            </nav>

            <div class="border-t border-[var(--sidebar-border)] pt-3.5 mt-3 flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-full bg-[#F5A623] text-[#111] font-bold inline-flex items-center justify-center shrink-0 text-xs">
                    {{ $navUser->initials() }}
                </span>
                <div class="flex-1 min-w-0">
                    <div class="font-semibold text-[var(--sidebar-ink)] truncate text-sm">{{ $navUser->name }}</div>
                    <div class="text-xs text-[var(--sidebar-muted)] truncate">{{ $navUser->role }}</div>
                </div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="ni min-h-[40px] w-[40px] p-0 justify-center border-0 bg-transparent cursor-pointer" title="Sign out" aria-label="Sign out">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4H5v16h4M16 8l4 4-4 4M20 12H9"></path></svg>
                    </button>
                </form>
            </div>
        </div>
        </div>
    </aside>

    {{-- MAIN WORKSPACE --}}
    <div class="flex-1 min-w-0 flex flex-col">
        {{-- TOPBAR --}}
        <header class="h-14 shrink-0 topbar-surface flex items-center justify-between gap-4 px-4 sm:px-7 no-print">
            <nav aria-label="Breadcrumb" class="flex gap-2 items-center min-w-0 text-sm">
                <a href="{{ route('dashboard') }}" class="hint no-underline hover:underline">RepairDesk</a>
                <span class="hint" aria-hidden="true">/</span>
                <span class="font-semibold truncate">@yield('crumb', 'Dashboard')</span>
            </nav>

            <div class="flex items-center gap-1">
                <span class="hint text-xs mr-2 hidden lg:inline">{{ now()->format('l, M j, Y') }}</span>

                @if($canScan && request()->routeIs('parts.*'))
                    <button type="button" class="ib" aria-label="Scan or enter a code" title="Scan or enter a code" @click="scanOpen = true">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M4 12h16"></path></svg>
                    </button>
                @endif

                <div class="relative" x-data="{ notifOpen: false }" @click.outside="notifOpen = false" @keydown.escape.window="notifOpen = false">
                    <button type="button"
                            class="ib"
                            aria-label="Notifications"
                            title="Notifications"
                            :aria-expanded="String(notifOpen)"
                            aria-controls="notif-dropdown"
                            @click="notifOpen = !notifOpen">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"></path><path d="M10 21h4"></path></svg>
                        @if(($unreadNotificationsCount ?? 0) > 0)
                            <span class="nb">{{ $unreadNotificationsCount }}</span>
                        @endif
                    </button>

                    <div id="notif-dropdown"
                         x-show="notifOpen"
                         x-cloak
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 scale-95"
                         x-transition:enter-end="opacity-100 scale-100"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 scale-100"
                         x-transition:leave-end="opacity-0 scale-95"
                         class="absolute right-0 top-[calc(100%+8px)] z-40 w-[320px] sm:w-[360px] bg-white border border-[#E3DFD5] rounded-lg shadow-xl overflow-hidden origin-top-right">
                        <div class="px-4 py-2.5 border-b border-[#E6EAE4] flex items-center justify-between gap-2 bg-[#FBFAF7]">
                            <div class="flex items-center gap-2">
                                <span class="font-bold text-sm">Notifications</span>
                                @if(($unreadNotificationsCount ?? 0) > 0)
                                    <span class="chip dg text-[11px] py-0.5 px-2">{{ $unreadNotificationsCount }} new</span>
                                @endif
                            </div>
                            @if(($unreadNotificationsCount ?? 0) > 0)
                                <form action="{{ route('notifications.read-all') }}" method="POST" class="m-0">
                                    @csrf
                                    <button type="submit" class="lk text-xs bg-transparent border-0 p-0 cursor-pointer">Mark all read</button>
                                </form>
                            @endif
                        </div>

                        <div class="max-h-[320px] overflow-y-auto divide-y divide-[#E6EAE4]">
                            @forelse(($topbarNotifications ?? collect()) as $tn)
                                @php
                                    $tnRead = $tn->isReadBy($navUser);
                                    $tnUrl = null;
                                    if ($tn->type === 'Customer Review' && $navUser?->hasModuleAccess('Customer reviews')) {
                                        $tnUrl = route('reviews.index');
                                    } elseif ($navUser?->isCashier() && $tn->repairTicket?->invoice) {
                                        $tnUrl = route('invoices.show', $tn->repairTicket->invoice);
                                    } elseif ($tn->repairTicket && $navUser?->can('view', $tn->repairTicket)) {
                                        $tnUrl = route('repairs.show', $tn->repairTicket);
                                    } elseif ($tn->type === 'Low inventory alert' && $navUser?->hasModuleAccess('Parts inventory')) {
                                        $tnUrl = route('parts.index', ['status' => 'low']);
                                    } elseif (in_array($tn->type, ['Customer Inquiry', 'Inquiry Reply'], true) && $navUser?->hasModuleAccess('Inquiries')) {
                                        $tnUrl = route('inquiries.index');
                                    } elseif (str_starts_with($tn->type, 'Warranty') && $navUser?->hasModuleAccess('Warranty')) {
                                        $tnUrl = route('warranty.index');
                                    }
                                @endphp
                                <div class="px-4 py-2.5 text-xs transition-colors {{ ! $tnRead ? 'bg-[#FFFDF6] border-l-4 border-l-[#F5A623]' : '' }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-semibold text-[#15211D]">{{ $tn->type }}</span>
                                        <span class="hint text-[11px] whitespace-nowrap">{{ $tn->created_at?->diffForHumans(short: true) ?? 'Now' }}</span>
                                    </div>
                                    <p class="m-0 mt-0.5 text-[#4F5D56] leading-snug">{{ $tn->message }}</p>
                                    @if($tnUrl)
                                        <a href="{{ $tnUrl }}" class="lk inline-block mt-1 text-[11px]">Open →</a>
                                    @endif
                                </div>
                            @empty
                                <div class="px-4 py-6 text-center hint text-xs">No notifications yet.</div>
                            @endforelse
                        </div>

                        <div class="px-4 py-2 border-t border-[#E6EAE4] bg-[#FBFAF7] text-center">
                            <a href="{{ route('notifications.index') }}" class="lk text-xs">View all notifications</a>
                        </div>
                    </div>
                </div>

                <button type="button" id="theme-toggle" class="ib" title="Toggle color theme" aria-label="Toggle color theme">
                    <span class="theme-opt theme-opt--to-light">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
                    </span>
                    <span class="theme-opt theme-opt--to-dark">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
                    </span>
                </button>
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

    @if($canRepairsNav)
        @include('partials.ticket-drawer')
    @endif
    @if($canScan)
        @include('partials.scan-modal')
    @endif
</div>
</body>
</html>
