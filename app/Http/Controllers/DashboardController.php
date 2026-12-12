<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairOrderPayment;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Services\ReportAnalyticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        public ReportAnalyticsService $reportAnalyticsService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if ($user->isAdministrator()) {
            return $this->administratorDashboard($user);
        }
        if ($user->isCashier()) {
            return $this->cashierDashboard($request, $user);
        }

        $isManager = $user->isManager();
        $isTechnician = $user->isTechnician();

        $canRepairs = $user->hasModuleAccess('Repairs');
        $canCreateRepairs = $user->can('create', RepairTicket::class);
        $canParts = $user->hasModuleAccess('Parts inventory');
        $canManageParts = $user->can('create', Part::class);
        $canSuppliers = $user->hasModuleAccess('Suppliers');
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
        $allTickets = collect();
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
                        ->orWhere('technician_id', $user->id);
                });
            }

            $closedStatuses = [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES];
            // Closed tickets pile up forever; only open ones are loaded, closed ones are counted and listed on demand.
            $allTickets = (clone $ticketsQuery)->whereNotIn('status', $closedStatuses)->get();
            $closedTickets = (clone $ticketsQuery)->whereIn('status', $closedStatuses);
            $matchingClosedTickets = (clone $closedTickets)->when($search !== '', static fn ($query) => $query->where(static function ($match) use ($search): void {
                $like = '%'.$search.'%';
                $match->where('ticket_number', 'like', $like)
                    ->orWhere('status', 'like', $like)
                    ->orWhere('quotation_status', 'like', $like)
                    ->orWhereHas('repairOrder', static fn ($order) => $order->where('reference_number', 'like', $like))
                    ->orWhereHas('customer', static fn ($customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('device', static fn ($device) => $device->where('brand_model', 'like', $like));
            }));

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
                $count = $groupName === 'Released / Closed'
                    ? (clone $matchingClosedTickets)->count()
                    : $matchingTickets->filter(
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

            if ($selectedGroup === 'Released / Closed') {
                $benchTickets = $matchingClosedTickets->reorder()->latest('id')->limit(50)->get();
                $totalInPool = $closedTickets->count();
            } else {
                $benchTickets = $matchingTickets->filter($inSelectedQueue)->values();
                $totalInPool = $allTickets->filter($inSelectedQueue)->count();
            }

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
                ->with(['assignedRepairs' => static fn ($query) => $query->whereNotIn('status', [RepairTicket::STATUS_RELEASED, ...RepairTicket::RETURN_STATUSES])])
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

        // Manager payment and transaction monitoring
        $paymentQueue = collect();
        $releaseQueue = collect();
        $todayTransactions = collect();
        $paymentsTodayTotal = 0.0;
        $outstandingPaymentsTotal = 0.0;

        if ($canInvoices) {
            $invoiceRelations = ['customer', 'repairTicket.device', 'repairTicket.repairOrder', 'repairTicket.quotations', 'approvedQuotation', 'processedBy'];
            // Payment and release queues only hold devices that are still in the shop.
            $allInvoices = Invoice::query()
                ->with($invoiceRelations)
                ->whereHas('repairTicket', static fn ($ticket) => $ticket->whereNull('released_at'))
                ->latest('id')
                ->get();

            $paymentQueue = $allInvoices->filter(
                static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForPayment())
            )->values();

            $outstandingPaymentsTotal = (float) $paymentQueue->sum('total_due');

            $releaseQueue = $allInvoices->filter(
                static fn (Invoice $inv): bool => (bool) ($inv->repairTicket?->isEligibleForRelease())
            )->values();

            $todayTransactions = Invoice::query()
                ->with($invoiceRelations)
                ->where('payment_status', 'Paid')
                ->whereDate('paid_at', today())
                ->latest('id')
                ->get();
            $paymentsTodayTotal = (float) $todayTransactions->sum('total_due');
        }

        $activeRepairs = $allTickets->reject(
            static fn (RepairTicket $t): bool => in_array($t->status, RepairTicket::statusesOutsideActiveRepairWork(), true)
        );

        $incomeSeries = $canReports ? $this->reportAnalyticsService->getIncomeSeries('ytd') : [];
        $ytdIncomeTotal = round(array_sum(array_column($incomeSeries, 'amount')), 2);

        return view('staff.dashboard', [
            'ordersReceivedToday' => $canReports ? RepairOrder::query()->whereDate('created_at', today())->count()
                + RepairTicket::query()->whereNull('repair_order_id')->whereDate('created_at', today())->count() : null,
            'devicesReceivedToday' => $canReports ? RepairTicketDevice::query()->whereHas('repairTicket', fn ($query) => $query->whereDate('created_at', today()))->count()
                + RepairTicket::query()->whereDoesntHave('ticketDevices')->whereDate('created_at', today())->count() : null,
            'paymentTransactionsToday' => $todayTransactions->unique(fn (Invoice $invoice): string => $invoice->repair_order_payment_id
                ? 'payment-'.$invoice->repair_order_payment_id : 'invoice-'.$invoice->id)->count(),
            'isManager' => $isManager,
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
            'activeRepairCount' => $activeRepairs->count(),
            'overdueRepairCount' => $activeRepairs->filter(static fn (RepairTicket $t): bool => $t->isRepairOverdue())->count(),
            'readyForPickupCount' => $allTickets->filter(static fn (RepairTicket $t): bool => $t->isReadyForPickup())->count(),
            'benchDueCount' => $assignedRepairTickets->filter(
                static fn (RepairTicket $t): bool => $t->isRepairOverdue() || ($t->due_date?->isToday() ?? false)
            )->count(),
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
            'paymentsTodayTotal' => $paymentsTodayTotal,
            'outstandingPaymentsTotal' => $outstandingPaymentsTotal,
            'incomeSeries' => $incomeSeries,
            'ytdIncomeTotal' => $ytdIncomeTotal,
            'dailyRevenue' => $canReports ? $this->reportAnalyticsService->paidRevenueByDay(today()) : [],
        ]);
    }

    private function cashierDashboard(Request $request, User $user): View
    {
        $filter = $request->query('pickup');
        $filter = in_array($filter, ['unpaid', 'paid', 'released'], true) ? $filter : 'all';
        $releasedToday = $filter === 'released' && $request->query('when') === 'today';
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 120) : '';
        $canInvoices = $user->can('viewAny', Invoice::class);
        $today = today();
        $day = [$today, $today->copy()->addDay()];

        $queue = collect();
        $metrics = [];
        $recent = collect();
        if ($canInvoices) {
            $counter = RepairTicket::query()->atPickupCounter();
            $handedOver = RepairTicket::query()->whereNotNull('released_at');
            $handedOverToday = (clone $handedOver)->where('released_at', '>=', $day[0])->where('released_at', '<', $day[1]);
            $settled = Invoice::query()->where('payment_status', 'Paid')->whereNotNull('paid_at');
            $metrics = [
                'Ready for Pickup' => [(clone $counter)->whereHas('invoice', fn (Builder $invoice) => $invoice->where('payment_status', '!=', 'Paid'))->count(), route('dashboard', ['pickup' => 'unpaid']).'#pickup-queue'],
                'Awaiting Release' => [(clone $counter)->whereHas('invoice', fn (Builder $invoice) => $invoice->where('payment_status', 'Paid'))->count(), route('dashboard', ['pickup' => 'paid']).'#pickup-queue'],
                "Today's Collections" => ['₱'.number_format((float) (clone $settled)->where('paid_at', '>=', $day[0])->where('paid_at', '<', $day[1])->sum('total_due'), 2), route('invoices.index', ['tab' => 'history', 'when' => 'today'])],
                'Released Today' => [$handedOverToday->count(), route('dashboard', ['pickup' => 'released', 'when' => 'today']).'#pickup-queue'],
            ];

            $query = RepairTicket::query()->with(['customer', 'device', 'ticketDevices.device', 'invoice', 'repairOrder', 'orderRelease']);
            if ($filter === 'released') {
                $query->whereNotNull('released_at');
                if ($releasedToday) {
                    $query->where('released_at', '>=', $day[0])->where('released_at', '<', $day[1]);
                }
            } elseif ($filter === 'all') {
                $query->where(fn (Builder $jobs) => $jobs->atPickupCounter()->orWhere(fn (Builder $released) => $released->whereNotNull('released_at')));
            } else {
                $query->atPickupCounter()->whereHas('invoice', fn (Builder $invoice) => $invoice->where('payment_status', $filter === 'paid' ? '=' : '!=', 'Paid'));
            }

            if ($search !== '') {
                $pattern = '%'.mb_strtolower($search).'%';
                $query->where(fn (Builder $jobs) => $jobs->whereRaw('LOWER(ticket_number) LIKE ?', [$pattern])
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('device', fn (Builder $device) => $device->whereRaw('LOWER(brand_model) LIKE ?', [$pattern]))
                    ->orWhereHas('ticketDevices.device', fn (Builder $device) => $device->whereRaw('LOWER(brand_model) LIKE ?', [$pattern]))
                    ->orWhereHas('invoice', fn (Builder $invoice) => $invoice->whereRaw('LOWER(invoice_number) LIKE ?', [$pattern]))
                    ->orWhereHas('repairOrder', fn (Builder $order) => $order->whereRaw('LOWER(reference_number) LIKE ?', [$pattern])));
            }

            $queue = $query->orderByRaw('CASE WHEN released_at IS NULL THEN 0 ELSE 1 END')
                ->latest('released_at')->latest('id')->paginate(12)->withQueryString()->fragment('pickup-queue');

            $orderReceipts = RepairOrderPayment::query()->whereHas('invoices')->with('order.customer')
                ->withSum('invoices', 'total_due')->latest()->latest('id')->limit(5)->get()
                ->map(fn (RepairOrderPayment $payment) => [
                    'reference' => $payment->receiptNumber(),
                    'customer' => $payment->order->customer?->name,
                    'method' => $payment->payment_method,
                    'amount' => $payment->invoices_sum_total_due,
                    'date' => $payment->created_at,
                    'url' => route('repair-orders.payment-receipt', [$payment->order, $payment]),
                ]);
            $invoiceReceipts = $settled->whereNull('repair_order_payment_id')->with('customer')->latest('paid_at')->latest('id')->limit(5)->get()
                ->map(fn (Invoice $invoice) => [
                    'reference' => $invoice->invoice_number,
                    'customer' => $invoice->customer?->name,
                    'method' => $invoice->payment_method,
                    'amount' => $invoice->total_due,
                    'date' => $invoice->paid_at,
                    'url' => route('invoices.show', $invoice),
                ]);
            $recent = $orderReceipts->concat($invoiceReceipts)->sortByDesc('date')->take(5);
        }

        return view('staff.cashier-dashboard', [
            'canInvoices' => $canInvoices,
            'metrics' => $metrics,
            'queue' => $queue,
            'filter' => $filter,
            'releasedToday' => $releasedToday,
            'search' => $search,
            'recent' => $recent,
            'canInquiries' => $user->hasModuleAccess('Inquiries'),
            'canWarranty' => $user->hasModuleAccess('Warranty'),
            'pendingInquiries' => $user->hasModuleAccess('Inquiries')
                ? Inquiry::query()->whereIn('status', [Inquiry::STATUS_NEW, Inquiry::STATUS_WAITING_FOR_STAFF])->count() : null,
            'pendingWarrantyClaims' => $user->hasModuleAccess('Warranty')
                ? WarrantyClaim::query()->whereNotIn('status', WarrantyClaim::CLOSED_STATUSES)->count() : null,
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
            'dailyRevenue' => $this->reportAnalyticsService->paidRevenueByDay($today),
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
        ]);

        $code = trim($validated['code']);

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

            return redirect()->route('parts.index', ['q' => $part->code]);
        }

        return back()->with('error_message', "No ticket or part matches code '{$code}'.");
    }
}
