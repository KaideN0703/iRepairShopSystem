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
        $openCount = 0;
        $readyCount = 0;
        $declinedCount = 0;
        $pendingDiagCount = 0;
        $awaitingApprovalCount = 0;
        $awaitingAssignmentCount = 0;
        $inProgressCount = 0;
        $onHoldCount = 0;
        $myRegisteredCount = 0;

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
            $myRegisteredCount = $allTickets->count();

            $groupDefinitions = [
                'Pending' => [
                    'color' => '#F5A623',
                    'desc' => 'Intake & diagnosis',
                    'statuses' => [
                        RepairTicket::STATUS_RECEIVED,
                        RepairTicket::STATUS_DIAGNOSING,
                    ],
                ],
                'Approval' => [
                    'color' => '#7C3AED',
                    'desc' => 'Estimate & assignment',
                    'statuses' => [
                        RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                        RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
                    ],
                ],
                'Ongoing' => [
                    'color' => '#111111',
                    'desc' => 'Active repair & hold',
                    'statuses' => [
                        RepairTicket::STATUS_ASSIGNED,
                        RepairTicket::STATUS_IN_PROGRESS,
                        RepairTicket::STATUS_QUALITY_CHECK,
                        RepairTicket::STATUS_ON_HOLD,
                    ],
                ],
                'Ready for Pickup' => [
                    'color' => '#2E7D4F',
                    'desc' => 'Ready at counter',
                    'statuses' => [
                        RepairTicket::STATUS_READY_FOR_PICKUP,
                    ],
                ],
                'Released / Closed' => [
                    'color' => '#8A8A8A',
                    'desc' => 'Released, declined, or unrepairable',
                    'statuses' => [
                        RepairTicket::STATUS_RELEASED,
                        RepairTicket::STATUS_ESTIMATE_DECLINED,
                        RepairTicket::STATUS_CANCELLED,
                        RepairTicket::STATUS_UNREPAIRABLE,
                    ],
                ],
            ];

            if (! array_key_exists($selectedGroup, $groupDefinitions)) {
                $selectedGroup = '';
            }

            foreach ($groupDefinitions as $groupName => $meta) {
                $count = $allTickets->filter(
                    static fn (RepairTicket $t): bool => in_array($t->statusGroup(), $meta['statuses'], true)
                )->count();
                $groupTiles[] = [
                    'label' => $groupName,
                    'count' => $count,
                    'color' => $meta['color'],
                    'desc' => $meta['desc'],
                    'active' => $selectedGroup === $groupName,
                ];
            }

            $pendingDiagCount = $allTickets->filter(static fn (RepairTicket $t): bool => in_array($t->statusGroup(), [RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_DIAGNOSING], true))->count();
            $awaitingApprovalCount = $allTickets->filter(static fn (RepairTicket $t): bool => $t->statusGroup() === RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL)->count();
            $awaitingAssignmentCount = $allTickets->filter(static fn (RepairTicket $t): bool => $t->statusGroup() === RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT)->count();
            $inProgressCount = $allTickets->filter(static fn (RepairTicket $t): bool => in_array($t->statusGroup(), [RepairTicket::STATUS_ASSIGNED, RepairTicket::STATUS_IN_PROGRESS, RepairTicket::STATUS_QUALITY_CHECK], true))->count();
            $onHoldCount = $allTickets->filter(static fn (RepairTicket $t): bool => $t->statusGroup() === RepairTicket::STATUS_ON_HOLD)->count();
            $readyCount = $allTickets->filter(static fn (RepairTicket $t): bool => $t->statusGroup() === RepairTicket::STATUS_READY_FOR_PICKUP)->count();
            $declinedCount = $allTickets->filter(static fn (RepairTicket $t): bool => $t->statusGroup() === RepairTicket::STATUS_ESTIMATE_DECLINED)->count();

            $openBenchBase = $allTickets->filter(
                static fn (RepairTicket $t): bool => ! $t->isClosed()
            );

            $filteredPool = $selectedGroup !== ''
                ? $allTickets->filter(
                    static fn (RepairTicket $t): bool => in_array($t->statusGroup(), $groupDefinitions[$selectedGroup]['statuses'], true)
                )
                : $openBenchBase;

            $totalInPool = $filteredPool->count();

            if ($searchLower !== '') {
                $filteredPool = $filteredPool->filter(static function (RepairTicket $t) use ($searchLower): bool {
                    $haystack = mb_strtolower(
                        $t->ticket_number.' '.$t->trackingReference().' '.($t->customer?->name ?? '').' '.($t->device?->brand_model ?? '').' '.$t->status.' '.$t->quotation_status
                    );

                    return str_contains($haystack, $searchLower);
                });
            }

            $benchTickets = $filteredPool->values();
            $openCount = $openBenchBase->count();

            if ($isTechnician) {
                $intakeDiagnosisTickets = $allTickets->filter(
                    static fn (RepairTicket $t): bool => ($t->technician_id === null || $t->received_by_user_id === $user->id || $t->diagnosed_by_user_id === $user->id)
                        && in_array($t->statusGroup(), [RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_DIAGNOSING, RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL], true)
                )->values();

                $assignedRepairTickets = $allTickets->filter(
                    static fn (RepairTicket $t): bool => $t->technician_id === $user->id && ! $t->isClosed()
                )->values();
            }

            if ($isManager || $user->isAdministrator()) {
                $awaitingAssignmentTickets = $allTickets->filter(
                    static fn (RepairTicket $t): bool => $t->hasApprovedQuotation() && $t->technician_id === null && ! $t->isClosed()
                )->values();
            }
        } else {
            $selectedGroup = '';
        }

        // Manager / Admin Technician Workload monitoring
        $technicianWorkload = collect();
        if (($isManager || $user->isAdministrator()) && $user->hasModuleAccess('Technicians')) {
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

        $lowStockPartsQuery = Part::query()
            ->orderBy('stock_quantity')
            ->orderBy('code');

        if (! $canRepairs && $canParts) {
            $lowStockPartsQuery->whereColumn('stock_quantity', '<=', 'reorder_level');
        }

        $lowStockParts = $canParts
            ? $lowStockPartsQuery->limit($canRepairs ? 5 : 10)->get()
            : collect();

        $lowStockAlertCount = $canParts
            ? Part::query()->whereColumn('stock_quantity', '<=', 'reorder_level')->count()
            : 0;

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
            'openCount' => $openCount,
            'myRegisteredCount' => $myRegisteredCount,
            'pendingDiagCount' => $pendingDiagCount,
            'awaitingApprovalCount' => $awaitingApprovalCount,
            'awaitingAssignmentCount' => $awaitingAssignmentCount,
            'inProgressCount' => $inProgressCount,
            'onHoldCount' => $onHoldCount,
            'readyCount' => $readyCount,
            'declinedCount' => $declinedCount,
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
            $order = RepairOrder::query()->where('reference_number', strtoupper($matches[1]))->first();
            if ($order !== null) {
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
