<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ReportAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        public ReportAnalyticsService $reportAnalyticsService,
        public InventoryService $inventoryService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if ($user->isAdministrator()) {
            return $this->administratorDashboard($user);
        }

        $isManager = $user->isManager();
        $isCashier = $user->isCashier();
        $isTechnician = $user->isTechnician();

        $canRepairs = ! $isCashier && $user->hasModuleAccess('Repairs');
        $canCreateRepairs = $user->can('create', RepairTicket::class);
        $canParts = ! $isCashier && $user->hasModuleAccess('Parts inventory');
        $canManageParts = $user->can('create', Part::class);
        $canSuppliers = ! $isCashier && $user->hasModuleAccess('Suppliers');
        $canInvoices = ! $isTechnician && $user->hasModuleAccess('Job orders and invoices');
        $canAudit = $user->hasModuleAccess('Audit trail');
        $canReports = $user->hasModuleAccess('Reports');

        $selectedGroup = trim((string) $request->query('group', ''));
        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $groupTiles = [];
        $benchTickets = collect();
        $intakeDiagnosisTickets = collect();
        $assignedRepairTickets = collect();
        $awaitingAssignmentTickets = collect();
        $totalInPool = 0;

        if ($canRepairs) {
            $ticketsQuery = RepairTicket::query()
                ->with(['customer', 'repairOrder', 'device', 'receivedBy', 'diagnosedBy', 'technician', 'latestQuotation', 'invoice'])
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
                ->orderBy('due_date')
                ->orderBy('ticket_number');

            if ($isTechnician) {
                $ticketsQuery->where(static function ($q) use ($user): void {
                    $q->whereNull('technician_id')
                        ->orWhere('technician_id', $user->id)
                        ->orWhere('received_by_user_id', $user->id)
                        ->orWhere('diagnosed_by_user_id', $user->id);
                });
            }

            $allTickets = $ticketsQuery->get();

            $groupDefinitions = [
                'Intake & diagnosis' => RepairTicket::INTAKE_STATUSES,
                'Awaiting customer approval' => [RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL],
                'Awaiting technician assignment' => [RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT],
                'Ongoing repairs' => RepairTicket::WORKSHOP_STATUSES,
                'Ready for Pickup' => [RepairTicket::STATUS_READY_FOR_PICKUP],
                'Released / Closed' => [
                    RepairTicket::STATUS_RELEASED,
                    RepairTicket::STATUS_ESTIMATE_DECLINED,
                    RepairTicket::STATUS_CANCELLED,
                    RepairTicket::STATUS_UNREPAIRABLE,
                ],
            ];

            $selectedGroup = match ($selectedGroup) {
                'Pending' => 'Intake & diagnosis',
                'Ongoing' => 'Ongoing repairs',
                default => $selectedGroup,
            };
            $selectedStatuses = $selectedGroup === 'Approval'
                ? [...$groupDefinitions['Awaiting customer approval'], ...$groupDefinitions['Awaiting technician assignment']]
                : ($groupDefinitions[$selectedGroup] ?? []);

            if ($selectedStatuses === []) {
                $selectedGroup = '';
            }

            $matchesSearch = static function (RepairTicket $t) use ($searchLower): bool {
                $haystack = mb_strtolower(
                    $t->ticket_number.' '.$t->trackingReference().' '.($t->customer?->name ?? '').' '.($t->device?->brand_model ?? '').' '.$t->status.' '.$t->quotation_status
                );

                return str_contains($haystack, $searchLower);
            };
            $matchingTickets = $searchLower === '' ? $allTickets : $allTickets->filter($matchesSearch);

            foreach ($groupDefinitions as $groupName => $statuses) {
                $count = $matchingTickets->filter(
                    static fn (RepairTicket $t): bool => in_array($t->statusGroup(), $statuses, true)
                )->count();
                $groupTiles[] = [
                    'label' => $groupName,
                    'count' => $count,
                    'active' => $selectedGroup === $groupName,
                ];
            }

            $inSelectedQueue = static fn (RepairTicket $ticket): bool => $selectedStatuses === []
                ? ! $ticket->isClosed()
                : in_array($ticket->statusGroup(), $selectedStatuses, true);

            $benchTickets = $matchingTickets->filter($inSelectedQueue)->values();
            $totalInPool = $allTickets->filter($inSelectedQueue)->count();

            if ($isTechnician) {
                $intakeDiagnosisTickets = (clone $ticketsQuery)->intakeQueueFor($user)->get();

                $assignedRepairTickets = $allTickets->filter(
                    static fn (RepairTicket $t): bool => $t->technician_id === $user->id && ! $t->isClosed()
                )->values();
            }

            if ($isManager) {
                $awaitingAssignmentTickets = (clone $ticketsQuery)->awaitingTechnicianAssignment()->get();
            }
        } else {
            $selectedGroup = '';
        }

        // Manager technician workload monitoring
        $technicianWorkload = collect();
        if ($isManager && $user->hasModuleAccess('Technicians')) {
            $technicianWorkload = User::query()
                ->where('role', 'Technician')
                ->where('is_active', true)
                ->with(['assignedRepairs'])
                ->orderBy('name')
                ->get()
                ->map(static function (User $tech): array {
                    $active = $tech->assignedRepairs->filter(
                        static fn (RepairTicket $t): bool => ! $t->isClosed()
                    );

                    return [
                        'id' => $tech->id,
                        'name' => $tech->name,
                        'initials' => $tech->initials(),
                        'specialty' => $tech->specialty ?: 'General Repair',
                        'active_count' => $active->count(),
                        'ready_count' => $active->filter(static fn (RepairTicket $t): bool => $t->isReadyForPickup())->count(),
                    ];
                });
        }

        $recentActivity = $canAudit
            ? AuditLog::query()
                ->where('category', 'user')
                ->latest('id')
                ->limit(6)
                ->get()
            : collect();

        $lowStockPartsQuery = Part::query()->atReorderLevel()
            ->orderBy('stock_quantity')
            ->orderBy('code');

        $lowStockAlertCount = $canParts ? (clone $lowStockPartsQuery)->count() : 0;
        $lowStockParts = $canParts ? $lowStockPartsQuery->limit($canRepairs ? 5 : 10)->get() : collect();

        $outOfStockCount = $canParts
            ? Part::query()->where('stock_quantity', '<=', 0)->count()
            : 0;

        $batteryUnits = $canParts
            ? (int) Part::query()->where('category', Part::CATEGORY_BATTERY)->sum('stock_quantity')
            : 0;

        $lcdUnits = $canParts
            ? (int) Part::query()->where('category', Part::CATEGORY_LCD)->sum('stock_quantity')
            : 0;

        $totalPartsCount = $canParts ? Part::query()->count() : 0;
        $recentStockMovements = (! $canRepairs && $canParts)
            ? StockMovement::query()->latest('id')->limit(6)->get()
            : collect();

        // Cashier & Manager payment/transaction monitoring
        $paymentQueue = collect();
        $releaseQueue = collect();
        $todayTransactions = collect();
        $paymentsReceivedTotal = 0.0;
        $paymentsTodayTotal = 0.0;
        $outstandingPaymentsTotal = 0.0;

        if ($canInvoices) {
            $allInvoices = Invoice::query()
                ->with(['customer', 'repairTicket.device', 'repairTicket.repairOrder', 'repairTicket.quotations', 'approvedQuotation', 'processedBy'])
                ->latest('id')
                ->get();

            $paymentQueue = $allInvoices->filter(
                static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForPayment())
            )->values();

            $outstandingPaymentsTotal = (float) $paymentQueue->sum('total_due');

            $releaseQueue = $allInvoices->filter(
                static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForRelease())
            )->values();

            if ($isCashier && $searchLower !== '') {
                $paymentQueue = $paymentQueue->filter(static function (Invoice $inv) use ($searchLower): bool {
                    $hay = mb_strtolower(
                        $inv->invoice_number.' '.($inv->repairTicket?->ticket_number ?? '').' '.($inv->repairTicket?->trackingReference() ?? '').' '.($inv->customer?->name ?? '').' '.($inv->repairTicket?->device?->brand_model ?? '')
                    );

                    return str_contains($hay, $searchLower);
                })->values();
            }

            $paidInvoices = $allInvoices->filter(static fn (Invoice $inv): bool => $inv->isPaid());
            $paymentsReceivedTotal = (float) $paidInvoices->sum('total_due');
            $todayTransactions = $paidInvoices
                ->filter(static fn (Invoice $inv): bool => $inv->paid_at !== null && $inv->paid_at->isToday())
                ->values();
            $paymentsTodayTotal = (float) $todayTransactions->sum('total_due');
        }

        $incomeSeries = $canReports ? $this->reportAnalyticsService->getIncomeSeries('ytd') : [];
        $ytdTotalThousands = $canReports ? (int) round(array_sum(array_column($incomeSeries, 'thousands'))) : 0;
        $maxIncome = $canReports && $incomeSeries !== [] ? max(1.0, ...array_column($incomeSeries, 'thousands')) : 1.0;

        return view('staff.dashboard', [
            'ordersReceivedToday' => $canReports ? RepairOrder::query()->whereDate('created_at', today())->count()
                + RepairTicket::query()->whereNull('repair_order_id')->whereDate('created_at', today())->count() : null,
            'devicesReceivedToday' => $canReports ? RepairTicketDevice::query()->whereHas('repairTicket', fn ($query) => $query->whereDate('created_at', today()))->count()
                + RepairTicket::query()->whereDoesntHave('ticketDevices')->whereDate('created_at', today())->count() : null,
            'paymentTransactionsToday' => $todayTransactions->unique(fn (Invoice $invoice): string => $invoice->repair_order_payment_id
                ? 'payment-'.$invoice->repair_order_payment_id : 'invoice-'.$invoice->id)->count(),
            'isManager' => $isManager,
            'isCashier' => $isCashier,
            'isTechnician' => $isTechnician,
            'canRepairs' => $canRepairs,
            'canCreateRepairs' => $canCreateRepairs,
            'canParts' => $canParts,
            'canManageParts' => $canManageParts,
            'canSuppliers' => $canSuppliers,
            'canInvoices' => $canInvoices,
            'canAudit' => $canAudit,
            'canReports' => $canReports,
            'groupTiles' => $groupTiles,
            'selectedGroup' => $selectedGroup,
            'search' => $search,
            'benchTickets' => $benchTickets,
            'intakeDiagnosisTickets' => $intakeDiagnosisTickets,
            'assignedRepairTickets' => $assignedRepairTickets,
            'awaitingAssignmentTickets' => $awaitingAssignmentTickets,
            'totalInPool' => $totalInPool,
            'technicianWorkload' => $technicianWorkload,
            'recentActivity' => $recentActivity,
            'lowStockParts' => $lowStockParts,
            'lowStockAlertCount' => $lowStockAlertCount,
            'outOfStockCount' => $outOfStockCount,
            'batteryUnits' => $batteryUnits,
            'lcdUnits' => $lcdUnits,
            'totalPartsCount' => $totalPartsCount,
            'recentStockMovements' => $recentStockMovements,
            'paymentQueue' => $paymentQueue,
            'releaseQueue' => $releaseQueue,
            'todayTransactions' => $todayTransactions,
            'paymentsReceivedTotal' => $paymentsReceivedTotal,
            'paymentsTodayTotal' => $paymentsTodayTotal,
            'outstandingPaymentsTotal' => $outstandingPaymentsTotal,
            'incomeSeries' => $incomeSeries,
            'ytdTotalThousands' => $ytdTotalThousands,
            'maxIncome' => $maxIncome,
        ]);
    }

    private function administratorDashboard(User $user): View
    {
        $today = today();
        $tomorrow = $today->copy()->addDay();
        $statusTotals = RepairTicket::query()->toBase()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        $repairStatusCounts = [];
        foreach ($statusTotals->except(RepairTicket::statusesOutsideActiveRepairWork()) as $status => $count) {
            $canonical = RepairTicket::canonicalStatus($status);
            $repairStatusCounts[$canonical] = ($repairStatusCounts[$canonical] ?? 0) + (int) $count;
        }
        arsort($repairStatusCounts, SORT_NUMERIC);

        $devicesReceivedToday = RepairTicketDevice::query()
            ->whereHas('repairTicket', fn ($query) => $query->where('created_at', '>=', $today)->where('created_at', '<', $tomorrow))
            ->count()
            + RepairTicket::query()->whereDoesntHave('ticketDevices')
                ->where('created_at', '>=', $today)->where('created_at', '<', $tomorrow)->count();

        $recentRepairs = RepairTicket::query()
            ->with(['device:id,brand_model', 'ticketDevices:id,repair_ticket_id,device_id', 'ticketDevices.device:id,brand_model'])
            ->latest()
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'ticket_number', 'device_id', 'status', 'due_date', 'due_label']);

        $revenue = $this->reportAnalyticsService->paidRevenueOverview($today);

        return view('staff.admin-dashboard', [
            'canCreateRepairs' => $user->can('create', RepairTicket::class),
            'activeRepairCount' => array_sum($repairStatusCounts),
            'readyForPickupCount' => (int) $statusTotals->only(RepairTicket::storedStatusesFor(RepairTicket::STATUS_READY_FOR_PICKUP))->sum(),
            'repairStatusCounts' => $repairStatusCounts,
            'devicesReceivedToday' => $devicesReceivedToday,
            'revenueToday' => $revenue['today'],
            'monthlyRevenue' => $revenue['months'],
            'revenueYear' => $today->year,
            'overdueCount' => RepairTicket::query()->overdue()->count(),
            'awaitingAssignmentCount' => RepairTicket::query()->awaitingTechnicianAssignment()->count(),
            'lowStockAlertCount' => Part::query()->atReorderLevel()->count(),
            'recentRepairs' => $recentRepairs,
        ]);
    }

    public function scanLookup(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'mode' => ['nullable', 'string', 'in:lookup,in,out'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        $code = trim($validated['code']);
        $mode = $validated['mode'] ?? 'lookup';
        $qty = max(1, (int) ($validated['qty'] ?? 1));

        if (preg_match('/^(REP-[A-Z0-9-]+)$/i', $code, $matches) === 1) {
            $orderRef = strtoupper($matches[1]);
            $order = RepairOrder::query()->with('jobs')->where('reference_number', $orderRef)->first();
            if ($order !== null) {
                $canViewOrder = $order->jobs->contains(fn (RepairTicket $job): bool => $user->can('view', $job))
                    || ($user->isCashier() && $user->can('viewAny', Invoice::class));

                if (! $canViewOrder) {
                    return back()->with('error_message', "Your role does not have access to repair order {$orderRef}.");
                }

                return to_route('repair-orders.show', $order);
            }
        }

        if (preg_match('/((?:RS-\d+|JOB-\d+-\d+))/i', $code, $matches) === 1) {
            $ticketNum = strtoupper($matches[1]);
            $ticket = RepairTicket::query()->with('invoice')->whereRaw('UPPER(ticket_number) = ?', [$ticketNum])->first();

            if ($user->isCashier()) {
                if ($ticket !== null && $ticket->invoice !== null && $user->can('view', $ticket->invoice)) {
                    return redirect()->route('invoices.show', $ticket->invoice);
                }

                return back()->with('error_message', "Ticket {$ticketNum} is not eligible in the Cashier payment queue yet.");
            }

            if (! $user->hasModuleAccess('Repairs')) {
                return back()->with('error_message', 'Your role does not have access to repair tickets.');
            }

            if ($ticket !== null) {
                if (! $user->can('view', $ticket)) {
                    return back()->with('error_message', "Ticket {$ticketNum} is assigned to another technician.");
                }

                return redirect()->route('repairs.show', $ticket);
            }
        }

        $part = Part::findByScanCode($code);
        if ($part) {
            if ($user->isCashier() || ! $user->hasModuleAccess('Parts inventory')) {
                return back()->with('error_message', 'Your role does not have access to parts inventory.');
            }

            if ($mode === 'in' || $mode === 'out') {
                if (! $user->can('update', $part)) {
                    return back()->with('error_message', 'Your role has read-only access to parts inventory and cannot adjust stock.');
                }

                if ($mode === 'out' && $part->stock_quantity < $qty) {
                    return back()->with('error_message', "Cannot stock out {$qty} — only {$part->stock_quantity} left for {$part->name}.");
                }

                $updated = $this->inventoryService->adjustStock($part, $mode, $qty, $user);
                $verb = $mode === 'in' ? 'Stocked in' : 'Stocked out';

                return redirect()
                    ->route('parts.index')
                    ->with('status_message', "{$verb} {$qty} x {$updated->name}. Now {$updated->stock_quantity} in stock.");
            }

            return redirect()->route('parts.index', ['q' => $part->code]);
        }

        return back()->with('error_message', "No ticket or part matches code '{$code}'.");
    }
}
