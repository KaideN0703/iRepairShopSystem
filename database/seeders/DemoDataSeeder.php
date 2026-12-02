<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Device;
use App\Models\DeviceRepairHistory;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\RepairTicketLog;
use App\Models\RepairTicketPart;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warranty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        $lea = User::query()->where('email', 'lea@irepair.com')->first();
        if (! $lea) {
            $lea = User::query()->create([
                'name' => 'Lea Ramos',
                'email' => 'lea@irepair.com',
                'role' => 'Shop Manager',
                'contact_number' => '+63 917 801 4401',
                'specialty' => 'Operations & Front Desk',
                'password' => $password,
            ]);
        }

        $jun = User::query()->firstOrCreate(
            ['email' => 'jun@irepair.com'],
            [
                'name' => 'Jun Reyes',
                'role' => 'Technician',
                'contact_number' => '+63 917 612 3309',
                'specialty' => 'OLED Displays & Micro-soldering',
                'password' => $password,
            ]
        );

        $carlo = User::query()->firstOrCreate(
            ['email' => 'carlo@irepair.com'],
            [
                'name' => 'Carlo Mendoza',
                'role' => 'Technician',
                'contact_number' => '+63 918 224 9182',
                'specialty' => 'iPad Glass & Battery Replacement',
                'password' => $password,
            ]
        );

        $aileen = User::query()->firstOrCreate(
            ['email' => 'aileen@irepair.com'],
            [
                'name' => 'Aileen Santos',
                'role' => 'Technician',
                'contact_number' => '+63 919 340 7781',
                'specialty' => 'Laptops, NVMe Storage & Motherboards',
                'password' => $password,
            ]
        );

        $partBattery = Part::query()->where('code', 'P-002')->first();
        $partDisplayA54 = Part::query()->where('code', 'P-005')->first();
        $supMetro = Supplier::query()->where('name', 'MetroTech Parts PH')->first();

        $cMarites = Customer::query()->create([
            'name' => 'Marites Dela Cruz',
            'mobile' => '0917 555 1234',
            'email' => 'marites.delacruz@example.com',
            'address' => '42 Rizal Ave, Quezon City',
        ]);
        $cGrace = Customer::query()->create([
            'name' => 'Grace Villanueva',
            'mobile' => '0918 442 1234',
            'email' => 'grace.villanueva@example.com',
            'address' => '18 Katipunan Rd, Quezon City',
        ]);
        $cRolando = Customer::query()->create([
            'name' => 'Rolando Tan',
            'mobile' => '0919 881 1234',
            'email' => 'rolando.tan@example.com',
            'address' => '90 Shaw Blvd, Mandaluyong',
        ]);
        $cPrincess = Customer::query()->create([
            'name' => 'Princess Mae Ocampo',
            'mobile' => '0917 310 5589',
            'email' => 'princess.ocampo@example.com',
            'address' => '15 España Blvd, Manila',
        ]);
        $cNoel = Customer::query()->create([
            'name' => 'Noel Bautista',
            'mobile' => '0920 645 7712',
            'email' => 'noel.bautista@example.com',
            'address' => '7 Ortigas Center, Pasig',
        ]);
        $cMaricel = Customer::query()->create([
            'name' => 'Maricel Sy',
            'mobile' => '0917 992 4018',
            'email' => 'maricel.sy@example.com',
            'address' => '102 Banawe St, Quezon City',
        ]);
        $cDennis = Customer::query()->create([
            'name' => 'Dennis Lim',
            'mobile' => '0918 205 6631',
            'email' => 'dennis.lim@example.com',
            'address' => '23 Timog Ave, Quezon City',
        ]);

        $seedTickets = [
            [
                'number' => 'RS-2039',
                'customer' => $cGrace,
                'type' => 'Phone',
                'model' => 'iPhone 12',
                'serial' => '356789102345611',
                'acc' => 'Silicone case',
                'problem' => 'Battery drains under 3 hours and gets warm while charging.',
                'status' => 'Ready for pickup',
                'tech' => $jun,
                'due_date' => now()->toDateString(),
                'due_label' => 'Today',
                'findings' => 'Battery health degraded to 71% with high internal resistance.',
                'explain' => 'The repair is finished and tested. Bring your ticket and a valid ID to collect it.',
                'labor' => 500.00,
                'est' => 1700.00,
                'paid' => false,
                'part' => $partBattery,
            ],
            [
                'number' => 'RS-2037',
                'customer' => $cPrincess,
                'type' => 'Phone',
                'model' => 'Oppo A57',
                'serial' => '864211059920144',
                'acc' => 'Charger cable',
                'problem' => 'Loose USB-C charging port; only charges when angled.',
                'status' => 'Testing',
                'tech' => $carlo,
                'due_date' => now()->toDateString(),
                'due_label' => 'Today',
                'findings' => 'Worn charging port pins replaced with new Oppo flex assembly.',
                'explain' => 'New charging port flex fitted and undergoing 2-hour fast-charge test.',
                'labor' => 450.00,
                'est' => 800.00,
                'paid' => false,
                'part' => null,
            ],
            [
                'number' => 'RS-2041',
                'customer' => $cMarites,
                'type' => 'Phone',
                'model' => 'Samsung Galaxy A54',
                'serial' => '359011882736450',
                'acc' => 'Charger and case',
                'problem' => 'Cracked display after accidental drop; touch unresponsive on lower half.',
                'status' => 'In Progress',
                'tech' => $jun,
                'due_date' => now()->addDay()->toDateString(),
                'due_label' => 'Oct 30',
                'findings' => 'Cracked display glass and OLED panel underneath on Galaxy A54. Frame corners inspected clean.',
                'explain' => 'The screen glass and the display underneath are broken. A new display assembly is being fitted.',
                'labor' => 650.00,
                'est' => 4000.00,
                'paid' => false,
                'part' => $partDisplayA54,
            ],
            [
                'number' => 'RS-2032',
                'customer' => $cRolando,
                'type' => 'Phone',
                'model' => 'Samsung Galaxy A12',
                'serial' => '354492019283741',
                'acc' => null,
                'problem' => 'No display backlight after water splash.',
                'status' => 'Diagnosing',
                'tech' => $jun,
                'due_date' => now()->addDay()->toDateString(),
                'due_label' => 'Oct 30',
                'findings' => 'Checking display connector for corrosion under microscope.',
                'explain' => 'Our technician is inspecting the internal display connector for moisture damage.',
                'labor' => 500.00,
                'est' => 1500.00,
                'paid' => false,
                'part' => null,
            ],
            [
                'number' => 'RS-2038',
                'customer' => $cNoel,
                'type' => 'Laptop',
                'model' => 'Acer Aspire 5',
                'serial' => 'NXA77SP00419203',
                'acc' => '65W AC charger',
                'problem' => 'Hinge stiffness and intermittent screen flicker when opening lid.',
                'status' => 'Diagnosing',
                'tech' => $aileen,
                'due_date' => now()->addDays(2)->toDateString(),
                'due_label' => 'Oct 31',
                'findings' => 'Testing eDP display cable routing near left hinge.',
                'explain' => 'Inspecting the laptop hinge mount and internal display ribbon.',
                'labor' => 850.00,
                'est' => 1850.00,
                'paid' => false,
                'part' => null,
            ],
            [
                'number' => 'RS-2033',
                'customer' => $cMaricel,
                'type' => 'Tablet',
                'model' => 'iPad 9th generation',
                'serial' => 'DLX92817465Q',
                'acc' => 'Folio cover',
                'problem' => 'Shattered front touch digitizer glass; LCD image intact.',
                'status' => 'In Progress',
                'tech' => $carlo,
                'due_date' => now()->addDays(3)->toDateString(),
                'due_label' => 'Nov 1',
                'findings' => 'Digitizer glass separation complete; bonding new iPad 9 touch glass.',
                'explain' => 'Replacing the outer touch glass while preserving the original display panel.',
                'labor' => 900.00,
                'est' => 1850.00,
                'paid' => false,
                'part' => null,
            ],
            [
                'number' => 'RS-2040',
                'customer' => $cRolando,
                'type' => 'Laptop',
                'model' => 'Lenovo IdeaPad 3',
                'serial' => 'PF3K9812',
                'acc' => 'Laptop sleeve & charger',
                'problem' => 'Battery swollen and fails to hold charge; shuts off without AC adapter.',
                'status' => 'Waiting for parts',
                'tech' => $aileen,
                'due_date' => now()->addDays(4)->toDateString(),
                'due_label' => 'Nov 2',
                'findings' => 'Primary 3-cell battery cells degraded. Awaiting Battery Lenovo IdeaPad 3 restock.',
                'explain' => 'The fault is identified. We are waiting for the replacement battery to arrive.',
                'labor' => 700.00,
                'est' => 2850.00,
                'paid' => false,
                'part' => null,
            ],
            [
                'number' => 'RS-2036',
                'customer' => $cDennis,
                'type' => 'Phone',
                'model' => 'Xiaomi Redmi Note 12',
                'serial' => '867192045518293',
                'acc' => 'Clear TPU case',
                'problem' => 'Power button stuck and random reboot loop.',
                'status' => 'Pending Diagnosis',
                'tech' => null,
                'due_date' => now()->addDays(5)->toDateString(),
                'due_label' => 'Nov 3',
                'findings' => null,
                'explain' => 'Device received at the counter and queued for bench diagnosis.',
                'labor' => 450.00,
                'est' => 950.00,
                'paid' => false,
                'part' => null,
            ],
            [
                'number' => 'RS-2034',
                'customer' => $cNoel,
                'type' => 'Phone',
                'model' => 'Samsung Galaxy S21 FE',
                'serial' => '358812093411220',
                'acc' => null,
                'problem' => 'Ear speaker muffled during calls.',
                'status' => 'Ready for pickup',
                'tech' => $jun,
                'due_date' => now()->subDay()->toDateString(),
                'due_label' => null,
                'findings' => 'Replaced top earpiece module and cleaned mesh grille.',
                'explain' => 'Earpiece audio restored and paid; ready for signed release.',
                'labor' => 800.00,
                'est' => 800.00,
                'paid' => true,
                'part' => null,
            ],
            [
                'number' => 'RS-2035',
                'customer' => $cGrace,
                'type' => 'Phone',
                'model' => 'Samsung Galaxy A34',
                'serial' => '351120994827162',
                'acc' => null,
                'problem' => 'OLED screen replacement.',
                'status' => 'Released',
                'tech' => $jun,
                'due_date' => now()->subDays(2)->toDateString(),
                'due_label' => null,
                'findings' => 'Installed genuine service-pack OLED display.',
                'explain' => 'Completed and released to customer with 90-day warranty.',
                'labor' => 650.00,
                'est' => 3850.00,
                'paid' => true,
                'part' => null,
            ],
        ];

        foreach ($seedTickets as $row) {
            $device = Device::query()->create([
                'customer_id' => $row['customer']->id,
                'type' => $row['type'],
                'brand_model' => $row['model'],
                'serial_imei' => $row['serial'],
                'accessories' => $row['acc'],
            ]);

            $isApprovedStage = ! in_array($row['status'], ['Received', 'Pending Diagnosis', 'Diagnosing', 'Awaiting Approval', 'Declined / Closed'], true);

            $ticket = RepairTicket::query()->create([
                'ticket_number' => $row['number'],
                'customer_id' => $row['customer']->id,
                'device_id' => $device->id,
                'technician_id' => $row['tech']?->id,
                'problem_description' => $row['problem'],
                'agreed_estimate' => $row['est'],
                'estimate_agreed' => $isApprovedStage,
                'quotation_status' => $isApprovedStage ? 'Approved' : 'Pending',
                'approved_amount' => $isApprovedStage ? $row['est'] : null,
                'approved_quotation_version' => $isApprovedStage ? 1 : null,
                'status' => $row['status'],
                'due_date' => $row['due_date'],
                'due_label' => $row['due_label'],
                'powers_on' => true,
                'accessories_received' => ! empty($row['acc']),
                'sim_sd_removed' => true,
                'backup_offered' => true,
                'findings' => $row['findings'],
                'customer_explanation' => $row['explain'],
                'recommended_repair' => $row['findings'] ? 'Proceed with component replacement and bench QA.' : null,
                'labor_cost' => $row['labor'],
                'service_fee' => 0.00,
                'discount' => $row['number'] === 'RS-2041' ? 150.00 : 0.00,
                'signature_name' => $row['status'] === 'Released' ? $row['customer']->name : null,
                'released_at' => $row['status'] === 'Released' ? now()->subDay() : null,
            ]);

            DeviceRepairHistory::query()->create([
                'device_id' => $device->id,
                'repair_ticket_id' => $ticket->id,
                'reported_by_user_id' => $row['tech']?->id ?? $lea->id,
                'has_previous_repair' => $row['number'] === 'RS-2041' ? 'yes' : 'no',
                'previous_problem' => $row['number'] === 'RS-2041' ? 'Replaced cracked tempered glass and frame seal' : null,
                'previous_repair_performed' => $row['number'] === 'RS-2041' ? 'Outer glass reglue' : null,
                'previous_repair_date' => $row['number'] === 'RS-2041' ? 'About 6 months ago' : null,
                'previous_repair_provider' => $row['number'] === 'RS-2041' ? 'Mall kiosk repair stall' : null,
                'is_same_problem' => $row['number'] === 'RS-2041' ? 'yes' : null,
                'additional_info' => $row['number'] === 'RS-2041' ? 'Touch sensitivity became intermittent after a recent drop.' : null,
            ]);

            $invoice = Invoice::query()->create([
                'invoice_number' => 'INV-'.substr($row['number'], 3),
                'repair_ticket_id' => $ticket->id,
                'customer_id' => $row['customer']->id,
                'payment_status' => $row['paid'] ? 'Paid' : 'Unpaid',
                'payment_method' => $row['paid'] ? 'Cash' : null,
                'issued_at' => now()->subDay(),
                'paid_at' => $row['paid'] ? now()->subDay() : null,
            ]);

            if ($row['part'] instanceof Part) {
                $tp = RepairTicketPart::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'part_id' => $row['part']->id,
                    'part_name' => $row['part']->name,
                    'part_code' => $row['part']->code,
                    'unit_price' => $row['part']->unit_price,
                    'quantity' => 1,
                ]);

                $invoice->items()->create([
                    'repair_ticket_part_id' => $tp->id,
                    'item_type' => 'part',
                    'description' => $tp->part_name,
                    'subtitle' => 'Part from inventory',
                    'quantity' => 1,
                    'unit_price' => $tp->unit_price,
                    'amount' => $tp->unit_price,
                ]);
            }

            if ($row['labor'] > 0) {
                $invoice->items()->create([
                    'item_type' => 'labor',
                    'description' => 'Labor',
                    'subtitle' => 'Diagnosis and installation',
                    'quantity' => 1,
                    'unit_price' => $row['labor'],
                    'amount' => $row['labor'],
                ]);
            }

            if ($row['number'] === 'RS-2041') {
                $invoice->items()->create([
                    'item_type' => 'addon',
                    'description' => 'Screen protector',
                    'subtitle' => 'Add-on',
                    'quantity' => 1,
                    'unit_price' => 250.00,
                    'amount' => 250.00,
                ]);
            }

            $subtotal = (float) $invoice->items()->sum('amount');
            $totalDue = max(0.0, $subtotal - (float) $ticket->discount);

            $quotation = RepairQuotation::query()->create([
                'repair_ticket_id' => $ticket->id,
                'version' => 1,
                'created_by_user_id' => $row['tech']?->id ?? $lea->id,
                'identified_problem' => $row['findings'] ?: $row['problem'],
                'recommended_repair' => $row['findings'] ? 'Proceed with component replacement and bench QA.' : 'Initial inspection and repair',
                'parts_summary' => $row['part'] instanceof Part ? $row['part']->name : null,
                'parts_cost' => $row['part'] instanceof Part ? $row['part']->unit_price : 0.00,
                'labor_cost' => $row['labor'],
                'service_fee' => 0.00,
                'discount' => $ticket->discount,
                'estimated_total' => $totalDue > 0 ? $totalDue : $row['est'],
                'approval_status' => $isApprovedStage ? 'Approved' : 'Pending',
                'decided_at' => $isApprovedStage ? now()->subDay() : null,
                'recorded_by_user_id' => $isApprovedStage ? ($row['tech']?->id ?? $lea->id) : null,
            ]);

            if ($isApprovedStage) {
                $ticket->update(['approved_amount' => $quotation->estimated_total]);
            }

            $invoice->update([
                'approved_quotation_id' => $isApprovedStage ? $quotation->id : null,
                'subtotal' => $subtotal,
                'discount' => $ticket->discount,
                'total_due' => $totalDue,
                'amount_received' => $row['paid'] ? $totalDue : 0.00,
            ]);

            RepairTicketLog::query()->create([
                'repair_ticket_id' => $ticket->id,
                'user_id' => $lea->id,
                'actor_name' => 'Front desk',
                'event_text' => 'Device received at the counter.',
            ]);

            if ($row['number'] === 'RS-2041') {
                RepairTicketLog::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'user_id' => $jun->id,
                    'actor_name' => 'Jun Reyes',
                    'event_text' => 'Diagnosis saved.',
                ]);
                RepairTicketLog::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'user_id' => $lea->id,
                    'actor_name' => 'Front desk',
                    'event_text' => 'Customer approved the quote.',
                ]);
                RepairTicketLog::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'user_id' => $jun->id,
                    'actor_name' => 'Jun Reyes',
                    'event_text' => 'Repair started. LCD Samsung Galaxy A54 OLED came off stock.',
                ]);

                CustomerMessage::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'sender_type' => 'staff',
                    'sender_name' => 'Jun Reyes, technician',
                    'body' => 'Hi Marites, we have started replacing the display of your Galaxy A54.',
                    'is_read' => true,
                ]);
                CustomerMessage::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'sender_type' => 'customer',
                    'sender_name' => 'Marites Dela Cruz',
                    'body' => 'Thank you. Can I pick it up tomorrow afternoon?',
                    'is_read' => true,
                ]);
                CustomerMessage::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'sender_type' => 'staff',
                    'sender_name' => 'Lea Ramos, shop manager',
                    'body' => 'Yes. It should be ready on Oct 30, and we will message you when it is.',
                    'is_read' => true,
                ]);
            }

            if ($row['number'] === 'RS-2035') {
                Warranty::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'customer_id' => $cGrace->id,
                    'parts_covered' => 'OLED Display Assembly A34',
                    'starts_at' => now()->subDay()->toDateString(),
                    'expires_at' => now()->addDays(89)->toDateString(),
                ]);
            }
        }

        $ticket2041 = RepairTicket::query()->where('ticket_number', 'RS-2041')->first();
        $ticket2039 = RepairTicket::query()->where('ticket_number', 'RS-2039')->first();

        if ($partDisplayA54 && $ticket2041) {
            StockMovement::query()->create([
                'part_id' => $partDisplayA54->id,
                'part_name' => $partDisplayA54->name,
                'repair_ticket_id' => $ticket2041->id,
                'ticket_number' => 'RS-2041',
                'type' => 'used',
                'quantity' => 1,
                'supplier_name' => $partDisplayA54->supplier_name,
                'user_id' => $jun->id,
            ]);
        }

        if ($partBattery && $ticket2039) {
            StockMovement::query()->create([
                'part_id' => $partBattery->id,
                'part_name' => $partBattery->name,
                'repair_ticket_id' => $ticket2039->id,
                'ticket_number' => 'RS-2039',
                'type' => 'used',
                'quantity' => 1,
                'supplier_name' => $partBattery->supplier_name,
                'user_id' => $jun->id,
            ]);
        }

        if ($supMetro && $partDisplayA54) {
            StockMovement::query()->create([
                'part_id' => $partDisplayA54->id,
                'part_name' => $partDisplayA54->name,
                'type' => 'in',
                'quantity' => 5,
                'supplier_name' => $supMetro->name,
                'user_id' => $lea->id,
            ]);
        }

        SystemNotification::query()->create([
            'type' => 'Ready-for-pickup alert',
            'channel' => 'Email',
            'message' => 'Grace Villanueva was notified that RS-2039 is ready for pickup.',
            'repair_ticket_id' => $ticket2039?->id,
            'is_read' => false,
        ]);
        SystemNotification::query()->create([
            'type' => 'Low inventory alert',
            'channel' => 'Email',
            'message' => 'Battery iPhone 12 dropped to 1 in stock. Restock alert sent.',
            'is_read' => false,
        ]);
        SystemNotification::query()->create([
            'type' => 'Repair status update',
            'channel' => 'Email',
            'message' => 'Jun Reyes started the repair on RS-2041. LCD Samsung Galaxy A54 OLED came off stock.',
            'repair_ticket_id' => $ticket2041?->id,
            'is_read' => true,
        ]);

        $activities = [
            ['user', 'Jun Reyes', 'RS-2041', 'Jun Reyes started the repair on RS-2041. LCD Samsung Galaxy A54 OLED came off stock.'],
            ['inventory', 'Jun Reyes', 'RS-2041', 'LCD Samsung Galaxy A54 OLED used on RS-2041. Stock now 4.'],
            ['user', 'Lea Ramos', 'RS-2036', 'Lea Ramos received RS-2036 from Dennis Lim. No technician assigned yet.'],
            ['user', 'Lea Ramos', 'RS-2039', 'Grace Villanueva was notified that RS-2039 is ready for pickup.'],
            ['inventory', 'System', null, 'Battery iPhone 12 dropped to 1 in stock. Restock alert sent.'],
            ['user', 'Lea Ramos', 'RS-2035', 'RS-2035 was released to Grace Villanueva with her signature.'],
            ['login', 'Lea Ramos', null, 'Signed in'],
            ['login', 'Jun Reyes', null, 'Signed in'],
            ['login', 'Carlo Mendoza', null, 'Signed in'],
        ];
        foreach (array_reverse($activities) as [$cat, $actor, $tid, $txt]) {
            AuditLog::query()->create([
                'category' => $cat,
                'actor_name' => $actor,
                'ticket_number' => $tid,
                'action_text' => $txt,
                'ip_address' => '127.0.0.1',
            ]);
        }
    }
}
