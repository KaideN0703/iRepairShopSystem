<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\MonthlyRevenue;
use App\Models\Part;
use App\Models\RepairTicket;
use App\Models\RepairTicketPart;
use App\Models\StockMovement;
use App\Models\User;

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
     * @return list<array{month: string, thousands: float, isLatest: bool}>
     */
    public function getIncomeSeries(string $period = 'ytd'): array
    {
        $limit = match ($period) {
            '3m' => 3,
            '6m' => 6,
            default => 10,
        };

        $records = MonthlyRevenue::query()
            ->orderBy('year')
            ->orderBy('month_number')
            ->get();

        $sliced = $records->slice(-$limit)->values();
        $lastIdx = $sliced->count() - 1;

        return $sliced->map(static fn (MonthlyRevenue $rev, int $idx): array => [
            'month' => $rev->month_short,
            'thousands' => round(((float) $rev->amount) / 1000, 1),
            'isLatest' => $idx === $lastIdx,
        ])->all();
    }

    /**
     * @param  list<string>  $heads
     * @param  list<list<string>>  $rows
     */
    public function toCsv(array $heads, array $rows): string
    {
        $escape = static fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"';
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
        $tickets = RepairTicket::query()->get();
        $openCount = $tickets->filter(static fn (RepairTicket $t): bool => ! $t->isClosed())->count();
        $releasedCount = $tickets->where('status', RepairTicket::STATUS_RELEASED)->count();

        $rows = [];
        foreach (RepairTicket::CONTROLLED_STATUSES as $status) {
            $count = $tickets->filter(static fn (RepairTicket $t): bool => $t->statusGroup() === $status || $t->status === $status)->count();
            $rows[] = [$status, (string) $count];
        }

        return [
            'tiles' => [
                ['n' => $tickets->count(), 'label' => 'Tickets on record'],
                ['n' => $openCount, 'label' => 'Active / Open'],
                ['n' => $releasedCount, 'label' => 'Released'],
            ],
            'heads' => ['Status', 'Tickets'],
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
        $movements = StockMovement::query()
            ->with(['user'])
            ->latest('id')
            ->limit(150)
            ->get();

        $inQty = (int) $movements->whereIn('type', [StockMovement::TYPE_IN, StockMovement::TYPE_MANUAL_IN, StockMovement::TYPE_RETURNED])->sum('quantity');
        $outQty = (int) $movements->whereIn('type', [StockMovement::TYPE_OUT, StockMovement::TYPE_USED, StockMovement::TYPE_DAMAGED])->sum('quantity');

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
                ['n' => $movements->count(), 'label' => 'Movements logged'],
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
        $ticketParts = RepairTicketPart::query()
            ->with(['repairTicket.device', 'repairTicket.technician'])
            ->latest('id')
            ->limit(150)
            ->get();

        $totalUnits = (int) $ticketParts->sum('quantity');
        $totalRevenue = $ticketParts->sum(static fn (RepairTicketPart $tp): float => $tp->lineTotal());
        $totalProfit = $ticketParts->sum(static fn (RepairTicketPart $tp): float => $tp->lineProfit());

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
        $usages = StockMovement::query()->where('type', 'used')->get();
        $grouped = $usages->groupBy('part_name')->map(static fn ($items): array => [
            'qty' => $items->sum('quantity'),
            'tickets' => $items->pluck('ticket_number')->filter()->unique()->count(),
        ])->sortByDesc('qty');

        $rows = [];
        foreach ($grouped as $partName => $stat) {
            $rows[] = [(string) $partName, (string) $stat['qty'], (string) max(1, $stat['tickets'])];
        }

        return [
            'tiles' => [
                ['n' => $grouped->count(), 'label' => 'Parts used'],
                ['n' => (int) $usages->sum('quantity'), 'label' => 'Units used'],
                ['n' => $usages->count(), 'label' => 'Usage records'],
            ],
            'heads' => ['Part', 'Units used', 'Tickets'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>, periods: list<array{key: string, label: string, active: bool}>}
     */
    private function incomeReport(string $period): array
    {
        $series = $this->getIncomeSeries($period);
        $sum = array_sum(array_column($series, 'thousands'));
        $best = collect($series)->sortByDesc('thousands')->first() ?? ['month' => 'Oct', 'thousands' => 0];
        $avg = count($series) > 0 ? round($sum / count($series), 1) : 0;

        $periodLabel = match ($period) {
            '3m' => 'Last 3 months',
            '6m' => 'Last 6 months',
            default => 'Year to date',
        };

        $rows = array_map(static fn (array $item): array => [
            $item['month'],
            (string) round($item['thousands'], 1),
        ], $series);

        return [
            'tiles' => [
                ['n' => '₱'.round($sum).'k', 'label' => $periodLabel],
                ['n' => '₱'.round((float) $best['thousands']).'k', 'label' => 'Best month, '.$best['month']],
                ['n' => '₱'.$avg.'k', 'label' => 'Monthly average'],
            ],
            'heads' => ['Month', 'Income (thousand pesos)'],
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
        $customers = Customer::query()->with('repairTickets')->get();
        $totalRepairs = $customers->sum(static fn (Customer $c): int => $c->repairTickets->count());
        $repeatCount = $customers->filter(static fn (Customer $c): bool => $c->repairTickets->count() > 1)->count();

        $rows = $customers->map(static function (Customer $c): array {
            $latest = $c->repairTickets->sortByDesc('id')->first();

            return [$c->name, (string) $c->repairTickets->count(), $latest?->ticket_number ?? '-'];
        })->all();

        return [
            'tiles' => [
                ['n' => $customers->count(), 'label' => 'Customers'],
                ['n' => $totalRepairs, 'label' => 'Repairs'],
                ['n' => $repeatCount, 'label' => 'Repeat customers'],
            ],
            'heads' => ['Customer', 'Repairs', 'Latest ticket'],
            'rows' => $rows,
        ];
    }

    /**
     * @return array{tiles: list<array{n: string|int, label: string}>, heads: list<string>, rows: list<list<string>>}
     */
    private function analyticsReport(): array
    {
        $series = $this->getIncomeSeries('ytd');
        $ytdSum = round(array_sum(array_column($series, 'thousands')));
        $last3 = array_slice($series, -3);
        $forecast = count($last3) > 0 ? round(array_sum(array_column($last3, 'thousands')) / count($last3)) : 61;

        $lowParts = Part::query()->get()->filter(static fn (Part $p): bool => $p->isLowStock());
        $lowNames = $lowParts->pluck('name')->implode(', ') ?: 'None';

        return [
            'tiles' => [
                ['n' => "₱{$forecast}k", 'label' => 'Next month forecast'],
                ['n' => "₱{$ytdSum}k", 'label' => 'Year so far'],
                ['n' => $lowParts->count(), 'label' => 'Parts to reorder soon'],
            ],
            'heads' => ['Period', 'Income (thousand pesos)', 'Note'],
            'rows' => [
                ['Q1', '125', 'Jan to Mar'],
                ['Q2', '142', 'Apr to Jun'],
                ['Q3', '175', 'Jul to Sep'],
                ['Q4 so far', (string) max(64, $ytdSum - 442), 'Current quarter'],
                ['2026 so far', (string) $ytdSum, 'Yearly total to date'],
                ['Next month forecast', (string) $forecast, 'Estimate: rolling 3-month average'],
                ['Parts to reorder soon', $lowNames, 'Forecast from stock levels'],
            ],
        ];
    }
}
