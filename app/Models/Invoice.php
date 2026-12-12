<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'invoice_number',
    'repair_ticket_id',
    'repair_order_payment_id',
    'paid_device_label',
    'customer_id',
    'approved_quotation_id',
    'subtotal',
    'discount',
    'total_due',
    'amount_received',
    'change_given',
    'payment_status',
    'payment_method',
    'payment_reference',
    'issued_at',
    'paid_at',
    'processed_by_user_id',
])]
class Invoice extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total_due' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_given' => 'decimal:2',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'invoice_number';
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<RepairQuotation, $this>
     */
    public function approvedQuotation(): BelongsTo
    {
        return $this->belongsTo(RepairQuotation::class, 'approved_quotation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function counterActionUrl(): string
    {
        $ticket = $this->repairTicket;
        if (! $ticket?->repairOrder) {
            return route('invoices.show', $this);
        }

        return route('repair-orders.show', ['repairOrder' => $ticket->repairOrder, 'device' => $ticket->id])
            .($this->isPaid() ? '#order-release-heading' : '#order-payment-heading');
    }

    /** @return BelongsTo<RepairOrderPayment, $this> */
    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(RepairOrderPayment::class, 'repair_order_payment_id');
    }

    /**
     * Money handed over at the counter. An order payment holds it once for all the invoices it covers.
     *
     * @return array{received: float, change: float, shared_receipt: ?string}
     */
    public function tender(): array
    {
        $payment = $this->orderPayment;

        return [
            'received' => (float) ($payment->amount_received ?? $this->amount_received),
            'change' => (float) ($payment->change_given ?? $this->change_given),
            'shared_receipt' => $payment !== null && $payment->invoices()->count() > 1 ? $payment->receiptNumber() : null,
        ];
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'Paid';
    }

    public function balanceDue(): float
    {
        if ($this->isPaid()) {
            return 0.0;
        }

        return max(0.0, (float) $this->total_due - (float) $this->amount_received);
    }
}
