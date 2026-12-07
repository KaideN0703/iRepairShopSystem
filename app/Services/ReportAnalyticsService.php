<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\RepairTicketPart;
use App\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonInterface;

class ReportAnalyticsService
{
    /**
     * @return array{
     *   tiles: list<array{n: string|int, label: string}>,
     *   heads: list<string>,
     *   rows: list<list<string>>,
     *   periods?: list<array{key: string, label: string, active: bool}>
     * }
     */
    public function buildReportTab(string $tab, string $period = 'ytd'): array
    {
        return match ($tab) {
            'Technician performance' => $this->technicianReport(),
            'Inventory' => $this->inventoryReport(),
            'Low-stock parts' => $this->lowStockReport(),
            'Stock movements' => $this->stockMovementsReport(),
            'Parts usage per repair' => $this->partsUsagePerRepairReport(),
            'Best-selling parts' => $this->bestSellingPartsReport(),
            'Damaged & returned parts' => $this->damagedAndReturnedReport(),
            'Inventory valuation' => $this->inventoryValuationReport(),
            'Cost & selling prices' => $this->costAndSellingPricesReport(),
            'Income' => $this->incomeReport($period),
            'Customers' => $this->customersReport(),
            'Analytics' => $this->analyticsReport(),
            default => $this->repairsReport(),
        };
    }

    /**
     * Monthly income from settled invoices, one row per calendar month in the period (months without payments show ₱0).
     *
     * @return list<array{month: string, month_number: int, year: int, amount: float, isLatest: bool}>
     */
    public function getIncomeSeries(string $period = 'ytd'): array
    {
        $currentMonth = now()->startOfMonth();
        $firstMonth = match ($period) {
            '3m' => $currentMonth->copy()->subMonths(2),
            '6m' => $currentMonth->copy()->subMonths(5),
            default => $currentMonth->copy()->startOfYear(),
        };

        $totalsByMonth = Invoice::query()
            ->where('payment_status', 'Paid')
            ->where('paid_at', '>=', $firstMonth)
            ->where('paid_at', '<', $currentMonth->copy()->addMonth())
            ->get(['paid_at', 'total_due'])
            ->groupBy(static fn (Invoice $invoice): string => $invoice->paid_at->format('Y-m'))
            ->map(static fn ($invoices): float => round((float) $invoices->sum('total_due'), 2));

        $series = [];
        for ($month = $firstMonth->copy(); $month->lte($currentMonth); $month->addMonth()) {
            $series[] = [
                'month' => $month->format('M'),
                'month_number' => (int) $month->format('n'),
                'year' => (int) $month->format('Y'),
                'amount' => $totalsByMonth->get($month->format('Y-m'), 0.0),
                'isLatest' => $month->equalTo($currentMonth),
            ];
        }

        return $series;
    }

    /**
     * Short peso label for chart bars, e.g. ₱850 or ₱12.5k.
     */
    public static function compactPeso(float $amount): string
    {
        return $amount >= 1000
            ? '₱'.rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.').'k'
            : '₱'.number_format($amount);
    }

    /**
     * Paid invoice totals for each of the last $days calendar days, ending today (days without payments show ₱0).
     *
     * @return list<array{date: string, amount: float}>
     */
    public function paidRevenueByDay(CarbonInterface $today, int $days = 30): array
    {
        $lastDay = $today->copy()->startOfDay();
        $firstDay = $lastDay->copy()->subDays($days - 1);

        $totalsByDay = Invoice::query()
            ->where('payment_status', 'Paid')
            ->where('paid_at', '>=', $firstDay)
            ->where('paid_at', '<', $lastDay->copy()->addDay())
            ->get(['paid_at', 'total_due'])
            ->groupBy(static fn (Invoice $invoice): string => $invoice->paid_at->toDateString())
            ->map(static fn ($invoices): float => round((float) $invoices->sum('total_due'), 2));

        $series = [];
        for ($day = $firstDay->copy(); $day->lte($lastDay); $day->addDay()) {
            $series[] = [
                'date' => $day->toDateString(),
                'amount' => $totalsByDay->get($day->toDateString(), 0.0),
            ];
        }

        return $series;
    }

    /**
     * @return array{today: float, months: list<array{label: string, amount: float}>}
     */
    public function paidRevenueOverview(CarbonInterface $today): array
    {
        $yearStart = $today->copy()->startOfYear();
        $query = Invoice::query()->toBase()
            ->where('payment_status', 'Paid')
            ->where('paid_at', '>=', $yearStart)
            ->where('paid_at', '<', $today->copy()->addDay())
            ->selectRaw('SUM(CASE WHEN paid_at >= ? THEN total_due ELSE 0 END) AS today_total', [$today]);

        $months = [];
        for ($month = 1; $month <= $today->month; $month++) {
            $start = $yearStart->copy()->addMonths($month - 1);
            $months['month_'.$month] = $start->format('M');
            $query->selectRaw(
                "SUM(CASE WHEN paid_at >= ? AND paid_at < ? THEN total_due ELSE 0 END) AS month_{$month}",
                [$start, $start->copy()->addMonth()]
            );
        }

        $totals = $query->first();
        $series = [];
        foreach ($months as $column => $label) {
            $series[] = ['label' => $label, 'amount' => round((float) ($totals->{$column} ?? 0), 2)];
        }

        return ['today' => round((float) ($totals->today_total ?? 0), 2), 'months' => $series];
    }

    /**
     * @param  list<string>  $heads
     * @param  list<list<string>>  $rows
     */
    public function toCsv(array $heads, array $rows): string
    {
        $escape = static function (string $cell): string {
            if ($cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $cell = "'".$cell;
            }

            return '"'.str_replace('"', '""', $cell).'"';
        };
        $lines = [implode(',', array_map($escape, $heads))];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(static fn ($val): string => $escape((string) $val), $row));
        }

        return implode("\n", $lines);
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function repairsReport(): array
    {
        $registeredOrders = RepairOrder::query()->count() + RepairTicket::query()->whereNull('repair_order_id')->count();
        $jobs = RepairTicket::query()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $devicesReceived = RepairTicketDevice::query()->count() + RepairTicket::query()->whereDoesntHave('ticketDevices')->count();
        $devicesReleased = RepairTicket::query()->whereNotNull('released_at')->orWhere('status', RepairTicket::STATUS_RELEASED)->count();
        $rows = [];
        foreach (RepairTicket::CONTROLLED_STATUSES as $status) {
            $rows[] = [RepairTicket::workflowStepLabel($status), (string) $jobs->only(RepairTicket::storedStatusesFor($status))->sum()];
        }

        return [
            'tiles' => [
                ['n' => $registeredOrders, 'label' => 'Repair orders received'],
                ['n' => $devicesReceived, 'label' => 'Devices received'],
                ['n' => RepairTicket::query()->whereNotNull('completed_at')->whereNotIn('status', [RepairTicket::STATUS_CANCELLED, RepairTicket::STATUS_UNREPAIRABLE, RepairTicket::STATUS_ESTIMATE_DECLINED])->count(), 'label' => 'Repair jobs completed'],
                ['n' => $devicesReleased, 'label' => 'Device handovers'],
                ['n' => RepairTicket::query()->whereIn('status', RepairTicket::RETURN_STATUSES)->whereNull('released_at')->count(), 'label' => 'Awaiting return'],
            ],
            'heads' => ['Repair status', 'Device jobs'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function technicianReport(): array
    {
        $techs = User::query()
            ->where('role', 'Technician')
            ->where('is_active', true)
            ->with(['assignedRepairs', 'diagnosedRepairs'])
            ->orderBy('name')
            ->get();

        $openAssigned = RepairTicket::query()
            ->whereNotNull('technician_id')
            ->whereNotIn('status', [
                RepairTicket::STATUS_RELEASED,
                RepairTicket::STATUS_ESTIMATE_DECLINED,
                RepairTicket::STATUS_CANCELLED,
                RepairTicket::STATUS_UNREPAIRABLE,
                'Completed',
                'Declined / Closed',
            ])
            ->count();

        $releasedTotal = RepairTicket::query()->where('status', RepairTicket::STATUS_RELEASED)->count();

        $rows = $techs->map(static function (User $tech): array {
            $open = $tech->assignedRepairs->filter(static fn (RepairTicket $t): bool => ! $t->isClosed() && ! $t->isReadyForPickup())->count();
            $ready = $tech->assignedRepairs->filter(static fn (RepairTicket $t): bool => $t->isReadyForPickup())->count();
            $released = $tech->assignedRepairs->where('status', RepairTicket::STATUS_RELEASED)->count();

            return [$tech->name, (string) $open, (string) $ready, (string) $released];
        })->all();

        return [
            'tiles' => [
                ['n' => $techs->count(), 'label' => 'Active technicians'],
                ['n' => $openAssigned, 'label' => 'Assigned repairs'],
                ['n' => $releasedTotal, 'label' => 'Released'],
            ],
            'heads' => ['Technician', 'In repair', 'Ready for pickup', 'Released'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function inventoryReport(): array
    {
        $parts = Part::query()->orderBy('category')->orderBy('code')->get();
        $lowCount = $parts->filter(static fn (Part $p): bool => $p->isLowStock())->count();
        $costValuation = $parts->sum(static fn (Part $p): float => $p->costInventoryValue());
        $retailValuation = $parts->sum(static fn (Part $p): float => $p->retailInventoryValue());

        $rows = $parts->map(static fn (Part $p): array => [
            $p->code,
            $p->name,
            $p->category,
            $p->bin_location ?? '—',
            (string) $p->stock_quantity,
            (string) $p->reorder_level,
            $p->statusLabel(),
            '₱'.number_format($p->costInventoryValue(), 2),
            '₱'.number_format($p->retailInventoryValue(), 2),
        ])->all();

        return [
            'tiles' => [
                ['n' => $parts->count(), 'label' => 'Active parts'],
                ['n' => $lowCount, 'label' => 'At or below reorder'],
                ['n' => '₱'.number_format($costValuation, 2), 'label' => 'Cost valuation'],
                ['n' => '₱'.number_format($retailValuation, 2), 'label' => 'Retail valuation'],
            ],
            'heads' => ['SKU', 'Part', 'Category', 'Bin', 'In stock', 'Reorder at', 'Status', 'Cost value', 'Retail value'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function lowStockReport(): array
    {
        $parts = Part::query()
            ->with('supplier')
            ->orderBy('stock_quantity')
            ->orderBy('name')
            ->get()
            ->filter(static fn (Part $p): bool => $p->isLowStock())
            ->values();

        $outOfStock = $parts->where('stock_quantity', 0)->count();
        $requested = $parts->where('reorder_requested', true)->count();

        $rows = $parts->map(static fn (Part $p): array => [
            $p->code,
            $p->name,
            $p->category,
            (string) $p->stock_quantity,
            (string) $p->reorder_level,
            $p->supplier_name ?? '—',
            $p->supplier?->contact_number ?? '—',
            $p->reorder_requested ? 'Requested' : 'Needs reorder',
        ])->all();

        return [
            'tiles' => [
                ['n' => $parts->count(), 'label' => 'Low-stock parts'],
                ['n' => $outOfStock, 'label' => 'Out of stock'],
                ['n' => $requested, 'label' => 'Reorder requested'],
            ],
            'heads' => ['SKU', 'Part', 'Category', 'In stock', 'Reorder at', 'Supplier', 'Contact', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function stockMovementsReport(): array
    {
        $totalMovements = StockMovement::query()->count();
        $inQty = (int) StockMovement::query()
            ->whereIn('type', [StockMovement::TYPE_IN, StockMovement::TYPE_MANUAL_IN, StockMovement::TYPE_RETURNED])
            ->sum('quantity');
        $outQty = (int) StockMovement::query()
            ->whereIn('type', [StockMovement::TYPE_OUT, StockMovement::TYPE_USED, StockMovement::TYPE_DAMAGED])
            ->sum('quantity');

        // Include signed balance deltas from physical stock counts and manual adjustments
        $deltaRows = StockMovement::query()
            ->whereIn('type', [StockMovement::TYPE_ADJUSTMENT, StockMovement::TYPE_STOCK_COUNT])
            ->whereNotNull('balance_before')
            ->whereNotNull('balance_after')
            ->get(['balance_before', 'balance_after']);

        foreach ($deltaRows as $deltaRow) {
            $diff = (int) $deltaRow->balance_after - (int) $deltaRow->balance_before;
            if ($diff > 0) {
                $inQty += $diff;
            } elseif ($diff < 0) {
                $outQty += abs($diff);
            }
        }

        $movements = StockMovement::query()
            ->with(['user'])
            ->latest('id')
            ->limit(150)
            ->get();

        $rows = $movements->map(static fn (StockMovement $m): array => [
            $m->created_at?->format('M j, Y g:i A') ?? '—',
            $m->part_name,
            $m->typeLabel(),
            (string) $m->quantity,
            ($m->balance_before !== null && $m->balance_after !== null) ? "{$m->balance_before} → {$m->balance_after}" : '—',
            $m->reason ?? '—',
            $m->ticket_number ?? '—',
            $m->user?->name ?? 'System',
        ])->all();

        return [
            'tiles' => [
                ['n' => $totalMovements, 'label' => 'Movements logged'],
                ['n' => $inQty, 'label' => 'Units added'],
                ['n' => $outQty, 'label' => 'Units deducted'],
            ],
            'heads' => ['Date', 'Part', 'Type', 'Qty', 'Balance', 'Reason', 'Ticket', 'User'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function partsUsagePerRepairReport(): array
    {
        $totals = RepairTicketPart::query()
            ->selectRaw('COALESCE(SUM(quantity), 0) as total_units')
            ->selectRaw('COALESCE(SUM(quantity * unit_price), 0) as total_revenue')
            ->selectRaw('COALESCE(SUM(quantity * (unit_price - unit_cost)), 0) as total_profit')
            ->first();

        $totalUnits = (int) ($totals?->total_units ?? 0);
        $totalRevenue = (float) ($totals?->total_revenue ?? 0);
        $totalProfit = (float) ($totals?->total_profit ?? 0);

        $ticketParts = RepairTicketPart::query()
            ->with(['repairTicket.device', 'repairTicket.technician'])
            ->latest('id')
            ->limit(150)
            ->get();

        $rows = $ticketParts->map(static fn (RepairTicketPart $tp): array => [
            $tp->repairTicket?->ticket_number ?? '—',
            $tp->repairTicket?->device?->brand_model ?? '—',
            $tp->repairTicket?->technician?->name ?? 'Unassigned',
            $tp->part_name,
            (string) $tp->quantity,
            '₱'.number_format((float) $tp->unit_cost, 2),
            '₱'.number_format((float) $tp->unit_price, 2),
            '₱'.number_format($tp->lineProfit(), 2),
        ])->all();

        return [
            'tiles' => [
                ['n' => $totalUnits, 'label' => 'Parts consumed'],
                ['n' => '₱'.number_format($totalRevenue, 2), 'label' => 'Billed parts total'],
                ['n' => '₱'.number_format($totalProfit, 2), 'label' => 'Gross part margin'],
            ],
            'heads' => ['Ticket', 'Device', 'Technician', 'Part', 'Qty', 'Unit cost', 'Selling price', 'Line margin'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function damagedAndReturnedReport(): array
    {
        $movements = StockMovement::query()
            ->with(['user'])
            ->whereIn('type', [StockMovement::TYPE_DAMAGED, StockMovement::TYPE_RETURNED])
            ->latest('id')
            ->get();

        $damaged = $movements->where('type', StockMovement::TYPE_DAMAGED);
        $returned = $movements->where('type', StockMovement::TYPE_RETURNED);
        $damagedLoss = $damaged->sum(static fn (StockMovement $m): float => (float) ($m->unit_cost ?? 0) * $m->quantity);

        $rows = $movements->map(static fn (StockMovement $m): array => [
            $m->created_at?->format('M j, Y g:i A') ?? '—',
            $m->typeLabel(),
            $m->part_name,
            (string) $m->quantity,
            $m->reason ?? '—',
            $m->ticket_number ?? '—',
            '₱'.number_format((float) ($m->unit_cost ?? 0) * $m->quantity, 2),
            $m->user?->name ?? 'System',
        ])->all();

        return [
            'tiles' => [
                ['n' => (int) $damaged->sum('quantity'), 'label' => 'Damaged / DOA units'],
                ['n' => (int) $returned->sum('quantity'), 'label' => 'Returned units'],
                ['n' => '₱'.number_format($damagedLoss, 2), 'label' => 'Estimated damage loss'],
            ],
            'heads' => ['Date', 'Type', 'Part', 'Qty', 'Reason', 'Ticket', 'Cost impact', 'User'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function inventoryValuationReport(): array
    {
        $parts = Part::query()->orderBy('category')->get();
        $grouped = $parts->groupBy('category');

        $totalCost = $parts->sum(static fn (Part $p): float => $p->costInventoryValue());
        $totalRetail = $parts->sum(static fn (Part $p): float => $p->retailInventoryValue());
        $potentialProfit = round($totalRetail - $totalCost, 2);

        $rows = [];
        foreach ($grouped as $category => $catParts) {
            $catCost = $catParts->sum(static fn (Part $p): float => $p->costInventoryValue());
            $catRetail = $catParts->sum(static fn (Part $p): float => $p->retailInventoryValue());
            $rows[] = [
                (string) $category,
                (string) $catParts->count(),
                (string) (int) $catParts->sum('stock_quantity'),
                '₱'.number_format($catCost, 2),
                '₱'.number_format($catRetail, 2),
                '₱'.number_format(round($catRetail - $catCost, 2), 2),
            ];
        }

        return [
            'tiles' => [
                ['n' => '₱'.number_format($totalCost, 2), 'label' => 'Total cost valuation'],
                ['n' => '₱'.number_format($totalRetail, 2), 'label' => 'Total retail valuation'],
                ['n' => '₱'.number_format($potentialProfit, 2), 'label' => 'Potential markup value'],
            ],
            'heads' => ['Category', 'SKUs', 'Units on hand', 'Cost valuation', 'Retail valuation', 'Potential profit'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function costAndSellingPricesReport(): array
    {
        $parts = Part::query()->orderBy('category')->orderBy('code')->get();
        $overridden = $parts->where('is_price_overridden', true)->count();
        $avgMarkup = $parts->count() > 0
            ? round($parts->avg(static fn (Part $p): float => $p->effectiveMarkupPercent()), 1)
            : 0.0;

        $rows = $parts->map(static fn (Part $p): array => [
            $p->code,
            $p->name,
            '₱'.number_format((float) $p->cost_price, 2),
            rtrim(rtrim(number_format($p->effectiveMarkupPercent(), 2), '0'), '.').'%',
            '₱'.number_format((float) $p->unit_price, 2),
            number_format($p->profitMarginPercent(), 1).'%',
            $p->is_price_overridden ? 'Manual override' : 'Formula',
        ])->all();

        return [
            'tiles' => [
                ['n' => $parts->count(), 'label' => 'Priced SKUs'],
                ['n' => $avgMarkup.'%', 'label' => 'Average markup'],
                ['n' => $overridden, 'label' => 'Manual overrides'],
            ],
            'heads' => ['SKU', 'Part', 'Purchase cost', 'Markup %', 'Selling price', 'Profit margin %', 'Pricing mode'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function bestSellingPartsReport(): array
    {
        $movements = StockMovement::query()
            ->whereIn('type', [StockMovement::TYPE_USED, StockMovement::TYPE_RETURNED])
            ->get();

        $grouped = $movements->groupBy('part_name')->map(static function ($items): array {
            $used = (int) $items->where('type', StockMovement::TYPE_USED)->sum('quantity');
            $returned = (int) $items->where('type', StockMovement::TYPE_RETURNED)->sum('quantity');
            $netQty = max(0, $used - $returned);

            return [
                'qty' => $netQty,
                'tickets' => $items->where('type', StockMovement::TYPE_USED)->pluck('ticket_number')->filter()->unique()->count(),
                'records' => $items->where('type', StockMovement::TYPE_USED)->count(),
            ];
        })->filter(static fn (array $stat): bool => $stat['qty'] > 0)->sortByDesc('qty');

        $rows = [];
        foreach ($grouped as $partName => $stat) {
            $rows[] = [(string) $partName, (string) $stat['qty'], (string) max(1, $stat['tickets'])];
        }

        return [
            'tiles' => [
                ['n' => $grouped->count(), 'label' => 'Parts used'],
                ['n' => (int) $grouped->sum('qty'), 'label' => 'Net units used'],
                ['n' => (int) $grouped->sum('records'), 'label' => 'Usage records'],
            ],
            'heads' => ['Part', 'Net units used', 'Tickets'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>, periods: list<array{key: string, label: string, active: bool}>}
     */
    private function incomeReport(string $period): array
    {
        $series = $this->getIncomeSeries($period);
        $sum = round(array_sum(array_column($series, 'amount')), 2);
        $avg = count($series) > 0 ? round($sum / count($series), 2) : 0.0;
        $today = $this->paidRevenueOverview(now()->startOfDay())['today'];

        $periodLabel = match ($period) {
            '3m' => 'Last 3 months',
            '6m' => 'Last 6 months',
            default => 'Year to date',
        };

        $rows = array_map(static fn (array $item): array => [
            $item['month'].' '.$item['year'],
            number_format($item['amount'], 2, '.', ''),
        ], $series);

        return [
            'tiles' => [
                ['n' => '₱'.number_format($sum, 2), 'label' => $periodLabel],
                ['n' => '₱'.number_format($avg, 2), 'label' => 'Monthly average'],
                ['n' => '₱'.number_format($today, 2), 'label' => 'Collected today'],
            ],
            'heads' => ['Month', 'Income (₱)'],
            'rows' => $rows,
            'periods' => [
                ['key' => 'ytd', 'label' => 'Year to date', 'active' => $period === 'ytd'],
                ['key' => '6m', 'label' => 'Last 6 months', 'active' => $period === '6m'],
                ['key' => '3m', 'label' => 'Last 3 months', 'active' => $period === '3m'],
            ],
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function customersReport(): array
    {
        $customers = Customer::query()->with(['repairTickets', 'repairOrders'])->get();
        $totalRepairs = $customers->sum(static fn (Customer $c): int => $c->repairTickets->count());
        $repeatCount = $customers->filter(static function (Customer $c): bool {
            $orderCount = $c->repairOrders->count();
            $standaloneCount = $c->repairTickets->whereNull('repair_order_id')->count();

            return ($orderCount + $standaloneCount) > 1;
        })->count();

        $rows = $customers->map(static function (Customer $c): array {
            $latest = $c->repairTickets->sortByDesc('id')->first();
            $visitCount = $c->repairOrders->count() + $c->repairTickets->whereNull('repair_order_id')->count();

            return [$c->name, (string) $visitCount, (string) $c->repairTickets->count(), $latest?->trackingReference() ?? '-'];
        })->all();

        return [
            'tiles' => [
                ['n' => $customers->count(), 'label' => 'Customers'],
                ['n' => $totalRepairs, 'label' => 'Device repairs'],
                ['n' => $repeatCount, 'label' => 'Repeat customers'],
            ],
            'heads' => ['Customer', 'Visits', 'Devices', 'Latest reference'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function analyticsReport(): array
    {
        $series = $this->getIncomeSeries('ytd');
        $yearLabel = (string) now()->year;
        $ytdSum = round(array_sum(array_column($series, 'amount')), 2);
        $last3 = array_column($this->getIncomeSeries('3m'), 'amount');
        $forecast = round(array_sum($last3) / max(1, count($last3)), 2);

        $quarterSum = static function (int $startMonth, int $endMonth) use ($series): string {
            $total = 0.0;
            foreach ($series as $point) {
                if ($point['month_number'] >= $startMonth && $point['month_number'] <= $endMonth) {
                    $total += $point['amount'];
                }
            }

            return number_format($total, 2, '.', '');
        };

        $q1 = $quarterSum(1, 3);
        $q2 = $quarterSum(4, 6);
        $q3 = $quarterSum(7, 9);
        $q4 = $quarterSum(10, 12);

        $lowParts = Part::query()->get()->filter(static fn (Part $p): bool => $p->isLowStock());
        $lowNames = $lowParts->pluck('name')->implode(', ') ?: 'None';

        return [
            'tiles' => [
                ['n' => '₱'.number_format($forecast, 2), 'label' => 'Next month forecast'],
                ['n' => '₱'.number_format($ytdSum, 2), 'label' => 'Year so far'],
                ['n' => $lowParts->count(), 'label' => 'Parts to reorder soon'],
            ],
            'heads' => ['Period', 'Income (₱)', 'Note'],
            'rows' => [
                ['Q1', $q1, 'Jan to Mar'],
                ['Q2', $q2, 'Apr to Jun'],
                ['Q3', $q3, 'Jul to Sep'],
                ['Q4', $q4, 'Oct to Dec'],
                ["{$yearLabel} so far", number_format($ytdSum, 2, '.', ''), 'Yearly total to date'],
                ['Next month forecast', number_format($forecast, 2, '.', ''), 'Estimate: last 3 months average'],
                ['Parts to reorder soon', $lowNames, 'Forecast from stock levels'],
            ],
        ];
    }
}
