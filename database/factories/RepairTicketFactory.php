<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Device;
use App\Models\RepairTicket;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RepairTicket>
 */
class RepairTicketFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_number' => 'RS-'.fake()->unique()->numberBetween(3000, 9999),
            'customer_id' => Customer::factory(),
            'device_id' => static fn (array $attributes) => Device::factory()->state(['customer_id' => $attributes['customer_id']]),
            'technician_id' => null,
            'problem_description' => 'Cracked display glass',
            'agreed_estimate' => 3500.00,
            'estimate_agreed' => true,
            'status' => 'Received',
            'due_date' => now()->addDays(2),
            'powers_on' => true,
            'accessories_received' => true,
            'sim_sd_removed' => false,
            'backup_offered' => true,
            'labor_cost' => 500.00,
            'service_fee' => 0.00,
            'discount' => 0.00,
        ];
    }
}
