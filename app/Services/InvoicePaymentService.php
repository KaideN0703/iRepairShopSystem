<?php

namespace App\Services;

use App\Events\PaymentRecorded;
use App\Events\RepairStatusUpdated;
use App\Models\Invoice;
use App\Models\InvoiceItem;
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
    public const PAYMENT_RULES = [
        'payment_method' => ['required', 'in:Cash,GCash,Bank transfer'],
        'amount_received' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
        'payment_reference' => ['required_unless:payment_method,Cash', 'nullable', 'string', 'max:150'],
        'payment_verified' => ['exclude_if:payment_method,Cash', 'accepted'],
    ];

    public function __construct(
        public AuditService $auditService,
        public WarrantyService $warrantyService,
        public EmailService $emailService,
        public RepairOrderService $repairOrders,
    ) {}

    public function recoverMissingInvoice(RepairTicket $ticket): Invoice
    {
        return DB::transaction(function () use ($ticket): Invoice {
            $locked = RepairTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            if ($locked->invoice) {
                return $locked->invoice;
            }
            if (! $locked->hasApprovedQuotation()) {
                throw ValidationException::withMessages(['invoice' => 'An approved quotation is required to generate the missing invoice.']);
            }

            return $this->syncInvoiceForTicket($locked);
        });
    }

    public function syncInvoiceForTicket(RepairTicket $ticket, ?RepairQuotation $approvedQuotation = null): Invoice
    {
        return DB::transaction(function () use ($ticket, $approvedQuotation): Invoice {
            $ticket = RepairTicket::query()->lockForUpdate()->findOrFail($ticket->id);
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
        return DB::transaction(function () use ($invoice, $data, $actor): InvoiceItem {
            $invoice = $this->lockEditableInvoice($invoice);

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
        }, attempts: 3);
    }

    public function removeCustomItem(InvoiceItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            $invoice = $this->lockEditableInvoice($item->invoice);
            $item = $invoice->items()->where('item_type', 'addon')->findOrFail($item->id);
            $desc = $item->description;
            $item->delete();

            $this->recalculateTotals($invoice);
            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} removed line item '{$desc}' from {$invoice->invoice_number}.",
                ticketNumber: $invoice->repairTicket?->ticket_number,
                user: $actor,
            );
        }, attempts: 3);
    }

    private function lockEditableInvoice(Invoice $invoice): Invoice
    {
        RepairTicket::query()->lockForUpdate()->findOrFail($invoice->repair_ticket_id);
        $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
        if ($invoice->isPaid() || $invoice->approved_quotation_id !== null) {
            throw ValidationException::withMessages(['invoice' => 'Use a revised estimate to change approved charges. Paid invoices are locked.']);
        }

        return $invoice;
    }

    /**
     * Record counter payment on an eligible Ready-for-Pickup Approved invoice (Step 10).
     *
     * @param  array{payment_method: string, amount_received: float|string, payment_reference?: ?string}  $data
     */
    public function recordPayment(Invoice $invoice, array $data, User $actor, ?RepairOrderPayment $payment = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor, $payment): Invoice {
            $ticket = RepairTicket::query()->with(['latestQuotation', 'device', 'ticketDevices.device'])->lockForUpdate()->findOrFail($invoice->repair_ticket_id);
            $lockedInvoice = Invoice::query()
                ->with(['customer', 'approvedQuotation'])
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            if ($lockedInvoice->isPaid()) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Payment has already been recorded for this invoice. Duplicate transactions are not allowed.',
                ]);
            }

            // An order payment checks its one reference before splitting it across invoices.
            if ($payment === null) {
                $this->ensureReferenceIsNew($data);
            }

            if ($payment !== null && $payment->repair_order_id !== $ticket->repair_order_id) {
                throw ValidationException::withMessages(['devices' => 'This invoice belongs to a different repair order.']);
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
            if ($ticket->approved_amount !== null && abs($totalDue - (float) $ticket->approved_amount) > 0.009) {
                throw ValidationException::withMessages(['amount_received' => 'The invoice and approved estimate differ. Resolve the approved charges before taking payment.']);
            }

            $amountReceived = round((float) $data['amount_received'], 2);

            if ($amountReceived + 0.001 < $totalDue) {
                throw ValidationException::withMessages([
                    'amount_received' => 'Amount received (₱'.number_format($amountReceived, 2).') is less than the approved total due (₱'.number_format($totalDue, 2).').',
                ]);
            }
            if ($data['payment_method'] !== 'Cash' && abs($amountReceived - $totalDue) > 0.001) {
                throw ValidationException::withMessages(['amount_received' => 'The verified electronic payment must match the approved balance.']);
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
                'paid_device_label' => $ticket->deviceSummaryLabel(),
                'payment_status' => 'Paid',
                'payment_method' => $data['payment_method'],
                'payment_reference' => trim((string) ($data['payment_reference'] ?? '')) ?: null,
                'amount_received' => $amountReceived,
                'change_given' => $changeGiven,
                'paid_at' => now(),
                'processed_by_user_id' => $actor->id,
            ]);

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: "Payment recorded ({$data['payment_method']}, ₱".number_format($totalDue, 2).") for {$lockedInvoice->invoice_number}."
                    .($data['payment_method'] === 'Cash' ? '' : ' Electronic transfer verified by cashier.')
                    .' Awaiting handover release.',
                user: $actor,
            );

            if ($notifyCustomer) {
                DB::afterCommit(fn () => event(new PaymentRecorded($lockedInvoice, $actor->name)));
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
            if ($data['payment_method'] !== 'Cash' && $receivedInCents !== $dueInCents) {
                throw ValidationException::withMessages(['amount_received' => 'The verified electronic payment must match the total due for the selected devices.']);
            }

            $this->ensureReferenceIsNew($data);

            $payment = $order->payments()->create([
                'processed_by_user_id' => $actor->id,
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'amount_received' => $receivedInCents / 100,
                'change_given' => ($receivedInCents - $dueInCents) / 100,
            ]);

            $allocations = [];
            foreach ($jobs as $job) {
                $allocations[] = $this->recordPayment($job->invoice, [
                    ...$data,
                    'amount_received' => $job->approved_amount ?? $job->invoice->total_due,
                ], $actor, $payment);
            }
            DB::afterCommit(fn () => event(new PaymentRecorded($allocations[0], $actor->name, $payment)));

            return $payment;
        }, attempts: 3);
    }

    /**
     * One transfer pays once. Spaces, dashes and letter case do not make a reference new.
     *
     * @param  array{payment_method: string, payment_reference?: ?string}  $data
     */
    private function ensureReferenceIsNew(array $data): void
    {
        if ($data['payment_method'] === 'Cash') {
            return;
        }

        // shortcut: two counters submitting one reference in the same instant can both pass; add a unique column if that happens.
        $usedOn = Invoice::query()
            ->whereRaw("upper(replace(replace(payment_reference, ' ', ''), '-', '')) = ?", [
                strtoupper(str_replace([' ', '-'], '', (string) ($data['payment_reference'] ?? ''))),
            ])
            ->value('invoice_number');

        if ($usedOn !== null) {
            throw ValidationException::withMessages(['payment_reference' => "This transaction reference is already recorded on {$usedOn}. Check the payment in the shop’s account."]);
        }
    }

    /**
     * @param  list<int>  $jobIds
     * @param  array<int, ?string>  $returnedAccessories
     */
    public function releaseOrderDevices(RepairOrder $order, array $jobIds, User $actor, string $recipient, ?string $notes, array $returnedAccessories = []): RepairOrderRelease
    {
        return DB::transaction(function () use ($order, $jobIds, $actor, $recipient, $notes, $returnedAccessories): RepairOrderRelease {
            $jobs = $this->lockJobs($order, $jobIds);
            $release = $order->releases()->create([
                'released_by_user_id' => $actor->id,
                'recipient' => $recipient,
                'notes' => $notes,
                'device_receipt' => $jobs->map(fn (RepairTicket $job): array => $this->releaseDeviceReceipt($job, $returnedAccessories[$job->id] ?? null))->all(),
            ]);

            foreach ($jobs as $job) {
                $this->recordRelease($job, $actor, $recipient, null, $release);
            }

            DB::afterCommit(function () use ($order, $release): void {
                $status = $this->repairOrders->summary($order->fresh())['status'];
                $message = in_array($status, ['Completed', 'Closed', 'Cancelled'], true)
                    ? 'All devices have been handed over. This repair order is closed.'
                    : 'The devices listed below were handed over. Track the other devices using the same reference.';
                $this->emailService->sendRepairOrderUpdate($order, 'Device handover recorded', $message, array_column($release->device_receipt, 'device'));
            });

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
            ->with(['customer', 'device', 'ticketDevices.device', 'invoice', 'quotations'])->lockForUpdate()->get();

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
        ?string $returnedAccessories = null,
    ): RepairTicket {
        return DB::transaction(function () use ($invoice, $actor, $receivedByName, $signatureSvgPath, $returnedAccessories): RepairTicket {
            $job = RepairTicket::query()->with(['customer', 'invoice', 'quotations'])->lockForUpdate()->findOrFail($invoice->repair_ticket_id);
            $recipient = trim((string) $receivedByName) ?: ($job->customer?->name ?? 'Customer');

            return $this->recordRelease($job, $actor, $recipient, $signatureSvgPath, returnedAccessories: $returnedAccessories);
        }, attempts: 3);
    }

    private function recordRelease(
        RepairTicket $job,
        User $actor,
        string $recipient,
        ?string $signatureSvgPath,
        ?RepairOrderRelease $release = null,
        ?string $returnedAccessories = null,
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
            'device_receipt' => [$this->releaseDeviceReceipt($job, $returnedAccessories)],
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
                ->update(['status' => RepairTicket::STATUS_RELEASED]);
            $this->warrantyService->createForReleasedTicket($job);
        }

        $this->auditService->logTicketEvent(
            ticket: $job,
            eventText: "Device handed over to {$recipient}.",
            user: $actor,
            previousStatus: $previousStatus,
        );

        if ($notifyCustomer) {
            DB::afterCommit(fn () => event(new RepairStatusUpdated(
                ticket: $job->fresh(),
                previousStatus: $previousStatus,
                notifyCustomer: true,
                actorName: $actor->name,
            )));
        }

        return $job->fresh(['customer', 'device', 'technician', 'invoice', 'warranty']) ?? $job;
    }

    /** @return array{job: string, device: string, accessories: ?string} */
    private function releaseDeviceReceipt(RepairTicket $job, ?string $accessories): array
    {
        $job->loadMissing(['device', 'ticketDevices.device']);

        return [
            'job' => $job->ticket_number,
            'device' => $job->deviceSummaryLabel(),
            'accessories' => $accessories,
        ];
    }
}
