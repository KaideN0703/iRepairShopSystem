<?php

namespace App\Support;

use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Role-based staff sidebar navigation. Each role sees only the modules it may open;
 * the same list feeds the sidebar and the command palette's "Go to" results.
 *
 * @phpstan-type NavItem array{label: string, url: string, icon: string, active: bool, badge: int}
 * @phpstan-type NavGroup array{label: string, items: list<NavItem>, collapsible: bool}
 */
class StaffNavigation
{
    /**
     * @param  array<string, int>  $counts  Sidebar badge counts keyed by the view composer variable name.
     */
    public function __construct(
        public User $user,
        public Request $request,
        public array $counts = [],
    ) {}

    /**
     * @var list<NavGroup>|null
     */
    private ?array $resolvedGroups = null;

    /**
     * @return list<NavGroup>
     */
    public function groups(): array
    {
        if ($this->resolvedGroups !== null) {
            return $this->resolvedGroups;
        }

        $groups = match (true) {
            $this->user->isTechnician() => $this->technicianGroups(),
            $this->user->isCashier() => $this->cashierGroups(),
            $this->user->isManager() => $this->managerGroups(),
            default => $this->adminAndInventoryGroups(),
        };

        return $this->resolvedGroups = array_values(array_filter(
            array_map(static fn (array $group): array => [...$group, 'items' => array_values(array_filter($group['items']))], $groups),
            static fn (array $group): bool => $group['items'] !== [],
        ));
    }

    /**
     * Flat list of every page the user can open from the sidebar.
     *
     * @return list<array{label: string, url: string, icon: string, group: string}>
     */
    public function pages(): array
    {
        $pages = [];
        foreach ($this->groups() as $group) {
            foreach ($group['items'] as $item) {
                $pages[] = ['label' => $item['label'], 'url' => $item['url'], 'icon' => $item['icon'], 'group' => $group['label']];
            }
        }

        return $pages;
    }

    /**
     * Pages for the command palette's "Go to" group, leaving out any page a quick action already opens.
     *
     * @return list<array{label: string, url: string, icon: string, group: string}>
     */
    public function palettePages(): array
    {
        $actionUrls = array_column($this->quickActions(), 'url');

        return array_values(array_filter($this->pages(), static fn (array $page): bool => ! in_array($page['url'], $actionUrls, true)));
    }

    /**
     * Command palette shortcuts for work the user's role is allowed to start.
     *
     * @return list<array{label: string, icon: string, url?: string, action?: string, keywords: string}>
     */
    public function quickActions(): array
    {
        return array_values(array_filter([
            $this->user->can('create', RepairTicket::class)
                ? ['label' => 'New repair intake', 'icon' => 'plus', 'url' => route('repairs.create'), 'keywords' => 'device intake create job ticket']
                : null,
            $this->canScan()
                ? ['label' => 'Scan a barcode or job number', 'icon' => 'scan-barcode', 'action' => 'scan', 'keywords' => 'lookup code part rs job rep']
                : null,
            $this->canParts()
                ? ['label' => 'Show low and out-of-stock parts', 'icon' => 'package', 'url' => route('parts.index', ['status' => 'reorder']), 'keywords' => 'reorder inventory stock']
                : null,
        ]));
    }

    /**
     * Users who can look up repairs, parts or counter invoices may use the barcode scanner.
     */
    public function canScan(): bool
    {
        return $this->canRepairs() || $this->canParts() || $this->user->isCashier();
    }

    /**
     * Whether a URL is already reachable from the sidebar, so menus do not repeat it.
     */
    public function hasPage(string $url): bool
    {
        return in_array($url, array_column($this->pages(), 'url'), true);
    }

    /**
     * @return list<NavGroup>
     */
    private function technicianGroups(): array
    {
        $canRepairs = $this->canRepairs();
        $scope = $this->request->query('scope');
        $onRepairsIndex = $this->request->routeIs('repairs.index');

        return [
            $this->group('Intake & Diagnosis', [
                $this->dashboard(),
                $this->inquiries(),
                $canRepairs ? $this->item('Device Intake', route('repairs.create'), 'plus', $this->request->routeIs('repairs.create')) : null,
                $canRepairs ? $this->item('Intake & Diagnoses', route('repairs.index', ['scope' => 'diagnoses']), 'clipboard-list', $onRepairsIndex && $scope === 'diagnoses', 'myDiagnosesCount') : null,
            ]),
            $this->group('Repair Bench', $canRepairs ? [
                $this->item('Assigned Repairs', route('repairs.index', ['scope' => 'assigned']), 'wrench',
                    ($onRepairsIndex && $scope === 'assigned')
                    || ($onRepairsIndex && ! $this->request->has('scope') && ! $this->request->has('status'))
                    || $this->request->routeIs('repairs.show'), 'assignedRepairsCount'),
                $this->item('Devices', route('devices.index'), 'smartphone', $this->request->routeIs('devices.*')),
                $this->item('Repair History', route('repairs.index', ['status' => 'history']), 'history', $onRepairsIndex && $this->request->query('status') === 'history'),
                $this->warranty(),
            ] : []),
            $this->group('Reference', [
                $this->customers(),
                $this->canParts() ? $this->item('Parts inventory', route('parts.index'), 'package', $this->request->routeIs('parts.*')) : null,
                $this->item('Notifications', route('notifications.index'), 'bell', $this->request->routeIs('notifications.*'), 'unreadNotificationsCount'),
            ]),
        ];
    }

    /**
     * @return list<NavGroup>
     */
    private function cashierGroups(): array
    {
        $items = [$this->dashboard()];

        if ($this->canInvoices()) {
            $routeInvoice = $this->request->route('invoice');
            $tab = $this->request->query('tab', 'collect');
            $onQueue = ($this->request->routeIs('invoices.index') && in_array($tab, ['queue', 'collect', 'release', 'returns'], true))
                || ($this->request->routeIs('invoices.show') && $routeInvoice?->repairTicket?->status !== 'Released')
                || $this->request->routeIs('repair-orders.show');
            $onHistory = ($this->request->routeIs('invoices.index') && in_array($this->request->query('tab'), ['history', 'receipts'], true))
                || ($this->request->routeIs('invoices.show') && $routeInvoice?->repairTicket?->status === 'Released')
                || $this->request->routeIs('repair-orders.payment-receipt', 'repair-orders.release-receipt');

            $items[] = $this->item('Pickup & Payments', route('invoices.index', ['tab' => 'queue']), 'wallet', $onQueue, 'paymentQueueCount');
            $items[] = $this->item('Transactions & Receipts', route('invoices.index', ['tab' => 'history']), 'receipt', $onHistory);
        }

        $items[] = $this->warranty();

        return [$this->group('Counter', $items)];
    }

    /**
     * @return list<NavGroup>
     */
    private function managerGroups(): array
    {
        $onRepairsIndex = $this->request->routeIs('repairs.index');
        $status = $this->request->query('status');
        $canRepairs = $this->canRepairs();

        return [
            $this->group('Operations', [
                $this->dashboard(),
                $this->inquiries(),
                $this->item('Technician Assignments', route('assignments.index'), 'user-check', $this->request->routeIs('assignments.*'), 'awaitingAssignmentNavCount'),
                $this->warranty(),
                $canRepairs ? $this->item('All Repair Jobs', route('repairs.index'), 'wrench',
                    ($onRepairsIndex && ! $this->request->has('status')) || $this->request->routeIs('repairs.show', 'repair-orders.*'), 'openRepairsCount') : null,
                $canRepairs ? $this->item('Intake & diagnosis', route('repairs.index', ['status' => 'diagnosis']), 'clipboard-list', $onRepairsIndex && $status === 'diagnosis') : null,
                $canRepairs ? $this->item('Awaiting customer approval', route('repairs.index', ['status' => 'Awaiting Customer Approval']), 'hourglass', $onRepairsIndex && $status === 'Awaiting Customer Approval') : null,
                $canRepairs ? $this->item('Ongoing Repairs', route('repairs.index', ['status' => 'ongoing']), 'clock', $onRepairsIndex && $status === 'ongoing') : null,
                $canRepairs ? $this->item('Ready for pickup', route('repairs.index', ['status' => 'Ready for Pickup']), 'package-check', $onRepairsIndex && $status === 'Ready for Pickup') : null,
            ]),
            $this->group('Shop Oversight', [
                $this->customers(),
                $this->canParts() ? $this->item('Parts inventory', route('parts.index'), 'package', $this->request->routeIs('parts.*'), 'lowStockCount') : null,
                $this->canInvoices() ? $this->item('Invoices & Payments', route('invoices.index'), 'receipt', $this->request->routeIs('invoices.*')) : null,
            ]),
            $this->group('Team & Reports', [
                $this->user->hasModuleAccess('Technicians') ? $this->item('Technician Workload', route('technicians.index'), 'user-round', $this->request->routeIs('technicians.*')) : null,
                $this->reports(),
                $this->user->hasModuleAccess('Customer reviews') ? $this->item('Customer reviews', route('reviews.index'), 'star', $this->request->routeIs('reviews.*')) : null,
                $this->user->hasModuleAccess('Audit trail') ? $this->item('Activity Logs', route('audit.index'), 'activity', $this->request->routeIs('audit.*')) : null,
            ]),
        ];
    }

    /**
     * @return list<NavGroup>
     */
    private function adminAndInventoryGroups(): array
    {
        $canRepairs = $this->canRepairs();

        return [
            $this->group('Work', [
                $this->dashboard(),
                $this->inquiries(),
                $this->user->can('create', RepairTicket::class) ? $this->item('Device Intake', route('repairs.create'), 'plus', $this->request->routeIs('repairs.create')) : null,
                $this->user->isAdministrator() ? $this->item('Technician Assignments', route('assignments.index'), 'user-check', $this->request->routeIs('assignments.*'), 'awaitingAssignmentNavCount') : null,
                $canRepairs ? $this->item('All Repair Jobs', route('repairs.index'), 'wrench', $this->request->routeIs('repairs.index', 'repairs.show', 'repair-orders.*'), 'openRepairsCount') : null,
                $canRepairs ? $this->item('Devices', route('devices.index'), 'smartphone', $this->request->routeIs('devices.*')) : null,
                $this->customers(),
            ]),
            $this->group('Stock', [
                $this->canParts() ? $this->item('Parts inventory', route('parts.index'), 'package', $this->request->routeIs('parts.*'), 'lowStockCount') : null,
                ! $this->user->isCashier() && $this->user->hasModuleAccess('Suppliers') ? $this->item('Suppliers', route('suppliers.index'), 'truck', $this->request->routeIs('suppliers.*')) : null,
            ]),
            $this->group('Transactions', [
                $this->canInvoices() ? $this->item('Invoices & Payments', route('invoices.index'), 'receipt', $this->request->routeIs('invoices.*')) : null,
                $this->warranty(),
            ]),
            $this->group('Team & Analytics', [
                $this->user->hasModuleAccess('Technicians') ? $this->item('Technicians', route('technicians.index'), 'user-round', $this->request->routeIs('technicians.*')) : null,
                $this->reports(),
            ]),
            $this->group('Admin', [
                $this->user->hasModuleAccess('Services') ? $this->item('Services', route('services.index'), 'tag', $this->request->routeIs('services.*')) : null,
                $this->user->hasModuleAccess('Customer reviews') ? $this->item('Customer reviews', route('reviews.index'), 'star', $this->request->routeIs('reviews.*')) : null,
                $this->user->hasModuleAccess('Users and roles') ? $this->item('Users and roles', route('users.index'), 'user-cog', $this->request->routeIs('users.*')) : null,
                $this->user->hasModuleAccess('Audit trail') ? $this->item('Audit trail', route('audit.index'), 'activity', $this->request->routeIs('audit.*')) : null,
                $this->user->hasModuleAccess('Backup and restore') ? $this->item('Backup and restore', route('backups.index'), 'database', $this->request->routeIs('backups.*')) : null,
                $this->user->hasModuleAccess('Settings') ? $this->item('Settings', route('settings.index'), 'settings', $this->request->routeIs('settings.*')) : null,
            ], collapsible: true),
        ];
    }

    /**
     * @return NavItem|null
     */
    private function dashboard(): array
    {
        return $this->item('Dashboard', route('dashboard'), 'layout-dashboard', $this->request->routeIs('dashboard'));
    }

    /**
     * @return NavItem|null
     */
    private function inquiries(): ?array
    {
        return $this->user->hasModuleAccess('Inquiries')
            ? $this->item('Inquiries', route('inquiries.index'), 'message-square', $this->request->routeIs('inquiries.*'), 'unreadInquiriesCount')
            : null;
    }

    /**
     * @return NavItem|null
     */
    private function customers(): ?array
    {
        return ! $this->user->isCashier() && $this->user->hasModuleAccess('Customers')
            ? $this->item('Customers', route('customers.index'), 'users', $this->request->routeIs('customers.*'))
            : null;
    }

    /**
     * @return NavItem|null
     */
    private function warranty(): ?array
    {
        return $this->user->hasModuleAccess('Warranty')
            ? $this->item('Warranty Claims', route('warranty.index'), 'shield-check', $this->request->routeIs('warranty.*'), 'warrantyClaimsNavCount')
            : null;
    }

    /**
     * @return NavItem|null
     */
    private function reports(): ?array
    {
        return $this->user->hasModuleAccess('Reports')
            ? $this->item('Reports', route('reports.index'), 'chart-column', $this->request->routeIs('reports.*'))
            : null;
    }

    private function canRepairs(): bool
    {
        return ! $this->user->isCashier() && $this->user->hasModuleAccess('Repairs');
    }

    private function canParts(): bool
    {
        return ! $this->user->isCashier() && $this->user->hasModuleAccess('Parts inventory');
    }

    private function canInvoices(): bool
    {
        return ! $this->user->isTechnician() && $this->user->hasModuleAccess('Job orders and invoices');
    }

    /**
     * @return NavItem
     */
    private function item(string $label, string $url, string $icon, bool $active, ?string $countKey = null): array
    {
        return ['label' => $label, 'url' => $url, 'icon' => $icon, 'active' => $active, 'badge' => $countKey ? (int) ($this->counts[$countKey] ?? 0) : 0];
    }

    /**
     * @param  list<NavItem|null>  $items
     * @return array{label: string, items: list<NavItem|null>, collapsible: bool}
     */
    private function group(string $label, array $items, bool $collapsible = false): array
    {
        return ['label' => $label, 'items' => $items, 'collapsible' => $collapsible];
    }
}
