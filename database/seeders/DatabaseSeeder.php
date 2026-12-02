<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\MonthlyRevenue;
use App\Models\Part;
use App\Models\RolePermission;
use App\Models\ShopSetting;
use App\Models\Supplier;
use App\Models\SupplierPurchase;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        $lea = User::query()->create([
            'name' => 'Lea Ramos',
            'email' => 'lea@irepair.com',
            'role' => 'Shop Manager',
            'contact_number' => '+63 917 801 4401',
            'specialty' => 'Operations & Front Desk',
            'password' => $password,
        ]);

        $admin = User::query()->create([
            'name' => 'Marco Reyes',
            'email' => 'admin@irepair.com',
            'role' => 'Administrator',
            'contact_number' => '+63 917 801 4400',
            'specialty' => 'System Administration',
            'password' => $password,
        ]);

        User::query()->create([
            'name' => 'Jun Reyes',
            'email' => 'jun@irepair.com',
            'role' => 'Technician',
            'contact_number' => '+63 917 612 3309',
            'specialty' => 'OLED Displays & Micro-soldering',
            'password' => $password,
        ]);

        User::query()->create([
            'name' => 'Rico Dizon',
            'email' => 'inventory@irepair.com',
            'role' => 'Inventory Staff',
            'contact_number' => '+63 917 509 1120',
            'specialty' => 'Parts Stock & Suppliers',
            'password' => $password,
        ]);

        User::query()->create([
            'name' => 'Mina Castro',
            'email' => 'cashier@irepair.com',
            'role' => 'Cashier',
            'contact_number' => '+63 917 509 1144',
            'specialty' => 'Counter Billing & Release',
            'password' => $password,
        ]);

        foreach (RolePermission::DEFAULT_MATRIX as $module => $flags) {
            foreach (User::ROLES as $index => $role) {
                RolePermission::query()->create([
                    'module' => $module,
                    'role' => $role,
                    'is_allowed' => $flags[$index],
                ]);
            }
        }

        foreach (ShopSetting::allKeyed() as $key => $value) {
            ShopSetting::setValue($key, $value);
        }

        $supMetro = Supplier::query()->create([
            'name' => 'MetroTech Parts PH',
            'contact_number' => '+63 2 8812 4500',
            'parts_supplied' => 'Samsung & iPhone OLED/LCD displays, replacement batteries',
        ]);
        $supGizmo = Supplier::query()->create([
            'name' => 'GizmoSupply Manila',
            'contact_number' => '+63 917 440 8821',
            'parts_supplied' => 'iPad LCD assemblies, Oppo & Xiaomi batteries and LCDs',
        ]);
        $supDigi = Supplier::query()->create([
            'name' => 'DigiCore Wholesale',
            'contact_number' => '+63 918 773 1904',
            'parts_supplied' => 'Laptop & smartphone replacement batteries and LCD panels',
        ]);

        SupplierPurchase::query()->create([
            'supplier_id' => $supMetro->id,
            'supplier_name' => $supMetro->name,
            'part_name' => 'LCD Samsung Galaxy A54 OLED',
            'quantity' => 5,
            'total_cost' => 16000.00,
            'purchase_date' => 'Oct 20, 2026',
        ]);
        SupplierPurchase::query()->create([
            'supplier_id' => $supGizmo->id,
            'supplier_name' => $supGizmo->name,
            'part_name' => 'Battery Oppo A57',
            'quantity' => 6,
            'total_cost' => 5100.00,
            'purchase_date' => 'Oct 15, 2026',
        ]);
        SupplierPurchase::query()->create([
            'supplier_id' => $supDigi->id,
            'supplier_name' => $supDigi->name,
            'part_name' => 'Battery Lenovo IdeaPad 3',
            'quantity' => 4,
            'total_cost' => 8600.00,
            'purchase_date' => 'Oct 08, 2026',
        ]);

        $seededParts = [
            [
                'code' => 'P-001',
                'barcode' => '8901000001011',
                'name' => 'Battery Samsung Galaxy A54',
                'category' => Part::CATEGORY_BATTERY,
                'compatible_model' => 'Samsung Galaxy A54 5G (EB-BA546ABY)',
                'bin_location' => 'Rack B-01',
                'supplier' => $supMetro,
                'unit_price' => 1350.00,
                'stock_quantity' => 6,
                'reorder_level' => 3,
            ],
            [
                'code' => 'P-002',
                'barcode' => '8901000001028',
                'name' => 'Battery iPhone 12',
                'category' => Part::CATEGORY_BATTERY,
                'compatible_model' => 'iPhone 12 / 12 Pro (A2479)',
                'bin_location' => 'Rack B-02',
                'supplier' => $supMetro,
                'unit_price' => 1200.00,
                'stock_quantity' => 5,
                'reorder_level' => 3,
            ],
            [
                'code' => 'P-003',
                'barcode' => '8901000001035',
                'name' => 'Battery Oppo A57',
                'category' => Part::CATEGORY_BATTERY,
                'compatible_model' => 'Oppo A57 / A77 (BLP923)',
                'bin_location' => 'Rack B-03',
                'supplier' => $supGizmo,
                'unit_price' => 850.00,
                'stock_quantity' => 6,
                'reorder_level' => 4,
            ],
            [
                'code' => 'P-004',
                'barcode' => '8902000002018',
                'name' => 'LCD iPad 9th Gen Assembly',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'iPad 9th Gen 10.2" (A2602/A2603)',
                'bin_location' => 'Rack L-01',
                'supplier' => $supGizmo,
                'unit_price' => 2950.00,
                'stock_quantity' => 4,
                'reorder_level' => 2,
            ],
            [
                'code' => 'P-005',
                'barcode' => '8902000002025',
                'name' => 'LCD Samsung Galaxy A54 OLED',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'Samsung Galaxy A54 (SM-A546)',
                'bin_location' => 'Rack L-02',
                'supplier' => $supMetro,
                'unit_price' => 3200.00,
                'stock_quantity' => 5,
                'reorder_level' => 2,
            ],
            [
                'code' => 'P-006',
                'barcode' => '8902000002032',
                'name' => 'LCD iPhone 12 OLED',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'iPhone 12 / 12 Pro (6.1" Super Retina)',
                'bin_location' => 'Rack L-03',
                'supplier' => $supMetro,
                'unit_price' => 3600.00,
                'stock_quantity' => 4,
                'reorder_level' => 2,
            ],
            [
                'code' => 'P-007',
                'barcode' => '8901000001042',
                'name' => 'Battery Xiaomi Redmi Note 12',
                'category' => Part::CATEGORY_BATTERY,
                'compatible_model' => 'Redmi Note 12 4G/5G (BN5M)',
                'bin_location' => 'Rack B-04',
                'supplier' => $supGizmo,
                'unit_price' => 900.00,
                'stock_quantity' => 5,
                'reorder_level' => 2,
            ],
            [
                'code' => 'P-008',
                'barcode' => '8902000002049',
                'name' => 'LCD Tecno Camon 20 Pro',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'Tecno Camon 20 Pro / 20s Pro',
                'bin_location' => 'Rack L-04',
                'supplier' => $supMetro,
                'unit_price' => 1950.00,
                'stock_quantity' => 4,
                'reorder_level' => 2,
            ],
            [
                'code' => 'P-009',
                'barcode' => '8901000001059',
                'name' => 'Battery Lenovo IdeaPad 3',
                'category' => Part::CATEGORY_BATTERY,
                'compatible_model' => 'Lenovo IdeaPad 3 15" (L19M3PF7)',
                'bin_location' => 'Rack B-05',
                'supplier' => $supDigi,
                'unit_price' => 2150.00,
                'stock_quantity' => 3,
                'reorder_level' => 2,
            ],
            [
                'code' => 'P-010',
                'barcode' => '8902000002056',
                'name' => 'LCD Oppo A57 Display',
                'category' => Part::CATEGORY_LCD,
                'compatible_model' => 'Oppo A57 / A57s 6.56" IPS',
                'bin_location' => 'Rack L-05',
                'supplier' => $supGizmo,
                'unit_price' => 1650.00,
                'stock_quantity' => 5,
                'reorder_level' => 2,
            ],
        ];

        foreach ($seededParts as $item) {
            Part::query()->create([
                'code' => $item['code'],
                'barcode' => $item['barcode'],
                'name' => $item['name'],
                'category' => $item['category'],
                'compatible_model' => $item['compatible_model'],
                'bin_location' => $item['bin_location'],
                'supplier_id' => $item['supplier']->id,
                'supplier_name' => $item['supplier']->name,
                'unit_price' => $item['unit_price'],
                'stock_quantity' => $item['stock_quantity'],
                'reorder_level' => $item['reorder_level'],
            ]);
        }

        $incomeMonths = [
            [1, 'Jan', 38000],
            [2, 'Feb', 42000],
            [3, 'Mar', 45000],
            [4, 'Apr', 41000],
            [5, 'May', 52000],
            [6, 'Jun', 49000],
            [7, 'Jul', 56000],
            [8, 'Aug', 61000],
            [9, 'Sep', 58000],
            [10, 'Oct', 64000],
        ];
        foreach ($incomeMonths as [$num, $short, $amt]) {
            MonthlyRevenue::query()->create([
                'year' => 2026,
                'month_number' => $num,
                'month_short' => $short,
                'amount' => $amt,
            ]);
        }

        AuditLog::query()->create([
            'category' => 'login',
            'actor_name' => 'Marco Reyes',
            'ticket_number' => null,
            'action_text' => 'Signed in',
            'ip_address' => '127.0.0.1',
        ]);
        AuditLog::query()->create([
            'category' => 'login',
            'actor_name' => 'Lea Ramos',
            'ticket_number' => null,
            'action_text' => 'Signed in',
            'ip_address' => '127.0.0.1',
        ]);

        DatabaseBackup::query()->create([
            'name' => 'Backup 1',
            'filename' => 'initial_seed.sqlite',
            'destination' => 'Local',
            'size_label' => '164 KB',
            'created_by' => $lea->id,
        ]);

        if (app()->environment('testing') || (bool) env('SEED_DEMO_DATA', false)) {
            $this->call(DemoDataSeeder::class);
        }
    }
}
