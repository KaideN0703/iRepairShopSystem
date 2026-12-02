<?php

namespace App\Events;

use App\Models\CustomerMessage;
use App\Models\RepairTicket;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CustomerMessageSent
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public RepairTicket $ticket,
        public CustomerMessage $message,
    ) {}
}
