<?php

namespace App\Events;

use App\Models\RepairTicket;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RepairStatusUpdated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public RepairTicket $ticket,
        public string $previousStatus,
        public bool $notifyCustomer = true,
        public ?string $actorName = null,
    ) {}
}
