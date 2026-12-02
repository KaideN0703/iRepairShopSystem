<?php

namespace App\Services;

use App\Events\PaymentRecorded;
use App\Events\RepairStatusUpdated;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MonthlyRevenue;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoicePaymentService
{
    public function __construct(
        public AuditService $auditService,
    ) {}

    public function syncInvoiceForTicket(RepairTicket $ticket, ?RepairQuotation $approvedQuotation = null): Invoice
    {
        return DB::transaction(function () use ($ticket, $approvedQuotation): Invoice {
            $ticket->load(['partsUsed', 'invoice.items', 'approvedQuotation']);
            $quotation = $approvedQuotation ?? $ticket->approvedQuotation;

            $suffix = preg_replace('/^RS-/i', '', $ticket->ticket_number) ?: (string) $ticket->id;
            $invoiceNumber = 'INV-'.$suffix;

            $invoice = Invoice::query()->firstOrCreate(
                ['repair_ticket_id' => $ticket->id],
                [
                    'invoice_number' => $invoiceNumber,
                    'customer_id' => $ticket->customer_id,
                    'approved_quotation_id' => $quotation?->id,
                    'issued_at' => now(),
                    'payment_status' => 'Unpaid',
                ]
            );

            // Never mutate line items or totals on an already-paid transaction.
            if ($invoice->isPaid()) {
                return $invoice->fresh(['items', 'customer', 'repairTicket.device', 'repairTicket.technician', 'approvedQuotation']) ?? $invoice;
            }

            if ($quotation !== null && $invoice->approved_quotation_id !== $quotation->id) {
                $invoice->approved_quotation_id = $quotation->id;
                $invoice->save();
            }

            $invoice->items()->whereIn('item_type', ['part', 'labor', 'fee', 'quoted_parts'])->delete();

            if ($quotation !== null) {
                if ((float) $quotation->parts_cost > 0) {
                    $invoice->items()->create([
                        'item_type' => 'quoted_parts',
                        'description' => $quotation->parts_summary ?: 'Approved replacement parts',
                        'subtitle' => "Quotation v{$quotation->version} approved parts",
                        'quantity' => 1,
                        'unit_price' => $quotation->parts_cost,
                        'amount' => $quotation->parts_cost,
                    ]);
                }

                if ((float) $quotation->labor_cost > 0) {
                    $invoice->items()->create([
                        'item_type' => 'labor',
                        'description' => 'Labor',
                        'subtitle' => "Quotation v{$quotation->version} — ".($quotation->recommended_repair ?: 'Diagnosis and repair'),
                        'quantity' => 1,
                        'unit_price' => $quotation->labor_cost,
                        'amount' => $quotation->labor_cost,
                    ]);
                }

                if ((float) $quotation->service_fee > 0) {
                    $invoice->items()->create([
                        'item_type' => 'fee',
                        'description' => 'Service fee',
                        'subtitle' => 'Bench inspection & handling',
                        'quantity' => 1,
                        'unit_price' => $quotation->service_fee,
                        'amount' => $quotation->service_fee,
                    ]);
                }

                $invoice->discount = $quotation->discount;
                $subtotal = (float) $quotation->parts_cost + (float) $quotation->labor_cost + (float) $quotation->service_fee;
                $totalDue = (float) $quotation->estimated_total;

                $invoice->update([
                    'approved_quotation_id' => $quotation->id,
                    'subtotal' => $subtotal,
                    'discount' => (float) $quotation->discount,
                    'total_due' => $totalDue,
                ]);

                return $invoice->fresh(['items', 'customer', 'repairTicket.device', 'repairTicket.technician', 'approvedQuotation']) ?? $invoice;
            }

            foreach ($ticket->partsUsed as $partUsed) {
                $invoice->items()->create([
                    'repair_ticket_part_id' => $partUsed->id,
                    'item_type' => 'part',
                    'description' => $partUsed->part_name,
                    'subtitle' => 'Part from inventory',
                    'quantity' => $partUsed->quantity,
                    'unit_price' => $partUsed->unit_price,
                    'amount' => $partUsed->lineTotal(),
                ]);
            }

            if ((float) $ticket->labor_cost > 0) {
                $invoice->items()->create([
                    'item_type' => 'labor',
                    'description' => 'Labor',
                    'subtitle' => 'Diagnosis and installation',
                    'quantity' => 1,
                    'unit_price' => $ticket->labor_cost,
                    'amount' => $ticket->labor_cost,
                ]);
            }

            if ((float) $ticket->service_fee > 0) {
                $invoice->items()->create([
                    'item_type' => 'fee',
                    'description' => 'Service fee',
                    'subtitle' => 'Bench inspection & handling',
                    'quantity' => 1,
                    'unit_price' => $ticket->service_fee,
                    'amount' => $ticket->service_fee,
                ]);
            }

            $invoice->discount = $ticket->discount;

            return $this->recalculateTotals($invoice);
        });
    }

    public function recalculateTotals(Invoice $invoice): Invoice
    {
        $subtotal = (float) $invoice->items()->sum('amount');
        $discount = (float) $invoice->discount;
        $totalDue = max(0.0, $subtotal - $discount);

        $invoice->update([
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total_due' => $totalDue,
        ]);

        return $invoice->fresh(['items', 'customer', 'repairTicket.device', 'repairTicket.technician', 'approvedQuotation']) ?? $invoice;
    }

    /**
     * @param  array{description: string, subtitle?: ?string, quantity: int, unit_price: float|string}  $data
     */
    public function addCustomItem(Invoice $invoice, array $data, User $actor): InvoiceItem
    {
        if ($invoice->isPaid()) {
            throw ValidationException::withMessages([
                'description' => 'Cannot modify items on a paid invoice.',
            ]);
        }

        $qty = max(1, (int) $data['quantity']);
        $unitPrice = max(0.0, (float) $data['unit_price']);

        $item = $invoice->items()->create([
            'item_type' => 'addon',
            'description' => trim($data['description']),
            'subtitle' => trim((string) ($data['subtitle'] ?? '')) ?: 'Add-on',
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'amount' => $qty * $unitPrice,
        ]);

        $this->recalculateTotals($invoice);

        $this->auditService->log(
            category: 'user',
            actionText: "{$actor->name} added line item '{$item->description}' to {$invoice->invoice_number}.",
            ticketNumber: $invoice->repairTicket?->ticket_number,
            user: $actor,
        );

        return $item;
    }

    public function removeCustomItem(InvoiceItem $item, User $actor): void
    {
        $invoice = $item->invoice;
        if ($invoice?->isPaid()) {
            throw ValidationException::withMessages([
                'item' => 'Cannot modify items on a paid invoice.',
            ]);
        }

        $desc = $item->description;
        $item->delete();

        if ($invoice) {
            $this->recalculateTotals($invoice);
            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} removed line item '{$desc}' from {$invoice->invoice_number}.",
                ticketNumber: $invoice->repairTicket?->ticket_number,
                user: $actor,
            );
        }
    }

    /**
     * Record counter payment on an eligible Ready-for-Pickup Approved invoice (Step 10).
     *
     * @param  array{payment_method: string, amount_received: float|string, payment_reference?: ?string}  $data
     */
    public function recordPayment(Invoice $invoice, array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor): Invoice {
            $lockedInvoice = Invoice::query()
                ->with(['repairTicket.quotations', 'customer', 'approvedQuotation'])
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            if ($lockedInvoice->isPaid()) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Payment has already been recorded for this invoice. Duplicate transactions are not allowed.',
                ]);
            }

            $ticket = $lockedInvoice->repairTicket;
            if ($ticket === null || ! $ticket->isEligibleForPayment()) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Only Ready-for-Pickup repairs with an approved quotation and unpaid status can be paid.',
                ]);
            }

            // Always verify against the customer-approved quotation total — Cashier cannot change the approved price.
            if ($ticket->approved_amount !== null) {
                $approvedTotal = (float) $ticket->approved_amount;
                if (abs((float) $lockedInvoice->total_due - $approvedTotal) > 0.009) {
                    $lockedInvoice = $this->syncInvoiceForTicket($ticket);
                }
            }

            $totalDue = (float) $lockedInvoice->total_due;
            $amountReceived = (float) $data['amount_received'];

            if ($amountReceived + 0.001 < $totalDue) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Amount received (₱'.number_format($amountReceived, 2).') is less than the approved total due (₱'.number_format($totalDue, 2).').',
                ]);
            }

            $changeGiven = max(0.0, $amountReceived - $totalDue);

            $lockedInvoice->update([
                'payment_status' => 'Paid',
                'payment_method' => $data['payment_method'],
                'payment_reference' => trim((string) ($data['payment_reference'] ?? '')) ?: null,
                'amount_received' => $amountReceived,
                'change_given' => $changeGiven,
                'paid_at' => now(),
                'processed_by_user_id' => $actor->id,
            ]);

            if ($totalDue > 0) {
                $now = now();
                $monthly = MonthlyRevenue::query()->firstOrCreate(
                    ['year' => (int) $now->format('Y'), 'month_number' => (int) $now->format('n')],
                    ['month_short' => $now->format('M'), 'amount' => 0]
                );
                $monthly->increment('amount', $totalDue);
            }

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: "Payment recorded ({$data['payment_method']}, ₱".number_format($totalDue, 2).") for {$lockedInvoice->invoice_number}. Awaiting handover release.",
                user: $actor,
            );

            event(new PaymentRecorded($lockedInvoice, $actor->name));

            return $lockedInvoice->fresh(['items', 'customer', 'repairTicket.device', 'repairTicket.technician', 'approvedQuotation', 'processedBy']) ?? $lockedInvoice;
        });
    }

    /**
     * Complete device pickup handover after payment has been recorded (Step 11).
     */
    public function releaseDevice(
        Invoice $invoice,
        User $actor,
        ?string $receivedByName = null,
        ?string $signatureSvgPath = null,
    ): RepairTicket {
        return DB::transaction(function () use ($invoice, $actor, $receivedByName, $signatureSvgPath): RepairTicket {
            $lockedInvoice = Invoice::query()
                ->with(['repairTicket.customer', 'repairTicket.device'])
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            $ticket = $lockedInvoice->repairTicket;
            if ($ticket === null) {
                throw ValidationException::withMessages([
                    'release' => 'No repair ticket is linked to this invoice.',
                ]);
            }

            if (! $lockedInvoice->isPaid()) {
                throw ValidationException::withMessages([
                    'release' => 'Payment must be recorded and marked Paid before the device can be released.',
                ]);
            }

            if ($ticket->status === 'Released') {
                throw ValidationException::withMessages([
                    'release' => 'This device has already been released.',
                ]);
            }

            if (! $ticket->isReadyForPickup() || ! $ticket->hasApprovedQuotation()) {
                throw ValidationException::withMessages([
                    'release' => 'Only Ready-for-Pickup repairs with an approved quotation and paid invoice can be released.',
                ]);
            }

            $previousStatus = $ticket->status;
            $recipient = trim((string) $receivedByName) ?: ($ticket->customer?->name ?? 'Customer');

            $ticket->update([
                'status' => 'Released',
                'released_at' => now(),
                'released_by_user_id' => $actor->id,
                'signature_name' => $recipient,
                'signature_svg_path' => trim((string) $signatureSvgPath) ?: null,
            ]);

            $ticket->ticketDevices()
                ->whereNotIn('status', [RepairTicket::STATUS_CANCELLED, RepairTicket::STATUS_ESTIMATE_DECLINED, 'Declined / Closed'])
                ->update([
                    'status' => RepairTicket::STATUS_RELEASED,
                    'completed_at' => now(),
                ]);

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: "Device released to {$recipient} after payment ({$lockedInvoice->invoice_number}).",
                user: $actor,
            );

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} released {$ticket->ticket_number} to {$recipient} after payment ({$lockedInvoice->invoice_number}).",
                ticketNumber: $ticket->ticket_number,
                user: $actor,
            );

            event(new RepairStatusUpdated(
                ticket: $ticket->fresh(),
                previousStatus: $previousStatus,
                notifyCustomer: true,
                actorName: $actor->name,
            ));

            return $ticket->fresh(['customer', 'device', 'technician', 'invoice', 'warranty']) ?? $ticket;
        });
    }
}
