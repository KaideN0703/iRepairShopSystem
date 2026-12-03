<?php

namespace App\Services;

use App\Events\PaymentRecorded;
use App\Events\RepairStatusUpdated;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\MonthlyRevenue;
use App\Models\RepairOrder;
use App\Models\RepairOrderPayment;
use App\Models\RepairOrderRelease;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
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
    public function recordPayment(Invoice $invoice, array $data, User $actor, ?RepairOrderPayment $payment = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor, $payment): Invoice {
            $ticket = RepairTicket::query()->with('latestQuotation')->lockForUpdate()->findOrFail($invoice->repair_ticket_id);
            $lockedInvoice = Invoice::query()
                ->with(['customer', 'approvedQuotation'])
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            if ($lockedInvoice->isPaid()) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Payment has already been recorded for this invoice. Duplicate transactions are not allowed.',
                ]);
            }

            $ticket->setRelation('invoice', $lockedInvoice);
            if (! $ticket->isEligibleForPayment()) {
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
            $amountReceived = round((float) $data['amount_received'], 2);

            if ($amountReceived + 0.001 < $totalDue) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Amount received (₱'.number_format($amountReceived, 2).') is less than the approved total due (₱'.number_format($totalDue, 2).').',
                ]);
            }

            $changeGiven = max(0.0, $amountReceived - $totalDue);

            $notifyCustomer = $payment === null;
            $payment ??= $ticket->repairOrder?->payments()->create([
                'processed_by_user_id' => $actor->id,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'amount_received' => $amountReceived,
                'change_given' => $changeGiven,
            ]);
            $lockedInvoice->update([
                'repair_order_payment_id' => $payment?->id,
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

            if ($notifyCustomer) {
                event(new PaymentRecorded($lockedInvoice, $actor->name));
            }

            return $lockedInvoice->fresh(['items', 'customer', 'repairTicket.device', 'repairTicket.technician', 'approvedQuotation', 'processedBy']) ?? $lockedInvoice;
        });
    }

    /**
     * @param  list<int>  $jobIds
     * @param  array{payment_method: string, payment_reference?: ?string, amount_received: numeric-string|float|int}  $data
     */
    public function recordOrderPayment(RepairOrder $order, array $jobIds, array $data, User $actor): RepairOrderPayment
    {
        return DB::transaction(function () use ($order, $jobIds, $data, $actor): RepairOrderPayment {
            $jobs = $this->lockJobs($order, $jobIds);
            $dueInCents = 0;
            foreach ($jobs as $job) {
                if (! $job->isEligibleForPayment() || $job->invoice === null) {
                    throw ValidationException::withMessages(['payment_jobs' => 'A selected device is no longer eligible for payment. Refresh and try again.']);
                }

                $dueInCents += (int) round((float) ($job->approved_amount ?? $job->invoice->total_due) * 100);
            }

            $receivedInCents = (int) round((float) $data['amount_received'] * 100);
            if ($receivedInCents < $dueInCents) {
                throw ValidationException::withMessages(['amount_received' => 'Amount received is less than the total due for the selected devices.']);
            }

            $payment = $order->payments()->create([
                'processed_by_user_id' => $actor->id,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'amount_received' => $receivedInCents / 100,
                'change_given' => ($receivedInCents - $dueInCents) / 100,
            ]);

            foreach ($jobs as $job) {
                $this->recordPayment($job->invoice, [
                    ...$data,
                    'amount_received' => $job->approved_amount ?? $job->invoice->total_due,
                ], $actor, $payment);
            }

            return $payment;
        }, attempts: 3);
    }

    /**
     * @param  list<int>  $jobIds
     */
    public function releaseOrderDevices(RepairOrder $order, array $jobIds, User $actor, string $recipient, ?string $notes): RepairOrderRelease
    {
        return DB::transaction(function () use ($order, $jobIds, $actor, $recipient, $notes): RepairOrderRelease {
            $jobs = $this->lockJobs($order, $jobIds);
            $release = $order->releases()->create([
                'released_by_user_id' => $actor->id,
                'recipient' => $recipient,
                'notes' => $notes,
            ]);

            foreach ($jobs as $job) {
                $this->recordRelease($job, $actor, $recipient, null, $release);
            }

            return $release;
        }, attempts: 3);
    }

    /**
     * @param  list<int>  $jobIds
     * @return Collection<int, RepairTicket>
     */
    private function lockJobs(RepairOrder $order, array $jobIds): Collection
    {
        $jobs = $order->jobs()->where('customer_id', $order->customer_id)->whereKey($jobIds)
            ->with(['customer', 'device', 'invoice', 'quotations'])->lockForUpdate()->get();

        if ($jobs->isEmpty() || $jobs->count() !== count($jobIds)) {
            throw ValidationException::withMessages(['devices' => 'The selected devices must belong to this repair order.']);
        }

        return $jobs;
    }

    public function releaseDevice(
        Invoice $invoice,
        User $actor,
        ?string $receivedByName = null,
        ?string $signatureSvgPath = null,
    ): RepairTicket {
        return DB::transaction(function () use ($invoice, $actor, $receivedByName, $signatureSvgPath): RepairTicket {
            $job = RepairTicket::query()->with(['customer', 'invoice', 'quotations'])->lockForUpdate()->findOrFail($invoice->repair_ticket_id);
            $recipient = trim((string) $receivedByName) ?: ($job->customer?->name ?? 'Customer');

            return $this->recordRelease($job, $actor, $recipient, $signatureSvgPath);
        }, attempts: 3);
    }

    private function recordRelease(
        RepairTicket $job,
        User $actor,
        string $recipient,
        ?string $signatureSvgPath,
        ?RepairOrderRelease $release = null,
    ): RepairTicket {
        if ($job->released_at !== null || $job->status === RepairTicket::STATUS_RELEASED) {
            throw ValidationException::withMessages(['release' => 'This device has already been released.']);
        }

        $return = $job->isReturnOutcome();
        if (! $return && ! $job->isEligibleForRelease()) {
            throw ValidationException::withMessages(['release' => 'Only Ready-for-Pickup repairs with an approved quotation and paid invoice can be released.']);
        }

        $notifyCustomer = $release === null;
        $release ??= $job->repairOrder?->releases()->create([
            'released_by_user_id' => $actor->id,
            'recipient' => $recipient,
        ]);
        $previousStatus = $job->status;
        $job->update([
            'status' => $return ? $job->status : RepairTicket::STATUS_RELEASED,
            'repair_order_release_id' => $release?->id,
            'released_at' => now(),
            'released_by_user_id' => $actor->id,
            'signature_name' => $recipient,
            'signature_svg_path' => trim((string) $signatureSvgPath) ?: null,
        ]);

        if (! $return) {
            $job->ticketDevices()
                ->whereNotIn('status', [RepairTicket::STATUS_CANCELLED, RepairTicket::STATUS_ESTIMATE_DECLINED, 'Declined / Closed'])
                ->update(['status' => RepairTicket::STATUS_RELEASED, 'completed_at' => now()]);
        }

        $this->auditService->logTicketEvent(
            ticket: $job,
            eventText: "Device handed over to {$recipient}.",
            user: $actor,
            previousStatus: $previousStatus,
        );

        if (! $return && $notifyCustomer) {
            event(new RepairStatusUpdated(
                ticket: $job->fresh(),
                previousStatus: $previousStatus,
                notifyCustomer: true,
                actorName: $actor->name,
            ));
        }

        return $job->fresh(['customer', 'device', 'technician', 'invoice', 'warranty']) ?? $job;
    }
}
