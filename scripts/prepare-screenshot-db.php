<?php

/**
 * Prepares a separate SQLite database (database/screenshots.sqlite) with clean,
 * realistic sample data for automated capstone UI screenshots.
 *
 * IMPORTANT: Never touches database/database.sqlite.
 */

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Device;
use App\Models\Inquiry;
use App\Models\InquiryMessage;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\RepairTicketLog;
use App\Models\RepairTicketPart;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\InquiryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
$screenshotDb = $root.'/database/screenshots.sqlite';

if (file_exists($screenshotDb)) {
    unlink($screenshotDb);
}
touch($screenshotDb);

putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE='.$screenshotDb);
putenv('SEED_DEMO_DATA=true');
putenv('MAIL_MAILER=array');
$_ENV['DB_CONNECTION'] = 'sqlite';
$_ENV['DB_DATABASE'] = $screenshotDb;
$_ENV['SEED_DEMO_DATA'] = 'true';
$_ENV['MAIL_MAILER'] = 'array';
$_SERVER['DB_CONNECTION'] = 'sqlite';
$_SERVER['DB_DATABASE'] = $screenshotDb;
$_SERVER['SEED_DEMO_DATA'] = 'true';
$_SERVER['MAIL_MAILER'] = 'array';

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $screenshotDb,
    'mail.default' => 'array',
]);
DB::purge('sqlite');
DB::reconnect('sqlite');

Artisan::call('migrate:fresh', ['--force' => true]);
Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
Artisan::call('db:seed', ['--class' => 'CustomerSatisfactionDemoSeeder', '--force' => true]);

$admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
$manager = User::query()->where('email', 'lea@irepair.com')->firstOrFail();
$jun = User::query()->where('email', 'jun@irepair.com')->firstOrFail();
$carlo = User::query()->where('email', 'carlo@irepair.com')->firstOrFail();
$aileen = User::query()->where('email', 'aileen@irepair.com')->firstOrFail();
$inventoryStaff = User::query()->where('email', 'inventory@irepair.com')->firstOrFail();
$cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();

// 1. Normalize seeded demo ticket statuses, link RepairOrders, and add quality_checked_at
$allTickets = RepairTicket::query()->with(['customer', 'device', 'latestQuotation', 'invoice'])->orderBy('id')->get();
foreach ($allTickets as $ticket) {
    $canonical = RepairTicket::canonicalStatus($ticket->status);
    $updates = [];

    if ($ticket->repair_order_id === null && $ticket->customer) {
        $order = RepairOrder::begin($ticket->customer, $manager);
        DB::table('repair_tickets')
            ->where('id', $ticket->id)
            ->update(['repair_order_id' => $order->id]);
        $ticket->refresh();
    }

    if ($canonical !== $ticket->status) {
        $updates['status'] = $canonical;
    }

    if ($ticket->received_by_user_id === null) {
        $updates['received_by_user_id'] = $manager->id;
    }

    if ($ticket->diagnosed_by_user_id === null && $ticket->findings !== null) {
        $updates['diagnosed_by_user_id'] = $ticket->technician_id ?? $jun->id;
    }

    if (in_array($canonical, [RepairTicket::STATUS_READY_FOR_PICKUP, RepairTicket::STATUS_RELEASED], true)) {
        $updates['quality_checked_at'] = $ticket->quality_checked_at ?? now()->subHours(6);
        $updates['work_performed'] = $ticket->work_performed ?: ($ticket->findings ?: 'Component replaced, calibrated, and passed multi-point bench QA.');
    }

    if ($canonical === RepairTicket::STATUS_RELEASED && $ticket->released_by_user_id === null) {
        $updates['released_by_user_id'] = $cashier->id;
    }

    if ($updates !== []) {
        $ticket->update($updates);
    }

    if ($ticket->invoice && $ticket->invoice->isPaid() && $ticket->invoice->processed_by_user_id === null) {
        $ticket->invoice->update([
            'processed_by_user_id' => $cashier->id,
            'amount_received' => $ticket->invoice->total_due,
            'change_given' => 0.00,
        ]);
    }
}

// 2. Ensure realistic Parts cost prices, low-stock, and out-of-stock states + rich stock movements
$partAdjustments = [
    'P-001' => ['cost' => 1227.27, 'qty' => 6, 'reorder' => 3],
    'P-002' => ['cost' => 1090.91, 'qty' => 2, 'reorder' => 3], // Low stock
    'P-003' => ['cost' => 772.73, 'qty' => 6, 'reorder' => 4],
    'P-004' => ['cost' => 2681.82, 'qty' => 0, 'reorder' => 2], // Out of stock
    'P-005' => ['cost' => 2909.09, 'qty' => 5, 'reorder' => 2],
    'P-006' => ['cost' => 3272.73, 'qty' => 4, 'reorder' => 2],
    'P-007' => ['cost' => 818.18, 'qty' => 5, 'reorder' => 2],
    'P-008' => ['cost' => 1772.73, 'qty' => 4, 'reorder' => 2],
    'P-009' => ['cost' => 1954.55, 'qty' => 1, 'reorder' => 2], // Low stock
    'P-010' => ['cost' => 1500.00, 'qty' => 5, 'reorder' => 2],
];

foreach ($partAdjustments as $code => $cfg) {
    Part::query()->where('code', $code)->update([
        'cost_price' => $cfg['cost'],
        'markup_percent' => 10.00,
        'stock_quantity' => $cfg['qty'],
        'reorder_level' => $cfg['reorder'],
    ]);
}

$p001 = Part::query()->where('code', 'P-001')->firstOrFail();
$p002 = Part::query()->where('code', 'P-002')->firstOrFail();
$p005 = Part::query()->where('code', 'P-005')->firstOrFail();
$p006 = Part::query()->where('code', 'P-006')->firstOrFail();
$p009 = Part::query()->where('code', 'P-009')->firstOrFail();
$p010 = Part::query()->where('code', 'P-010')->firstOrFail();

$supMetro = Supplier::query()->where('name', 'MetroTech Parts PH')->firstOrFail();
$supGizmo = Supplier::query()->where('name', 'GizmoSupply Manila')->firstOrFail();
$supDigi = Supplier::query()->where('name', 'DigiCore Wholesale')->firstOrFail();

// Enrich SupplierPurchase rows with unit_cost & receipt_reference
SupplierPurchase::query()->where('part_name', 'LCD Samsung Galaxy A54 OLED')->update([
    'part_id' => $p005->id,
    'unit_cost' => 2909.09,
    'receipt_reference' => 'DR-2026-1042',
]);
SupplierPurchase::query()->where('part_name', 'Battery Oppo A57')->update([
    'unit_cost' => 772.73,
    'receipt_reference' => 'DR-2026-1019',
]);
SupplierPurchase::query()->where('part_name', 'Battery Lenovo IdeaPad 3')->update([
    'part_id' => $p009->id,
    'unit_cost' => 1954.55,
    'receipt_reference' => 'DR-2026-0988',
]);

$extraPurchase = SupplierPurchase::query()->create([
    'supplier_id' => $supMetro->id,
    'part_id' => $p006->id,
    'supplier_name' => $supMetro->name,
    'part_name' => $p006->name,
    'quantity' => 4,
    'unit_cost' => 3272.73,
    'total_cost' => 13090.92,
    'receipt_reference' => 'DR-2026-1105',
    'purchase_date' => now()->subDays(2)->format('M j, Y'),
]);

// Rich StockMovement audit ledger rows with balance_before / balance_after
StockMovement::query()->create([
    'part_id' => $p006->id,
    'part_name' => $p006->name,
    'supplier_purchase_id' => $extraPurchase->id,
    'type' => StockMovement::TYPE_IN,
    'quantity' => 4,
    'balance_before' => 0,
    'balance_after' => 4,
    'unit_cost' => 3272.73,
    'unit_price' => $p006->unit_price,
    'supplier_name' => $supMetro->name,
    'reason' => 'Supplier delivery DR-2026-1105',
    'user_id' => $inventoryStaff->id,
    'created_at' => now()->subDays(2),
    'updated_at' => now()->subDays(2),
]);
StockMovement::query()->create([
    'part_id' => $p002->id,
    'part_name' => $p002->name,
    'type' => StockMovement::TYPE_IN,
    'quantity' => 3,
    'balance_before' => 0,
    'balance_after' => 3,
    'unit_cost' => 1090.91,
    'unit_price' => $p002->unit_price,
    'supplier_name' => $supMetro->name,
    'reason' => 'Supplier restock batch DR-2026-1080',
    'user_id' => $inventoryStaff->id,
    'created_at' => now()->subDays(3),
    'updated_at' => now()->subDays(3),
]);
StockMovement::query()->create([
    'part_id' => $p009->id,
    'part_name' => $p009->name,
    'type' => StockMovement::TYPE_DAMAGED,
    'quantity' => 1,
    'balance_before' => 2,
    'balance_after' => 1,
    'unit_cost' => 1954.55,
    'unit_price' => $p009->unit_price,
    'supplier_name' => $supDigi->name,
    'reason' => 'Swollen cell discovered during bench inspection',
    'user_id' => $inventoryStaff->id,
    'created_at' => now()->subHours(14),
    'updated_at' => now()->subHours(14),
]);
StockMovement::query()->create([
    'part_id' => $p010->id,
    'part_name' => $p010->name,
    'type' => StockMovement::TYPE_ADJUSTMENT,
    'quantity' => 1,
    'balance_before' => 4,
    'balance_after' => 5,
    'unit_cost' => 1500.00,
    'unit_price' => $p010->unit_price,
    'supplier_name' => $supGizmo->name,
    'reason' => 'Bin Rack L-05 shelf recount adjustment',
    'user_id' => $inventoryStaff->id,
    'created_at' => now()->subHours(5),
    'updated_at' => now()->subHours(5),
]);

// Update existing DemoDataSeeder stock movements with realistic balances & reasons
StockMovement::query()->whereNull('balance_before')->get()->each(function (StockMovement $m): void {
    $m->update([
        'balance_before' => $m->type === 'in' ? 1 : 6,
        'balance_after' => $m->type === 'in' ? 6 : 5,
        'reason' => $m->type === 'in' ? 'Supplier restock delivery' : 'Installed for approved repair',
    ]);
});

// Active Physical Stock Count session (for Figure 46)
$stockCount = StockCount::query()->create([
    'reference_number' => 'SC-2026-0001',
    'category_scope' => 'all',
    'status' => StockCount::STATUS_IN_PROGRESS,
    'notes' => 'Weekly physical shelf audit — Battery & LCD racks',
    'conducted_by' => $inventoryStaff->id,
]);
foreach (Part::query()->orderBy('code')->take(6)->get() as $idx => $part) {
    $counted = $idx === 1 ? max(0, $part->stock_quantity - 1) : $part->stock_quantity;
    StockCountItem::query()->create([
        'stock_count_id' => $stockCount->id,
        'part_id' => $part->id,
        'system_quantity' => $part->stock_quantity,
        'counted_quantity' => $counted,
        'variance' => $counted - $part->stock_quantity,
        'notes' => $idx === 1 ? 'Rechecking Rack B-02 bin' : 'Verified',
    ]);
}

// 3. Create clean, scenario-specific tickets for Technician, Assignment, Quotation, Progress, and Cashier screens
$cMarites = Customer::query()->where('email', 'marites.delacruz@example.com')->firstOrFail();
$cGrace = Customer::query()->where('email', 'grace.villanueva@example.com')->firstOrFail();
$cDennis = Customer::query()->where('email', 'dennis.lim@example.com')->firstOrFail();
$cPrincess = Customer::query()->where('email', 'princess.ocampo@example.com')->firstOrFail();
$cNoel = Customer::query()->where('email', 'noel.bautista@example.com')->firstOrFail();

// 3a. Two Approved, Unassigned tickets ("Awaiting Technician Assignment")
//     -> populates Fig 29 (Administrator Assignment View) & Fig 39 (Technician Unclaimed Devices View)
$unclaimedSpecs = [
    [
        'number' => 'RS-2042',
        'customer' => $cDennis,
        'type' => 'Phone',
        'model' => 'iPhone 12 Pro',
        'serial' => '358419204451908',
        'acc' => 'MagSafe clear case',
        'problem' => 'Shattered OLED screen with green vertical lines after drop.',
        'findings' => 'OLED panel fractured along bottom flex; Face ID flood illuminator tested intact.',
        'recommended' => 'Replace OLED display assembly and transfer original ear speaker flex.',
        'part' => $p006,
        'labor' => 700.00,
    ],
    [
        'number' => 'RS-2043',
        'customer' => $cPrincess,
        'type' => 'Phone',
        'model' => 'Samsung Galaxy A54',
        'serial' => '352910448812390',
        'acc' => 'Protective bumper case',
        'problem' => 'Battery shuts off abruptly at 35% and back panel lifting slightly.',
        'findings' => 'Swollen lithium-ion cell with 64% design capacity remaining.',
        'recommended' => 'Install replacement Galaxy A54 battery and reseal rear cover.',
        'part' => $p001,
        'labor' => 500.00,
    ],
];

foreach ($unclaimedSpecs as $spec) {
    $order = RepairOrder::begin($spec['customer'], $jun);
    $dev = Device::query()->create([
        'customer_id' => $spec['customer']->id,
        'type' => $spec['type'],
        'brand_model' => $spec['model'],
        'serial_imei' => $spec['serial'],
        'accessories' => $spec['acc'],
    ]);
    $total = (float) $spec['part']->unit_price + $spec['labor'];
    $tk = RepairTicket::query()->create([
        'repair_order_id' => $order->id,
        'ticket_number' => $spec['number'],
        'customer_id' => $spec['customer']->id,
        'device_id' => $dev->id,
        'received_by_user_id' => $jun->id,
        'diagnosed_by_user_id' => $jun->id,
        'technician_id' => null,
        'problem_description' => $spec['problem'],
        'physical_condition' => 'Minor frame scuffs; buttons intact',
        'intake_color' => 'Graphite',
        'findings' => $spec['findings'],
        'recommended_repair' => $spec['recommended'],
        'customer_explanation' => 'Diagnosis completed and approved. Queued for technician assignment.',
        'agreed_estimate' => $total,
        'estimate_agreed' => true,
        'quotation_status' => 'Approved',
        'approved_amount' => $total,
        'approved_quotation_version' => 1,
        'status' => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
        'due_date' => now()->addDays(2)->toDateString(),
        'labor_cost' => $spec['labor'],
        'service_fee' => 0,
        'discount' => 0,
        'powers_on' => true,
        'accessories_received' => true,
        'sim_sd_removed' => true,
        'backup_offered' => true,
    ]);
    $quot = RepairQuotation::query()->create([
        'repair_ticket_id' => $tk->id,
        'version' => 1,
        'created_by_user_id' => $jun->id,
        'identified_problem' => $spec['findings'],
        'recommended_repair' => $spec['recommended'],
        'parts_summary' => $spec['part']->name,
        'estimated_parts' => [[
            'part_id' => $spec['part']->id,
            'code' => $spec['part']->code,
            'name' => $spec['part']->name,
            'quantity' => 1,
            'unit_price' => (float) $spec['part']->unit_price,
            'subtotal' => (float) $spec['part']->unit_price,
        ]],
        'parts_cost' => (float) $spec['part']->unit_price,
        'labor_cost' => $spec['labor'],
        'service_fee' => 0,
        'discount' => 0,
        'estimated_total' => $total,
        'approval_status' => 'Approved',
        'decision_method' => 'In-person at counter',
        'decided_at' => now()->subHours(3),
        'recorded_by_user_id' => $jun->id,
    ]);
    $inv = Invoice::query()->create([
        'invoice_number' => 'INV-'.substr($spec['number'], 3),
        'repair_ticket_id' => $tk->id,
        'customer_id' => $spec['customer']->id,
        'approved_quotation_id' => $quot->id,
        'subtotal' => $total,
        'discount' => 0,
        'total_due' => $total,
        'payment_status' => 'Unpaid',
        'issued_at' => now()->subHours(3),
    ]);
    $inv->items()->create([
        'item_type' => 'part',
        'description' => $spec['part']->name,
        'subtitle' => 'Approved replacement part',
        'quantity' => 1,
        'unit_price' => $spec['part']->unit_price,
        'amount' => $spec['part']->unit_price,
    ]);
    $inv->items()->create([
        'item_type' => 'labor',
        'description' => 'Labor',
        'subtitle' => 'Diagnosis and installation',
        'quantity' => 1,
        'unit_price' => $spec['labor'],
        'amount' => $spec['labor'],
    ]);
}

// 3b. Diagnosing ticket for Jun Reyes with NO quotation yet -> Fig 40 (Workbench) & Fig 41.1 (Estimate Form)
$ticketWorkbench = RepairTicket::query()->where('ticket_number', 'RS-2032')->firstOrFail();
$ticketWorkbench->quotations()->delete();
$ticketWorkbench->update([
    'received_by_user_id' => $jun->id,
    'diagnosed_by_user_id' => $jun->id,
    'technician_id' => $jun->id,
    'status' => RepairTicket::STATUS_DIAGNOSING,
    'quotation_status' => 'Pending',
    'estimate_agreed' => false,
    'approved_amount' => null,
    'approved_quotation_version' => null,
    'physical_condition' => 'Clean back housing, slight moisture indicator tint near SIM tray',
    'intake_color' => 'Matte Black',
    'intake_notes' => 'Customer reported sudden backlight drop after brief rain splash.',
    'findings' => 'Corroded display backlight filter and oxidized FPC connector pins on mainboard.',
    'recommended_repair' => 'Ultrasonic board cleaning, replace damaged backlight filter, and test display assembly.',
    'customer_explanation' => 'We found moisture residue near the display connector and are preparing your repair estimate.',
    'labor_cost' => 650.00,
]);

// 3c. Pending Quotation ticket ("Awaiting Customer Approval") for Jun Reyes -> Fig 41 (Repair Quotation Interface)
$ticketQuotation = RepairTicket::query()->where('ticket_number', 'RS-2036')->firstOrFail();
$ticketQuotation->update([
    'received_by_user_id' => $jun->id,
    'diagnosed_by_user_id' => $jun->id,
    'technician_id' => null,
    'status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
    'quotation_status' => 'Pending',
    'estimate_agreed' => false,
    'physical_condition' => 'Good frame condition; side power key recessed',
    'intake_color' => 'Ice Blue',
    'findings' => 'Shorted power button flex cable causing continuous reboot loop and degraded battery cell.',
    'recommended_repair' => 'Replace Redmi Note 12 battery and clean/reseat side power flex assembly.',
    'customer_explanation' => 'Please review the itemized repair estimate and confirm if we may proceed.',
    'labor_cost' => 500.00,
]);
$p007 = Part::query()->where('code', 'P-007')->firstOrFail();
$ticketQuotation->quotations()->delete();
RepairQuotation::query()->create([
    'repair_ticket_id' => $ticketQuotation->id,
    'version' => 1,
    'created_by_user_id' => $jun->id,
    'identified_problem' => $ticketQuotation->findings,
    'recommended_repair' => $ticketQuotation->recommended_repair,
    'parts_summary' => $p007->name,
    'estimated_parts' => [[
        'part_id' => $p007->id,
        'code' => $p007->code,
        'name' => $p007->name,
        'quantity' => 1,
        'unit_price' => (float) $p007->unit_price,
        'subtotal' => (float) $p007->unit_price,
    ]],
    'parts_cost' => (float) $p007->unit_price,
    'labor_cost' => 500.00,
    'service_fee' => 0.00,
    'discount' => 0.00,
    'estimated_total' => (float) $p007->unit_price + 500.00,
    'diagnosis_notes' => 'Includes 90-day warranty on replacement battery and post-repair charging stability check.',
    'approval_status' => 'Pending',
]);

// 3d. In Progress ticket for Jun Reyes with estimated_parts + installed part + repair notes -> Fig 42 & Fig 55
$ticketProgress = RepairTicket::query()->where('ticket_number', 'RS-2041')->with(['approvedQuotation', 'partsUsed'])->firstOrFail();
$ticketProgress->update([
    'physical_condition' => 'Cracked front glass on lower half; frame straight',
    'intake_color' => 'Awesome Graphite',
    'intake_notes' => 'Customer needs phone back for work by tomorrow afternoon.',
]);
if ($ticketProgress->approvedQuotation) {
    $ticketProgress->approvedQuotation->update([
        'estimated_parts' => [[
            'part_id' => $p005->id,
            'code' => $p005->code,
            'name' => $p005->name,
            'quantity' => 1,
            'unit_price' => (float) $p005->unit_price,
            'subtotal' => (float) $p005->unit_price,
        ]],
    ]);
}
RepairTicketLog::query()->create([
    'repair_ticket_id' => $ticketProgress->id,
    'user_id' => $jun->id,
    'actor_name' => $jun->name,
    'event_text' => 'Note: Removed damaged OLED panel, cleaned frame adhesive channels, and fitted new Samsung Galaxy A54 OLED display.',
]);

// 3e. Testing ("Quality Check") ticket assigned to Jun Reyes -> Fig 42.1 (Status / Quality Check Form)
$ticketTesting = RepairTicket::query()->where('ticket_number', 'RS-2037')->firstOrFail();
$ticketTesting->update([
    'technician_id' => $jun->id,
    'diagnosed_by_user_id' => $jun->id,
    'status' => RepairTicket::STATUS_QUALITY_CHECK,
    'work_performed' => 'Replaced Oppo A57 charging sub-board flex, verified 18W fast charging stability, microphone clarity, and cellular signal.',
]);

// 3f. Ensure Cashier payment / release / receipt invoices are spotless and populate recent revenue chart
$ticketUnpaidReady = RepairTicket::query()->where('ticket_number', 'RS-2039')->with('invoice')->firstOrFail();
$ticketPaidUnreleased = RepairTicket::query()->where('ticket_number', 'RS-2034')->with('invoice')->firstOrFail();
$ticketReleased = RepairTicket::query()->where('ticket_number', 'RS-2035')->with(['invoice', 'warranty'])->firstOrFail();

// Mark RS-2035 paid & released earlier today so Today's Collections and Released Today are populated
$ticketReleased->update(['released_at' => now()->subHours(2)]);
if ($ticketReleased->invoice) {
    $ticketReleased->invoice->update([
        'paid_at' => now()->subHours(2),
        'issued_at' => now()->subHours(3),
    ]);
}

// Add paid invoices for the released review tickets across the last 2 weeks so Admin 30-day revenue chart has realistic bars
$recentPaidSpecs = [
    ['RS-1996', 4300.00, 'GCash', 1],
    ['RS-1995', 2450.00, 'Cash', 3],
    ['RS-1994', 2950.00, 'Bank transfer', 5],
    ['RS-1993', 4200.00, 'Cash', 7],
    ['RS-1992', 3100.00, 'GCash', 9],
    ['RS-1991', 1200.00, 'Cash', 11],
];
foreach ($recentPaidSpecs as [$tNum, $amt, $method, $daysAgo]) {
    $rt = RepairTicket::query()->where('ticket_number', $tNum)->first();
    if ($rt && ! $rt->invoice) {
        $paidTs = now()->subDays($daysAgo);
        $q = RepairQuotation::query()->create([
            'repair_ticket_id' => $rt->id,
            'version' => 1,
            'created_by_user_id' => $jun->id,
            'identified_problem' => $rt->problem_description,
            'recommended_repair' => $rt->recommended_repair ?: 'Component replacement and QA',
            'parts_cost' => max(0, $amt - 650.00),
            'labor_cost' => 650.00,
            'service_fee' => 0,
            'discount' => 0,
            'estimated_total' => $amt,
            'approval_status' => 'Approved',
            'decided_at' => $paidTs->copy()->subHours(4),
            'recorded_by_user_id' => $manager->id,
        ]);
        $inv = Invoice::query()->create([
            'invoice_number' => 'INV-'.substr($tNum, 3),
            'repair_ticket_id' => $rt->id,
            'customer_id' => $rt->customer_id,
            'approved_quotation_id' => $q->id,
            'subtotal' => $amt,
            'discount' => 0,
            'total_due' => $amt,
            'amount_received' => $amt,
            'change_given' => 0,
            'payment_status' => 'Paid',
            'payment_method' => $method,
            'issued_at' => $paidTs->copy()->subHour(),
            'paid_at' => $paidTs,
            'processed_by_user_id' => $cashier->id,
        ]);
        $inv->items()->create([
            'item_type' => 'labor',
            'description' => $rt->recommended_repair ?: 'Repair service',
            'subtitle' => 'Completed repair package',
            'quantity' => 1,
            'unit_price' => $amt,
            'amount' => $amt,
        ]);
    }
}

// Add one more Ready for Pickup unpaid invoice so Cashier queue has multiple rows
$orderExtraPay = RepairOrder::begin($cMarites, $manager);
$devExtraPay = Device::query()->create([
    'customer_id' => $cMarites->id,
    'type' => 'Phone',
    'brand_model' => 'Oppo A57',
    'serial_imei' => '869102344512889',
    'accessories' => 'TPU case',
]);
$tkExtraPay = RepairTicket::query()->create([
    'repair_order_id' => $orderExtraPay->id,
    'ticket_number' => 'RS-2044',
    'customer_id' => $cMarites->id,
    'device_id' => $devExtraPay->id,
    'received_by_user_id' => $manager->id,
    'diagnosed_by_user_id' => $carlo->id,
    'technician_id' => $carlo->id,
    'problem_description' => 'Display flickering with dead touch zone along right edge.',
    'findings' => 'Damaged IPS panel digitizer ribbon.',
    'recommended_repair' => 'Replace Oppo A57 IPS display assembly and run touch matrix test.',
    'work_performed' => 'Installed new LCD Oppo A57 Display; passed touch, brightness, and proximity sensor checks.',
    'agreed_estimate' => 2150.00,
    'estimate_agreed' => true,
    'quotation_status' => 'Approved',
    'approved_amount' => 2150.00,
    'approved_quotation_version' => 1,
    'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
    'due_date' => now()->toDateString(),
    'quality_checked_at' => now()->subHours(2),
    'labor_cost' => 500.00,
]);
$qExtraPay = RepairQuotation::query()->create([
    'repair_ticket_id' => $tkExtraPay->id,
    'version' => 1,
    'created_by_user_id' => $carlo->id,
    'identified_problem' => $tkExtraPay->findings,
    'recommended_repair' => $tkExtraPay->recommended_repair,
    'parts_summary' => $p010->name,
    'parts_cost' => (float) $p010->unit_price,
    'labor_cost' => 500.00,
    'service_fee' => 0,
    'discount' => 0,
    'estimated_total' => 2150.00,
    'approval_status' => 'Approved',
    'decided_at' => now()->subDay(),
    'recorded_by_user_id' => $carlo->id,
]);
RepairTicketPart::query()->create([
    'repair_ticket_id' => $tkExtraPay->id,
    'part_id' => $p010->id,
    'part_name' => $p010->name,
    'part_code' => $p010->code,
    'unit_price' => $p010->unit_price,
    'quantity' => 1,
]);
$invExtraPay = Invoice::query()->create([
    'invoice_number' => 'INV-2044',
    'repair_ticket_id' => $tkExtraPay->id,
    'customer_id' => $cMarites->id,
    'approved_quotation_id' => $qExtraPay->id,
    'subtotal' => 2150.00,
    'discount' => 0,
    'total_due' => 2150.00,
    'payment_status' => 'Unpaid',
    'issued_at' => now()->subHours(2),
]);
$invExtraPay->items()->create([
    'item_type' => 'part',
    'description' => $p010->name,
    'subtitle' => 'Part from inventory',
    'quantity' => 1,
    'unit_price' => $p010->unit_price,
    'amount' => $p010->unit_price,
]);
$invExtraPay->items()->create([
    'item_type' => 'labor',
    'description' => 'Labor',
    'subtitle' => 'Diagnosis and installation',
    'quantity' => 1,
    'unit_price' => 500.00,
    'amount' => 500.00,
]);

// 4. Add active Warranties and realistic Warranty Claims -> Fig 52 (Warranty Management View)
$wGrace = Warranty::query()->where('repair_ticket_id', $ticketReleased->id)->first();
$ticketReview1 = RepairTicket::query()->where('ticket_number', 'RS-1993')->first();
$wCarlo = null;
if ($ticketReview1) {
    $wCarlo = Warranty::query()->firstOrCreate(
        ['repair_ticket_id' => $ticketReview1->id],
        [
            'customer_id' => $ticketReview1->customer_id,
            'parts_covered' => 'LCD iPhone 12 OLED',
            'starts_at' => now()->subDays(7)->toDateString(),
            'expires_at' => now()->addDays(83)->toDateString(),
        ]
    );
}

if ($wGrace) {
    WarrantyClaim::query()->create([
        'claim_number' => 'WC-2026-0001',
        'warranty_id' => $wGrace->id,
        'repair_ticket_id' => $ticketReleased->id,
        'device_id' => $ticketReleased->device_id,
        'customer_id' => $ticketReleased->customer_id,
        'submitted_at' => now()->subDays(1),
        'submitted_by_user_id' => $cashier->id,
        'is_within_warranty' => true,
        'remaining_days_at_submission' => 88,
        'is_expired_exception' => false,
        'issue_description' => 'Intermittent ghost touch near top status bar after OLED screen replacement.',
        'physical_condition' => 'No cracks or liquid marks; warranty seal intact',
        'received_accessories' => 'Clear protective case',
        'status' => WarrantyClaim::STATUS_READY_FOR_PICKUP,
        'assigned_technician_id' => $jun->id,
        'inspected_by_user_id' => $jun->id,
        'inspected_at' => now()->subHours(18),
        'inspection_findings' => 'Verified defective digitizer IC on replacement panel under 90-day warranty.',
        'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
        'work_performed' => 'Replaced OLED assembly under warranty coverage and passed 30-minute touch calibration test.',
        'qc_passed' => true,
        'qc_notes' => 'Touch response and brightness uniform across full display.',
        'qc_checked_by_user_id' => $jun->id,
        'qc_checked_at' => now()->subHours(4),
        'amount_due' => 0.00,
    ]);
}

if ($wCarlo && $ticketReview1) {
    WarrantyClaim::query()->create([
        'claim_number' => 'WC-2026-0002',
        'warranty_id' => $wCarlo->id,
        'repair_ticket_id' => $ticketReview1->id,
        'device_id' => $ticketReview1->device_id,
        'customer_id' => $ticketReview1->customer_id,
        'submitted_at' => now()->subHours(5),
        'submitted_by_user_id' => $cashier->id,
        'is_within_warranty' => true,
        'remaining_days_at_submission' => 83,
        'is_expired_exception' => false,
        'issue_description' => 'Slight display adhesive lift on top-left corner.',
        'physical_condition' => 'Clean screen surface, no impact dents',
        'received_accessories' => 'None',
        'status' => WarrantyClaim::STATUS_IN_PROGRESS,
        'assigned_technician_id' => $carlo->id,
        'inspected_by_user_id' => $carlo->id,
        'inspected_at' => now()->subHours(3),
        'inspection_findings' => 'Frame gasket needs re-bonding under shop workmanship warranty.',
        'eligibility_decision' => WarrantyClaim::ELIGIBILITY_COVERED,
        'amount_due' => 0.00,
    ]);
}

// 5. Realistic Customer Inquiries with multi-message conversation -> Fig 25 & Fig 56
/** @var InquiryService $inquiryService */
$inquiryService = app(InquiryService::class);

$inq1 = $inquiryService->createInquiry([
    'name' => 'Clarissa Bautista',
    'email' => 'clarissa.bautista@example.com',
    'phone' => '0917 823 4190',
    'address' => 'Sinsuat Ave, Cotabato City',
    'device_type' => 'Phone',
    'device_brand' => 'Apple',
    'device_model' => 'iPhone 13',
    'issue_category' => 'Screen / Display Issue',
    'problem_description' => 'Hi iRepair team! I dropped my iPhone 13 earlier and the front glass cracked with flickering on the lower half. Do you have replacement OLED screens in stock and how long does the repair usually take?',
]);
InquiryMessage::query()->create([
    'inquiry_id' => $inq1['inquiry']->id,
    'sender_type' => 'staff',
    'sender_id' => $admin->id,
    'sender_name' => $admin->name,
    'message' => 'Hello Clarissa! Yes, we have service-pack OLED displays in stock for the iPhone 13. Standard replacement and bench quality testing take about 2 to 3 hours once you drop off your device.',
    'is_internal_note' => false,
    'created_at' => now()->subMinutes(45),
    'updated_at' => now()->subMinutes(45),
]);
InquiryMessage::query()->create([
    'inquiry_id' => $inq1['inquiry']->id,
    'sender_type' => 'customer',
    'sender_id' => null,
    'sender_name' => 'Clarissa Bautista',
    'message' => 'That is great to hear! Does the replacement include a warranty, and can I drop it off around 2:00 PM today?',
    'is_internal_note' => false,
    'created_at' => now()->subMinutes(20),
    'updated_at' => now()->subMinutes(20),
]);
InquiryMessage::query()->create([
    'inquiry_id' => $inq1['inquiry']->id,
    'sender_type' => 'staff',
    'sender_id' => $manager->id,
    'sender_name' => $manager->name,
    'message' => 'Yes, all display replacements come with our 90-day parts and workmanship warranty. We will prepare a free diagnosis and itemized quotation when you arrive at 2:00 PM!',
    'is_internal_note' => false,
    'created_at' => now()->subMinutes(8),
    'updated_at' => now()->subMinutes(8),
]);
$inq1['inquiry']->update([
    'status' => Inquiry::STATUS_WAITING_FOR_CUSTOMER,
    'last_activity_at' => now()->subMinutes(8),
]);

$inq2 = $inquiryService->createInquiry([
    'name' => 'Jerome Alcantara',
    'email' => 'jerome.alcantara@example.com',
    'phone' => '0918 654 2219',
    'address' => 'Don Rufino Alonzo St, Cotabato City',
    'device_type' => 'Laptop',
    'device_brand' => 'Lenovo',
    'device_model' => 'IdeaPad 3 15"',
    'issue_category' => 'Battery / Power Issue',
    'problem_description' => 'Good day! My Lenovo IdeaPad 3 battery drains in under 25 minutes and shows a plugged-in not charging alert. Could I get an estimated cost for battery replacement?',
]);
$inq2['inquiry']->update([
    'status' => Inquiry::STATUS_NEW,
    'last_activity_at' => now()->subMinutes(35),
]);

$inq3 = $inquiryService->createInquiry([
    'name' => 'Patricia Morales',
    'email' => 'patricia.morales@example.com',
    'phone' => '0919 412 8890',
    'address' => 'Quezon Ave, Cotabato City',
    'device_type' => 'Tablet',
    'device_brand' => 'Apple',
    'device_model' => 'iPad 9th Gen',
    'issue_category' => 'Charging Port Issue',
    'problem_description' => 'My iPad 9th Gen only charges when I hold the lightning cable at an angle. Is this usually a port cleaning or full replacement?',
]);
InquiryMessage::query()->create([
    'inquiry_id' => $inq3['inquiry']->id,
    'sender_type' => 'staff',
    'sender_id' => $manager->id,
    'sender_name' => $manager->name,
    'message' => 'Hi Patricia! We can inspect the lightning port under our microscope first—sometimes lint buildup causes loose contact, otherwise we will give you a full replacement estimate before any work starts.',
    'is_internal_note' => false,
    'created_at' => now()->subHours(2),
    'updated_at' => now()->subHours(2),
]);
$inq3['inquiry']->update([
    'status' => Inquiry::STATUS_WAITING_FOR_STAFF,
    'last_activity_at' => now()->subHours(1),
]);

// Add a couple extra realistic SystemNotifications so Notifications view looks crisp
SystemNotification::query()->create([
    'type' => 'New customer inquiry',
    'channel' => 'In-App',
    'message' => 'Jerome Alcantara submitted inquiry '.$inq2['inquiry']->reference_number.' for Lenovo IdeaPad 3 15".',
    'is_read' => false,
]);
SystemNotification::query()->create([
    'type' => 'Quotation approved',
    'channel' => 'Email',
    'message' => 'Dennis Lim approved repair estimate v1 for RS-2042 (iPhone 12 Pro). Awaiting technician assignment.',
    'is_read' => false,
]);

// Refresh relations to capture exact target IDs & URLs for Playwright
$ticketProgress->refresh();
$ticketProgress->load('repairOrder');

$targets = [
    'dbPath' => $screenshotDb,
    'staffLoginPath' => '/'.trim((string) config('auth.staff_login_path', 'staff-portal'), '/'),
    'trackingRef' => $ticketProgress->trackingReference(),
    'inquiryId' => $inq1['inquiry']->id,
    'inquiryConversationPath' => '/inquiry/c/'.$inq1['plain_token'],
    'workbenchTicketKey' => $ticketWorkbench->ticket_number,
    'quotationTicketKey' => $ticketQuotation->ticket_number,
    'estimateFormTicketKey' => $ticketWorkbench->ticket_number,
    'progressTicketKey' => $ticketProgress->ticket_number,
    'statusFormTicketKey' => $ticketTesting->ticket_number,
    'receiptInvoiceKey' => $ticketReleased->invoice->invoice_number,
    'paymentInvoiceKey' => $ticketUnpaidReady->invoice->invoice_number,
    'releaseInvoiceKey' => $ticketPaidUnreleased->invoice->invoice_number,
];

file_put_contents($root.'/scripts/.screenshot-targets.json', json_encode($targets, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo json_encode($targets, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
