<?php

namespace App\Events;

use App\Models\Part;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when a deduction first takes a part down to its reorder level. Dispatched only after
 * the stock change commits, so a rolled-back deduction never sends an alert.
 */
class LowStockDetected implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Part $part,
    ) {}
}
