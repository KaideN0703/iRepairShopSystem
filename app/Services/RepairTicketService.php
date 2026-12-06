<?php

namespace App\Services;

use App\Events\CustomerMessageSent;
use App\Events\RepairStatusUpdated;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\Device;
use App\Models\DeviceRepairHistory;
use App\Models\Part;
use App\Models\RepairAssignment;
use App\Models\RepairOrder;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\RepairTicketDevice;
use App\Models\RepairTicketLog;
use App\Models\RepairTicketPart;
use App\Models\RepairTicketPhoto;
use App\Models\StockMovement;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RepairTicketService
{
    public function __construct(
        public AuditService $auditService,
        public InventoryService $inventoryService,
        public InvoicePaymentService $invoicePaymentService,
        public EmailService $emailService,
    ) {}

    /**
     * @return list<string>
     */
    public function previewNextTicketNumbers(int $count = 1): array
    {
        $maxNum = RepairTicket::query()
            ->pluck('ticket_number')
            ->map(static function (string $num): int {
                if (preg_match('/(\d+)/', $num, $matches) === 1) {
                    return (int) $matches[1];
                }

                return 2041;
            })
            ->max() ?? 2041;

        $start = max(2042, $maxNum + 1);
        $refs = [];
        for ($i = 0; $i < max(1, $count); $i++) {
            $refs[] = 'RS-'.($start + $i);
        }

        return $refs;
    }

    /**
     * @param  array{
     *     mode: string,
     *     customer_id?: ?int,
     *     name: string,
     *     mobile: string,
     *     email?: ?string,
     *     address?: ?string,
     *     region_id?: ?int,
     *     province_id?: ?int,
     *     city_municipality_id?: ?int,
     *     barangay_id?: ?int,
     *     street_address?: ?string,
     *     address_needs_review?: bool,
     *     has_structured_address?: bool,
     *     addresses?: list<array{label?: ?string, address: string, is_primary?: bool}>
     * }  $customerData
     * @param  list<array<string, mixed>>  $devicesData
     * @return list<RepairTicket>
     */
    public function registerIntake(
        array $customerData,
        array $devicesData,
        ?int $technicianId,
        bool $estimateAgreed,
        User $actor,
        ?string $intakeKey = null,
        bool $notifyIntake = true,
    ): array {
        if ($devicesData === []) {
            throw ValidationException::withMessages(['devices' => 'Register at least one device.']);
        }

        return DB::transaction(function () use ($customerData, $devicesData, $estimateAgreed, $actor, $intakeKey, $notifyIntake): array {
            if ($intakeKey !== null) {
                $existingOrder = RepairOrder::query()->where('intake_key', $intakeKey)->first();
                if ($existingOrder !== null) {
                    return $existingOrder->jobs->all();
                }
            }

            $mobile = trim($customerData['mobile']);
            $email = trim((string) ($customerData['email'] ?? '')) ?: null;

            $addressesInput = is_array($customerData['addresses'] ?? null) ? $customerData['addresses'] : [];
            $normalizedAddresses = [];
            foreach ($addressesInput as $addrRow) {
                if (! is_array($addrRow)) {
                    continue;
                }
                $addrVal = trim((string) ($addrRow['address'] ?? ''));
                if ($addrVal === '') {
                    continue;
                }
                $normalizedAddresses[] = [
                    'label' => trim((string) ($addrRow['label'] ?? 'Home')) ?: 'Home',
                    'address' => $addrVal,
                    'is_primary' => (bool) ($addrRow['is_primary'] ?? false),
                ];
            }

            $address = trim((string) ($customerData['address'] ?? '')) ?: null;
            if ($normalizedAddresses !== []) {
                $primaryEntry = collect($normalizedAddresses)->firstWhere('is_primary', true) ?? $normalizedAddresses[0];
                $address = $primaryEntry['address'];
            } elseif ($address !== null) {
                $normalizedAddresses = [[
                    'label' => 'Home',
                    'address' => $address,
                    'is_primary' => true,
                ]];
            }

            $structuredAddressFields = [];
            if (! empty($customerData['has_structured_address'])) {
                $structuredAddressFields = [
                    'region_id' => $customerData['region_id'] ?? null,
                    'province_id' => $customerData['province_id'] ?? null,
                    'city_municipality_id' => $customerData['city_municipality_id'] ?? null,
                    'barangay_id' => $customerData['barangay_id'] ?? null,
                    'street_address' => $customerData['street_address'] ?? null,
                    'address_needs_review' => (bool) ($customerData['address_needs_review'] ?? false),
                ];
            }

            $mode = $customerData['mode'] ?? 'new';

            if ($mode === 'existing') {
                if (empty($customerData['customer_id'])) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Select an existing customer or switch to Register new customer.',
                    ]);
                }

                $customer = Customer::query()->findOrFail($customerData['customer_id']);
                $customer->update(array_merge([
                    'mobile' => $mobile,
                    'email' => $email ?: $customer->email,
                    'address' => $address ?: $customer->address,
                ], $structuredAddressFields));
            } else {
                $customerName = trim((string) ($customerData['name'] ?? ''));
                if ($customerName === '') {
                    throw ValidationException::withMessages([
                        'name' => 'Enter the new customer\'s full name, or switch to Search existing customer.',
                    ]);
                }

                $normalizedMobile = Customer::normalizeMobile($mobile);
                $contactErrors = [];

                if ($email !== null && Customer::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists()) {
                    $contactErrors['email'] = 'This email address already belongs to a customer. Use a different email or select Existing customer.';
                }

                if (strlen($normalizedMobile) >= 7 && Customer::query()->where('mobile_normalized', $normalizedMobile)->exists()) {
                    $contactErrors['mobile'] = 'This mobile number already belongs to a customer. Use a different number or select Existing customer.';
                }

                if ($contactErrors !== []) {
                    throw ValidationException::withMessages($contactErrors);
                }

                $customer = Customer::query()->create(array_merge([
                    'name' => $customerName,
                    'mobile' => $mobile,
                    'email' => $email,
                    'address' => $address,
                ], $structuredAddressFields));
            }

            if ($normalizedAddresses !== []) {
                $customer->syncAddresses($normalizedAddresses);
            }

            $order = RepairOrder::begin($customer, $actor, $intakeKey);
            $jobs = [];
            $intakeDeviceIds = [];
            $receiptDevices = [];

            foreach ($devicesData as $index => $devInput) {
                $device = null;
                if (! empty($devInput['existing_device_id'])) {
                    $device = Device::query()
                        ->where('id', (int) $devInput['existing_device_id'])
                        ->where('customer_id', $customer->id)
                        ->first();

                    if ($device === null) {
                        throw ValidationException::withMessages(["devices.{$index}.existing_device_id" => 'Select a device belonging to this customer.']);
                    }

                    if (isset($intakeDeviceIds[$device->id])) {
                        throw ValidationException::withMessages(["devices.{$index}.existing_device_id" => 'Register each physical device once per order.']);
                    }
                    $intakeDeviceIds[$device->id] = true;
                }

                if ($device === null) {
                    $device = Device::query()->create([
                        'customer_id' => $customer->id,
                        'type' => ($devInput['type'] ?? '') ?: 'Phone',
                        'brand_model' => trim((string) $devInput['brand_model']),
                        'serial_imei' => trim((string) ($devInput['serial_imei'] ?? '')) ?: null,
                        'accessories' => trim((string) ($devInput['accessories'] ?? '')) ?: null,
                    ]);
                } else {
                    $updates = [];
                    if (! empty($devInput['serial_imei']) && empty($device->serial_imei)) {
                        $updates['serial_imei'] = trim((string) $devInput['serial_imei']);
                    }
                    if (! empty($devInput['accessories'])) {
                        $updates['accessories'] = trim((string) $devInput['accessories']);
                    }
                    if ($updates !== []) {
                        $device->update($updates);
                    }
                }

                $estimateAmount = isset($devInput['agreed_estimate']) && $devInput['agreed_estimate'] !== ''
                    ? round((float) $devInput['agreed_estimate'], 2)
                    : null;
                $hasEstimate = $estimateAmount !== null;
                $approved = $hasEstimate && (bool) ($devInput['estimate_agreed'] ?? $estimateAgreed);
                $status = match (true) {
                    $approved => RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
                    $hasEstimate => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                    default => RepairTicket::STATUS_RECEIVED,
                };

                $problem = trim((string) $devInput['problem_description']);
                $physicalCondition = trim((string) ($devInput['physical_condition'] ?? '')) ?: null;
                $accessories = trim((string) ($devInput['accessories'] ?? ''));
                $ticket = $order->jobs()->create([
                    'ticket_number' => "JOB-{$order->id}-".(count($jobs) + 1),
                    'customer_id' => $customer->id,
                    'device_id' => $device->id,
                    'received_by_user_id' => $actor->id,
                    'diagnosed_by_user_id' => $hasEstimate ? $actor->id : null,
                    'diagnosed_at' => $hasEstimate ? now() : null,
                    'problem_description' => $problem,
                    'physical_condition' => $physicalCondition,
                    'intake_accessories' => $accessories,
                    'intake_color' => $devInput['color'] ?? null,
                    'intake_notes' => $devInput['intake_notes'] ?? null,
                    'agreed_estimate' => $estimateAmount,
                    'estimate_agreed' => $approved,
                    'quotation_status' => $approved ? 'Approved' : 'Pending',
                    'approved_amount' => $approved ? $estimateAmount : null,
                    'approved_quotation_version' => $approved ? 1 : null,
                    'status' => $status,
                    'due_date' => now()->addDays(2)->toDateString(),
                    'powers_on' => (bool) ($devInput['powers_on'] ?? true),
                    'accessories_received' => $accessories !== '',
                    'sim_sd_removed' => (bool) ($devInput['sim_sd_removed'] ?? false),
                    'backup_offered' => (bool) ($devInput['backup_offered'] ?? true),
                    'labor_cost' => $estimateAmount ?? 0.00,
                ]);

                $ticket->ticketDevices()->create([
                    'device_id' => $device->id,
                    'problem_description' => $problem,
                    'physical_condition' => $physicalCondition,
                    'status' => $status,
                    'estimated_cost' => $estimateAmount,
                ]);

                $hasPrev = (string) ($devInput['has_previous_repair'] ?? 'no');
                if (! in_array($hasPrev, DeviceRepairHistory::ANSWERS, true)) {
                    $hasPrev = 'no';
                }

                $isSameProblem = $hasPrev === 'yes' ? trim((string) ($devInput['is_same_problem'] ?? '')) : null;
                if ($isSameProblem !== null && ! in_array($isSameProblem, DeviceRepairHistory::ANSWERS, true)) {
                    $isSameProblem = null;
                }

                DeviceRepairHistory::query()->create([
                    'device_id' => $device->id,
                    'repair_ticket_id' => $ticket->id,
                    'reported_by_user_id' => $actor->id,
                    'has_previous_repair' => $hasPrev,
                    'previous_problem' => $hasPrev === 'yes' ? (trim((string) ($devInput['previous_problem'] ?? '')) ?: null) : null,
                    'previous_repair_performed' => $hasPrev === 'yes' ? (trim((string) ($devInput['previous_repair_performed'] ?? '')) ?: null) : null,
                    'previous_repair_date' => $hasPrev === 'yes' ? (trim((string) ($devInput['previous_repair_date'] ?? '')) ?: null) : null,
                    'previous_repair_provider' => $hasPrev === 'yes' ? (trim((string) ($devInput['previous_repair_provider'] ?? '')) ?: null) : null,
                    'is_same_problem' => $isSameProblem,
                    'additional_info' => $hasPrev === 'yes' ? (trim((string) ($devInput['additional_info'] ?? '')) ?: null) : null,
                ]);

                if (isset($devInput['photo']) && $devInput['photo'] instanceof UploadedFile) {
                    $this->uploadPhoto($ticket, 'before_front', $devInput['photo'], $actor, 'Condition recorded at drop-off.');
                }

                if ($hasEstimate) {
                    $quotation = RepairQuotation::query()->create([
                        'repair_ticket_id' => $ticket->id,
                        'version' => 1,
                        'created_by_user_id' => $actor->id,
                        'identified_problem' => $problem,
                        'recommended_repair' => 'Initial estimate',
                        'parts_cost' => 0.00,
                        'labor_cost' => $estimateAmount ?? 0.00,
                        'service_fee' => 0.00,
                        'discount' => 0.00,
                        'estimated_total' => $estimateAmount ?? 0.00,
                        'approval_status' => $approved ? 'Approved' : 'Pending',
                        'decided_at' => $approved ? now() : null,
                        'decision_method' => $approved ? 'Staff Assisted' : null,
                        'recorded_by_user_id' => $approved ? $actor->id : null,
                    ]);

                    if ($approved) {
                        $this->invoicePaymentService->syncInvoiceForTicket($ticket, $quotation);
                    }
                }

                $this->auditService->logTicketEvent(
                    $ticket,
                    "Device received under order {$order->reference_number}.",
                    $actor,
                    previousStatus: RepairTicket::STATUS_RECEIVED,
                );
                $jobs[] = $ticket->setRelation('repairOrder', $order);
                $receiptDevices[] = [
                    'job' => $ticket->ticket_number,
                    'device' => $device->brand_model,
                    'issue' => $problem,
                    'accessories' => $accessories,
                ];
            }

            $order->update(['intake_receipt' => [
                'customer' => $customer->name,
                'devices' => $receiptDevices,
            ]]);

            if ($notifyIntake) {
                DB::afterCommit(fn () => $this->emailService->sendRepairOrderUpdate(
                    $order,
                    'Devices received for repair',
                    'Use this tracking reference to follow your devices and review their estimates.',
                    array_column($receiptDevices, 'device'),
                ));
            }

            return $jobs;
        });
    }

    /**
     * @param  array{customer_name: string, mobile?: ?string, device_model: string, problem_description?: ?string, technician_id?: ?int}  $data
     */
    public function quickCreate(array $data, User $actor): RepairTicket
    {
        return DB::transaction(function () use ($data, $actor): RepairTicket {
            $mobile = trim((string) ($data['mobile'] ?? ''));
            $customer = Customer::query()->create([
                'name' => trim($data['customer_name']),
                'mobile' => $mobile !== '' ? $mobile : 'Not provided',
            ]);

            $device = Device::query()->create([
                'customer_id' => $customer->id,
                'type' => 'Phone',
                'brand_model' => trim($data['device_model']),
            ]);

            $order = RepairOrder::begin($customer, $actor);

            $problem = trim((string) ($data['problem_description'] ?? '')) ?: 'Noted at intake';
            $ticket = $order->jobs()->create([
                'ticket_number' => "JOB-{$order->id}-1",
                'customer_id' => $customer->id,
                'device_id' => $device->id,
                'received_by_user_id' => $actor->id,
                'technician_id' => null,
                'problem_description' => $problem,
                'quotation_status' => 'Pending',
                'status' => RepairTicket::STATUS_RECEIVED,
                'due_date' => now()->addDays(2)->toDateString(),
            ]);

            $order->update([
                'intake_receipt' => [
                    'customer' => $customer->name,
                    'devices' => [[
                        'job' => $ticket->ticket_number,
                        'device' => $device->brand_model,
                        'issue' => $problem,
                        'accessories' => '',
                    ]],
                ],
            ]);

            RepairTicketDevice::query()->create([
                'repair_ticket_id' => $ticket->id,
                'device_id' => $device->id,
                'problem_description' => $ticket->problem_description,
                'status' => RepairTicket::STATUS_RECEIVED,
            ]);

            DeviceRepairHistory::query()->create([
                'device_id' => $device->id,
                'repair_ticket_id' => $ticket->id,
                'reported_by_user_id' => $actor->id,
                'has_previous_repair' => 'not_sure',
            ]);

            $this->auditService->logTicketEvent($ticket, "Device received by {$actor->name}. Ready for diagnosis.", $actor);
            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} received {$ticket->ticket_number} for {$customer->name}.",
                ticketNumber: $ticket->ticket_number,
                user: $actor,
            );

            return $ticket;
        });
    }

    /**
     * Prepare an initial or revised repair quotation (Steps 5 & 8).
     *
     * @param  array{identified_problem?: ?string, recommended_repair?: ?string, parts_summary?: ?string, diagnosis_notes?: ?string, parts_cost?: float|string|null, labor_cost?: float|string|null, service_fee?: float|string|null, discount?: float|string|null, revision_reason?: ?string, zero_cost_reason?: ?string, estimated_parts?: list<array{part_id: int, quantity: int}>, parts_confirmed?: bool|string, decision?: ?string, estimate_version?: int|string, decision_method?: ?string, approved_total?: float|string, decision_notes?: ?string}  $data
     */
    public function createQuotation(RepairTicket $ticket, array $data, User $actor): RepairQuotation
    {
        if ($ticket->isClosed()) {
            throw ValidationException::withMessages([
                'quotation' => 'Closed repairs cannot receive new quotations.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $data, $actor): RepairQuotation {
            $lockedTicket = RepairTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('manageQuotation', $lockedTicket);
            if ($lockedTicket->invoice?->isPaid()) {
                throw ValidationException::withMessages(['quotation' => 'A paid repair cannot receive a revised estimate.']);
            }

            $previousStatus = $lockedTicket->status;
            $nextVersion = ((int) $lockedTicket->quotations()->max('version')) + 1;
            $decision = $data['decision'] ?? 'Pending';

            if (isset($data['estimate_version']) && (int) $data['estimate_version'] !== $nextVersion) {
                throw ValidationException::withMessages([
                    'estimate_version' => 'Another estimate was saved for this device. Review it before preparing a revision.',
                ]);
            }

            if ($nextVersion > 1 && trim((string) ($data['revision_reason'] ?? '')) === '') {
                throw ValidationException::withMessages([
                    'revision_reason' => 'Explain the additional problem or reason for this revised quotation.',
                ]);
            }

            $estimatedPartsInput = is_array($data['estimated_parts'] ?? null) ? $data['estimated_parts'] : [];
            $resolvedPartsSummary = trim((string) ($data['parts_summary'] ?? ''));
            $partsCost = max(0.0, (float) ($data['parts_cost'] ?? 0));
            $structuredEstimatedParts = [];

            if ($estimatedPartsInput !== []) {
                $qtyByPartId = [];
                foreach ($estimatedPartsInput as $entry) {
                    $partId = (int) ($entry['part_id'] ?? 0);
                    $qty = max(1, min(50, (int) ($entry['quantity'] ?? 1)));
                    if ($partId > 0) {
                        $qtyByPartId[$partId] = min(50, ($qtyByPartId[$partId] ?? 0) + $qty);
                    }
                }

                if ($qtyByPartId !== []) {
                    $catalogParts = Part::query()->whereIn('id', array_keys($qtyByPartId))->get()->keyBy('id');
                    if ($catalogParts->count() !== count($qtyByPartId)) {
                        throw ValidationException::withMessages([
                            'estimated_parts' => 'An attached inventory part is no longer available. Review the part selection and total.',
                        ]);
                    }

                    $computedPartsCost = 0.0;
                    $summaryItems = [];

                    foreach ($qtyByPartId as $partId => $qty) {
                        $part = $catalogParts->get($partId);
                        if (! $lockedTicket->acceptsQuotedPart($part)) {
                            throw ValidationException::withMessages([
                                'estimated_parts' => "{$part->name} is not listed as compatible with this device. Verify the model and select a compatible part.",
                            ]);
                        }
                        if ((int) $part->stock_quantity < $qty) {
                            throw ValidationException::withMessages([
                                'estimated_parts' => "Insufficient stock for {$part->name}: requested {$qty}, only {$part->stock_quantity} available in inventory.",
                            ]);
                        }
                        // Use existing selling price (markup already applied on Part::unit_price; never apply markup twice).
                        $unitPrice = round(max(0.0, (float) $part->unit_price), 2);
                        $lineTotal = round($unitPrice * $qty, 2);
                        $computedPartsCost += $lineTotal;
                        $summaryItems[] = sprintf(
                            '%s ×%d (₱%s)',
                            $part->name,
                            $qty,
                            number_format($lineTotal, 2)
                        );
                        $structuredEstimatedParts[] = [
                            'part_id' => $part->id,
                            'code' => $part->code,
                            'name' => $part->name,
                            'quantity' => $qty,
                            'unit_price' => $unitPrice,
                            'subtotal' => $lineTotal,
                        ];
                    }

                    if ($summaryItems !== []) {
                        $partsCost = round($computedPartsCost, 2);
                        $resolvedPartsSummary = mb_substr(implode(', ', $summaryItems), 0, 1000);
                    }
                }
            }

            $laborCost = max(0.0, (float) ($data['labor_cost'] ?? 0));
            $serviceFee = max(0.0, (float) ($data['service_fee'] ?? 0));
            $discount = max(0.0, (float) ($data['discount'] ?? 0));
            $estimatedTotal = max(0.0, $partsCost + $laborCost + $serviceFee - $discount);

            if ($decision === 'Approved' && round((float) $data['approved_total'], 2) !== round($estimatedTotal, 2)) {
                throw ValidationException::withMessages([
                    'approved_total' => 'The estimate total changed. Discuss the updated total with the customer before recording approval.',
                ]);
            }

            $zeroCostReason = trim((string) ($data['zero_cost_reason'] ?? ''));
            $diagnosisNotes = trim((string) ($data['diagnosis_notes'] ?? ''));
            $identifiedProblem = trim((string) ($data['identified_problem'] ?? $lockedTicket->findings ?? ''));
            $recommendedRepair = trim((string) ($data['recommended_repair'] ?? $lockedTicket->recommended_repair ?? ''));
            if (($structuredEstimatedParts !== [] || $resolvedPartsSummary !== '' || $partsCost > 0) && empty($data['parts_confirmed'])) {
                throw ValidationException::withMessages([
                    'parts_confirmed' => 'Confirm the replacement parts fit this device and are needed for the diagnosed problem.',
                ]);
            }
            $resolvedNotes = $diagnosisNotes !== ''
                ? $diagnosisNotes
                : ($zeroCostReason !== '' ? "Zero-cost justification: {$zeroCostReason}" : null);

            $quotation = RepairQuotation::query()->create([
                'repair_ticket_id' => $lockedTicket->id,
                'version' => $nextVersion,
                'created_by_user_id' => $actor->id,
                'identified_problem' => $identifiedProblem ?: null,
                'recommended_repair' => $recommendedRepair ?: null,
                'parts_summary' => $resolvedPartsSummary !== '' ? $resolvedPartsSummary : null,
                'estimated_parts' => $structuredEstimatedParts !== [] ? $structuredEstimatedParts : null,
                'diagnosis_notes' => $resolvedNotes,
                'parts_cost' => $partsCost,
                'labor_cost' => $laborCost,
                'service_fee' => $serviceFee,
                'discount' => $discount,
                'estimated_total' => $estimatedTotal,
                'revision_reason' => trim((string) ($data['revision_reason'] ?? '')) ?: null,
                'approval_status' => 'Pending',
            ]);

            $ticketUpdates = [
                'diagnosed_by_user_id' => $lockedTicket->diagnosed_by_user_id ?: $actor->id,
                'diagnosed_at' => $lockedTicket->diagnosed_at ?: now(),
            ];
            if ($identifiedProblem !== '' && empty($lockedTicket->findings)) {
                $ticketUpdates['findings'] = $identifiedProblem;
            }
            if ($recommendedRepair !== '' && empty($lockedTicket->recommended_repair)) {
                $ticketUpdates['recommended_repair'] = $recommendedRepair;
            }
            if ($decision === 'Pending') {
                $ticketUpdates['status'] = RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL;
                $ticketUpdates['quotation_status'] = 'Pending';
            }
            $lockedTicket->update($ticketUpdates);

            $kind = $nextVersion > 1 ? "Revised quotation v{$nextVersion}" : 'Quotation v1';
            $formatted = number_format($estimatedTotal, 2);

            $this->auditService->logTicketEvent(
                ticket: $lockedTicket,
                eventText: "{$kind} prepared (₱{$formatted}).".($decision === 'Pending' ? ' Awaiting customer approval.' : ''),
                user: $actor,
                previousStatus: $decision === 'Pending' ? $previousStatus : null,
            );

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} prepared {$kind} (₱{$formatted}) for {$lockedTicket->ticket_number}.",
                ticketNumber: $lockedTicket->ticket_number,
                user: $actor,
            );

            if ($decision !== 'Pending') {
                return $this->recordQuotationDecision(
                    ticket: $lockedTicket,
                    quotation: $quotation,
                    decision: $decision,
                    notes: $data['decision_notes'] ?? null,
                    actor: $actor,
                    decisionMethod: $data['decision_method'] ?? 'Staff Assisted',
                );
            }

            $lockedTicket->ticketDevices()
                ->when($lockedTicket->repair_order_id === null, fn ($devices) => $devices
                    ->whereIn('status', [RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_DIAGNOSING, 'Pending Diagnosis']))
                ->update(['status' => RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL]);

            DB::afterCommit(fn () => event(new RepairStatusUpdated($lockedTicket, $previousStatus, true, $actor->name)));

            return $quotation;
        });
    }

    /**
     * Record customer approval or decline on a pending quotation (Steps 3 & 7).
     */
    public function recordQuotationDecision(
        RepairTicket $ticket,
        RepairQuotation $quotation,
        string $decision,
        ?string $notes,
        ?User $actor,
        string $decisionMethod = 'Staff Assisted',
    ): RepairQuotation {
        if ($quotation->repair_ticket_id !== $ticket->id) {
            throw ValidationException::withMessages([
                'quotation' => 'Quotation does not belong to this repair ticket.',
            ]);
        }

        if (! in_array($decision, ['Approved', 'Declined'], true)) {
            throw ValidationException::withMessages([
                'decision' => 'Choose either Approved or Declined.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $quotation, $decision, $notes, $actor, $decisionMethod): RepairQuotation {
            $lockedTicket = RepairTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $lockedQuotation = RepairQuotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();

            if ($actor !== null) {
                Gate::forUser($actor)->authorize('recordCustomerDecision', $lockedTicket);
            }
            if ($lockedTicket->isClosed() || $lockedTicket->invoice?->isPaid()
                || (int) $lockedTicket->quotations()->max('version') !== $lockedQuotation->version) {
                throw ValidationException::withMessages(['decision' => 'Only the latest estimate on an active, unpaid device can be decided.']);
            }

            if (! $lockedQuotation->isPending()) {
                throw ValidationException::withMessages([
                    'decision' => "Quotation v{$lockedQuotation->version} has already been {$lockedQuotation->approval_status}.",
                ]);
            }

            $cleanNotes = trim((string) $notes) ?: null;
            $customerName = $lockedTicket->customer?->name ?? 'Customer';
            $actorLabel = $actor?->name ?? $customerName;

            $lockedQuotation->update([
                'approval_status' => $decision,
                'decided_at' => now(),
                'decision_method' => $decisionMethod,
                'recorded_by_user_id' => $actor?->id,
                'decision_notes' => $cleanNotes,
            ]);

            $previousStatus = $lockedTicket->status;
            $formatted = number_format((float) $lockedQuotation->estimated_total, 2);

            if ($decision === 'Approved') {
                // Initial approval moves to Awaiting Technician Assignment unless a repair technician is already assigned.
                $nextStatus = $lockedTicket->technician_id !== null
                    ? RepairTicket::STATUS_IN_PROGRESS
                    : RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT;

                $lockedTicket->update([
                    'quotation_status' => 'Approved',
                    'approved_amount' => $lockedQuotation->estimated_total,
                    'approved_quotation_version' => $lockedQuotation->version,
                    'agreed_estimate' => $lockedQuotation->estimated_total,
                    'estimate_agreed' => true,
                    'labor_cost' => $lockedQuotation->labor_cost,
                    'service_fee' => $lockedQuotation->service_fee,
                    'discount' => $lockedQuotation->discount,
                    'status' => $nextStatus,
                ]);

                $lockedTicket->ticketDevices()
                    ->when($lockedTicket->repair_order_id === null, fn ($devices) => $devices->whereIn('status', [
                        RepairTicket::STATUS_RECEIVED,
                        RepairTicket::STATUS_DIAGNOSING,
                        RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                        RepairTicket::STATUS_ESTIMATE_DECLINED,
                        'Pending Diagnosis',
                        'Awaiting Approval',
                    ]))
                    ->update(['status' => $nextStatus]);

                $this->invoicePaymentService->syncInvoiceForTicket($lockedTicket->fresh(), $lockedQuotation);

                $this->auditService->logTicketEvent(
                    ticket: $lockedTicket,
                    eventText: "{$customerName} approved Quotation v{$lockedQuotation->version} (₱{$formatted}) via {$decisionMethod}."
                        .($nextStatus === RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT ? ' Awaiting manager technician assignment.' : ' Repair authorized to resume.'),
                    user: $actor,
                    previousStatus: $previousStatus,
                );

                $this->auditService->log(
                    category: 'user',
                    actionText: "{$actorLabel} recorded customer approval ({$decisionMethod}) for {$lockedTicket->ticket_number} Quotation v{$lockedQuotation->version} (₱{$formatted}).",
                    ticketNumber: $lockedTicket->ticket_number,
                    user: $actor,
                );
            } else {
                $priorApproved = $lockedTicket->quotations()
                    ->where('approval_status', 'Approved')
                    ->where('id', '!=', $lockedQuotation->id)
                    ->orderByDesc('version')
                    ->first();

                if ($priorApproved !== null) {
                    $resumeStatus = $lockedTicket->technician_id !== null
                        ? RepairTicket::STATUS_IN_PROGRESS
                        : RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT;

                    $lockedTicket->update([
                        'quotation_status' => 'Approved',
                        'approved_amount' => $priorApproved->estimated_total,
                        'approved_quotation_version' => $priorApproved->version,
                        'agreed_estimate' => $priorApproved->estimated_total,
                        'estimate_agreed' => true,
                        'status' => $resumeStatus,
                    ]);

                    if ($lockedTicket->repair_order_id !== null) {
                        $lockedTicket->ticketDevices()->update(['status' => $resumeStatus]);
                    }

                    $this->invoicePaymentService->syncInvoiceForTicket($lockedTicket->fresh(), $priorApproved);

                    $priorAmt = number_format((float) $priorApproved->estimated_total, 2);
                    $this->auditService->logTicketEvent(
                        ticket: $lockedTicket,
                        eventText: "Customer declined revised Quotation v{$lockedQuotation->version} via {$decisionMethod}. Preserving approved Quotation v{$priorApproved->version} (₱{$priorAmt}); additional work will not be performed.",
                        user: $actor,
                        previousStatus: $previousStatus,
                    );

                    $this->auditService->log(
                        category: 'user',
                        actionText: "{$actorLabel} recorded decline ({$decisionMethod}) for {$lockedTicket->ticket_number} revision v{$lockedQuotation->version}. Original approved amount ₱{$priorAmt} preserved.",
                        ticketNumber: $lockedTicket->ticket_number,
                        user: $actor,
                    );
                } else {
                    $lockedTicket->update([
                        'quotation_status' => 'Declined',
                        'approved_amount' => null,
                        'approved_quotation_version' => null,
                        'estimate_agreed' => false,
                        'status' => RepairTicket::STATUS_ESTIMATE_DECLINED,
                    ]);

                    $lockedTicket->ticketDevices()
                        ->whereNotIn('status', [RepairTicket::STATUS_CANCELLED])
                        ->update(['status' => RepairTicket::STATUS_ESTIMATE_DECLINED]);

                    $this->auditService->logTicketEvent(
                        ticket: $lockedTicket,
                        eventText: "Customer declined Quotation v{$lockedQuotation->version} (₱{$formatted}) via {$decisionMethod}. Device ready for return without repair charge.",
                        user: $actor,
                        previousStatus: $previousStatus,
                    );

                    $this->auditService->log(
                        category: 'user',
                        actionText: "{$actorLabel} recorded customer decline ({$decisionMethod}) for {$lockedTicket->ticket_number} Quotation v{$lockedQuotation->version}.",
                        ticketNumber: $lockedTicket->ticket_number,
                        user: $actor,
                    );
                }
            }

            $freshTicket = $lockedTicket->fresh();
            DB::afterCommit(fn () => event(new RepairStatusUpdated(
                ticket: $freshTicket,
                previousStatus: $previousStatus,
                notifyCustomer: true,
                actorName: $actorLabel,
            )));

            return $lockedQuotation->fresh() ?? $lockedQuotation;
        });
    }

    /**
     * Manager assigns or reassigns the repair technician after customer estimate approval.
     * Uses pessimistic row locking to prevent concurrent conflicting assignments.
     */
    public function assignTechnician(
        RepairTicket $ticket,
        int $technicianId,
        User $manager,
        ?string $reason = null,
        bool $claim = false,
    ): RepairAssignment {
        return DB::transaction(function () use ($ticket, $technicianId, $manager, $reason, $claim): RepairAssignment {
            $lockedTicket = RepairTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($claim && ! Gate::forUser($manager)->allows('claim', $lockedTicket)) {
                throw ValidationException::withMessages(['technician_id' => 'This device is no longer available to claim.']);
            }

            if ($lockedTicket->isClosed()) {
                throw ValidationException::withMessages([
                    'technician_id' => 'Closed repairs cannot be assigned.',
                ]);
            }

            if (! $lockedTicket->hasApprovedQuotation() || $lockedTicket->hasPendingRevision()) {
                throw ValidationException::withMessages([
                    'technician_id' => 'Customer approval on the active estimate is required before assigning a repair technician.',
                ]);
            }

            $technician = User::query()
                ->whereKey($technicianId)
                ->where('role', 'Technician')
                ->where('is_active', true)
                ->first();

            if ($technician === null) {
                throw ValidationException::withMessages([
                    'technician_id' => 'Select an active technician account.',
                ]);
            }

            $previousTechId = $lockedTicket->technician_id;
            if ($previousTechId === $technician->id) {
                throw ValidationException::withMessages([
                    'technician_id' => "{$technician->name} is already the active assigned technician for {$lockedTicket->ticket_number}.",
                ]);
            }

            $cleanReason = trim((string) $reason) ?: null;
            if ($previousTechId !== null && $cleanReason === null) {
                throw ValidationException::withMessages([
                    'reason' => 'Provide a reason when reassigning an existing repair assignment.',
                ]);
            }

            // Close any existing active primary assignment so there is never more than one active assignment.
            RepairAssignment::query()
                ->where('repair_ticket_id', $lockedTicket->id)
                ->where('status', RepairAssignment::STATUS_ACTIVE)
                ->update([
                    'status' => RepairAssignment::STATUS_REASSIGNED,
                    'ended_at' => now(),
                ]);

            $assignment = RepairAssignment::query()->create([
                'repair_ticket_id' => $lockedTicket->id,
                'previous_technician_id' => $previousTechId,
                'assigned_technician_id' => $technician->id,
                'assigned_by_user_id' => $manager->id,
                'reason' => $cleanReason,
                'status' => RepairAssignment::STATUS_ACTIVE,
                'assigned_at' => now(),
            ]);

            $previousStatus = $lockedTicket->status;
            $nextStatus = in_array($lockedTicket->status, [
                RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
                RepairTicket::STATUS_RECEIVED,
                RepairTicket::STATUS_DIAGNOSING,
                RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                'Pending Diagnosis',
                'Awaiting Approval',
            ], true) ? RepairTicket::STATUS_ASSIGNED : $lockedTicket->status;

            $lockedTicket->update([
                'technician_id' => $technician->id,
                'status' => $nextStatus,
            ]);

            if ($nextStatus === RepairTicket::STATUS_ASSIGNED) {
                $lockedTicket->ticketDevices()
                    ->whereIn('status', [
                        RepairTicket::STATUS_AWAITING_TECHNICIAN_ASSIGNMENT,
                        RepairTicket::STATUS_RECEIVED,
                        RepairTicket::STATUS_DIAGNOSING,
                        RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL,
                        'Pending Diagnosis',
                        'Awaiting Approval',
                    ])
                    ->update(['status' => RepairTicket::STATUS_ASSIGNED]);
            }

            $prevName = $previousTechId ? (User::query()->find($previousTechId)?->name ?? 'Unassigned') : null;
            $eventText = $prevName
                ? "Reassigned repair from {$prevName} to {$technician->name} by {$manager->name}. Reason: {$cleanReason}"
                : "Assigned repair technician {$technician->name} by {$manager->name}.";

            $this->auditService->logTicketEvent($lockedTicket, $eventText, $manager, previousStatus: $previousStatus);
            $this->auditService->log(
                category: 'user',
                actionText: "{$manager->name} ".($prevName ? "reassigned {$lockedTicket->ticket_number} from {$prevName} to {$technician->name}" : "assigned {$lockedTicket->ticket_number} to {$technician->name}").'.',
                ticketNumber: $lockedTicket->ticket_number,
                user: $manager,
            );

            SystemNotification::query()->create([
                'type' => 'Technician Assigned',
                'channel' => 'System',
                'message' => "{$lockedTicket->ticket_number} ({$lockedTicket->device?->brand_model}) assigned to {$technician->name} by {$manager->name}.",
                'repair_ticket_id' => $lockedTicket->id,
                'is_read' => false,
            ]);

            $freshTicket = $lockedTicket->fresh();
            DB::afterCommit(fn () => event(new RepairStatusUpdated(
                ticket: $freshTicket,
                previousStatus: $previousStatus,
                notifyCustomer: true,
                actorName: $manager->name,
            )));

            return $assignment->load(['assignedTechnician', 'previousTechnician', 'assignedBy']);
        }, attempts: 3);
    }

    /**
     * @param  array{completion_summary?: ?string, work_performed?: ?string, completion_notes?: ?string}  $completionData
     */
    public function updateStatus(
        RepairTicket $ticket,
        string $newStatus,
        User $actor,
        ?string $note = null,
        bool $notifyCustomer = true,
        ?string $signatureName = null,
        ?string $signatureSvgPath = null,
        array $completionData = [],
    ): RepairTicket {
        $newStatus = RepairTicket::canonicalStatus($newStatus);

        if ($newStatus === RepairTicket::STATUS_RELEASED) {
            throw ValidationException::withMessages([
                'status' => 'Device release must be completed by the Cashier after payment is recorded.',
            ]);
        }

        if ($newStatus === RepairTicket::STATUS_CANCELLED) {
            return $this->cancelTicket($ticket, (string) $note, $actor, $notifyCustomer);
        }

        return DB::transaction(function () use ($ticket, $newStatus, $actor, $note, $notifyCustomer, $completionData): RepairTicket {
            $lockedTicket = RepairTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if ($actor->isTechnician()) {
                $ability = in_array($newStatus, RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true) ? 'performRepair' : 'update';
                Gate::forUser($actor)->authorize($ability, $lockedTicket);
            }

            if ($lockedTicket->invoice?->isPaid()) {
                throw ValidationException::withMessages(['status' => 'A paid device can only be handed over.']);
            }

            if ($newStatus === RepairTicket::STATUS_UNREPAIRABLE && trim((string) $note) === '') {
                throw ValidationException::withMessages(['note' => 'Record why the device cannot be repaired.']);
            }

            if ($lockedTicket->isClosed()) {
                throw ValidationException::withMessages([
                    'status' => 'Closed repair tickets cannot be modified.',
                ]);
            }

            if (! $lockedTicket->canTransitionTo($newStatus)) {
                throw ValidationException::withMessages([
                    'status' => "Invalid status transition from {$lockedTicket->status} to {$newStatus}.",
                ]);
            }

            if ($newStatus === RepairTicket::STATUS_AWAITING_CUSTOMER_APPROVAL
                && ! $lockedTicket->quotations()->where('approval_status', 'Pending')->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Prepare a repair estimate first before moving the ticket to Awaiting Customer Approval.',
                ]);
            }

            if (in_array($newStatus, RepairTicket::APPROVAL_REQUIRED_STATUSES, true)) {
                if (! $lockedTicket->hasApprovedQuotation() || $lockedTicket->hasPendingRevision()) {
                    throw ValidationException::withMessages([
                        'status' => 'Customer approval on the latest estimate is required before starting or advancing repair work.',
                    ]);
                }
            }

            if (in_array($newStatus, RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true) && $lockedTicket->technician_id === null) {
                throw ValidationException::withMessages([
                    'status' => 'A Manager must assign a repair technician before repair work can start.',
                ]);
            }

            if (in_array($newStatus, [RepairTicket::STATUS_QUALITY_CHECK, RepairTicket::STATUS_READY_FOR_PICKUP], true) && $lockedTicket->hasUninstalledQuotedParts()) {
                throw ValidationException::withMessages(['status' => 'Record installation of all required replacement parts before testing or completing the repair.']);
            }

            if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                $this->requireQualityEvidence(
                    (bool) ($completionData['quality_checked'] ?? false),
                    $completionData['work_performed'] ?? $lockedTicket->work_performed,
                    $completionData['completion_summary'] ?? $lockedTicket->completion_summary,
                );
            }

            $previousStatus = $lockedTicket->status;

            $lockedTicket->status = $newStatus;
            if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP && ! empty($completionData['quality_checked'])) {
                $note = trim((string) $note.' Quality check passed.');
            }

            if ($newStatus === RepairTicket::STATUS_DIAGNOSING && $lockedTicket->diagnosed_by_user_id === null) {
                $lockedTicket->diagnosed_by_user_id = $actor->id;
                $lockedTicket->diagnosed_at = now();
            }

            if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                $workPerformed = trim((string) ($completionData['work_performed'] ?? $lockedTicket->work_performed ?? ''));
                $completionSummary = trim((string) ($completionData['completion_summary'] ?? $lockedTicket->completion_summary ?? ''));
                $completionNotes = trim((string) ($completionData['completion_notes'] ?? $lockedTicket->completion_notes ?? ''));

                $lockedTicket->work_performed = $workPerformed ?: ($completionSummary ?: null);
                $lockedTicket->completion_summary = $completionSummary ?: ($workPerformed ?: null);
                $lockedTicket->completion_notes = $completionNotes ?: null;
                $lockedTicket->completed_at = now();
                $lockedTicket->quality_checked_at = now();
                $lockedTicket->completed_by_user_id = $actor->id;

                RepairAssignment::query()
                    ->where('repair_ticket_id', $lockedTicket->id)
                    ->where('status', RepairAssignment::STATUS_ACTIVE)
                    ->update([
                        'status' => RepairAssignment::STATUS_COMPLETED,
                        'ended_at' => now(),
                    ]);
            }

            if ($newStatus === RepairTicket::STATUS_IN_PROGRESS && $previousStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                $lockedTicket->completed_at = null;
                $lockedTicket->completed_by_user_id = null;
                $lockedTicket->quality_checked_at = null;
            }

            $lockedTicket->save();

            $devicesCount = $lockedTicket->ticketDevices()->count();
            if ($devicesCount === 1) {
                $lockedTicket->ticketDevices()->update([
                    'status' => $newStatus,
                    'completed_at' => $newStatus === RepairTicket::STATUS_READY_FOR_PICKUP ? now() : null,
                ]);
            } elseif ($devicesCount > 1) {
                if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                    $lockedTicket->ticketDevices()
                        ->whereNotIn('status', [RepairTicket::STATUS_CANCELLED, RepairTicket::STATUS_ESTIMATE_DECLINED, RepairTicket::STATUS_RELEASED, 'Declined / Closed'])
                        ->update([
                            'status' => RepairTicket::STATUS_READY_FOR_PICKUP,
                            'completed_at' => now(),
                        ]);
                } elseif (in_array($newStatus, [RepairTicket::STATUS_DIAGNOSING, RepairTicket::STATUS_IN_PROGRESS], true)) {
                    $lockedTicket->ticketDevices()
                        ->whereIn('status', [RepairTicket::STATUS_RECEIVED, RepairTicket::STATUS_ASSIGNED, RepairTicket::STATUS_ON_HOLD, 'Pending Diagnosis', 'Waiting for parts'])
                        ->update(['status' => $newStatus]);
                }
            }

            if ($newStatus === RepairTicket::STATUS_UNREPAIRABLE) {
                $this->returnAttachedPartsOnClose($lockedTicket, $actor, 'Returned unused part (device marked unrepairable)');
            }

            if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP && $lockedTicket->hasApprovedQuotation()) {
                $this->invoicePaymentService->syncInvoiceForTicket($lockedTicket);
            }

            $logMessage = trim((string) $note) !== ''
                ? "{$newStatus} — ".trim((string) $note)
                : "Status updated to {$newStatus}.";

            $this->auditService->logTicketEvent($lockedTicket, $logMessage, $actor, previousStatus: $previousStatus);

            $userAudit = match ($newStatus) {
                RepairTicket::STATUS_READY_FOR_PICKUP => "{$lockedTicket->customer?->name} was notified that {$lockedTicket->ticket_number} is Ready for Pickup and queued for cashier payment.",
                RepairTicket::STATUS_ON_HOLD => "{$lockedTicket->ticket_number} was placed On Hold.",
                RepairTicket::STATUS_ESTIMATE_DECLINED => "{$lockedTicket->ticket_number} was closed as Estimate Declined.",
                default => "{$actor->name} moved {$lockedTicket->ticket_number} to {$newStatus}.",
            };

            $this->auditService->log(
                category: 'user',
                actionText: $userAudit,
                ticketNumber: $lockedTicket->ticket_number,
                user: $actor,
            );

            $eventTicket = $lockedTicket->fresh();
            DB::afterCommit(fn () => event(new RepairStatusUpdated(
                ticket: $eventTicket,
                previousStatus: $previousStatus,
                notifyCustomer: $notifyCustomer,
                actorName: $actor->name,
            )));

            return $lockedTicket->fresh(['customer', 'device', 'ticketDevices.device', 'receivedBy', 'diagnosedBy', 'technician', 'partsUsed', 'logs', 'invoice', 'quotations', 'assignments']) ?? $lockedTicket;
        });
    }

    private function requireQualityEvidence(bool $passed, ?string $work, ?string $summary = null): void
    {
        if (! $passed) {
            throw ValidationException::withMessages(['quality_checked' => 'Confirm the device passed quality checks before marking it ready.']);
        }
        if (trim((string) $work) === '' && trim((string) $summary) === '') {
            throw ValidationException::withMessages(['work_performed' => 'Record the work performed or completion summary before marking the repair Ready for Pickup.']);
        }
    }

    public function updateDeviceStatus(
        RepairTicket $ticket,
        RepairTicketDevice $ticketDevice,
        string $newStatus,
        User $actor,
        ?string $findings = null,
        ?string $workPerformed = null,
        ?string $note = null,
        bool $notifyCustomer = true,
        bool $qualityChecked = false,
    ): RepairTicketDevice {
        if ($ticketDevice->repair_ticket_id !== $ticket->id) {
            throw ValidationException::withMessages([
                'device' => 'This device does not belong to the selected repair ticket.',
            ]);
        }

        $newStatus = RepairTicket::canonicalStatus($newStatus);

        if ($newStatus === RepairTicket::STATUS_RELEASED) {
            throw ValidationException::withMessages([
                'status' => 'Device release must be completed by the Cashier after payment is recorded.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $ticketDevice, $newStatus, $actor, $findings, $workPerformed, $note, $notifyCustomer, $qualityChecked): RepairTicketDevice {
            $lockedTicket = RepairTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $lockedDevice = RepairTicketDevice::query()->with('device')->whereKey($ticketDevice->id)->lockForUpdate()->firstOrFail();

            if ($actor->isTechnician()) {
                $ability = in_array($newStatus, RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true) ? 'performRepair' : 'update';
                Gate::forUser($actor)->authorize($ability, $lockedTicket);
            }
            if ($lockedTicket->invoice?->isPaid()) {
                throw ValidationException::withMessages(['status' => 'A paid device can only be handed over.']);
            }

            if ($lockedTicket->isClosed()) {
                throw ValidationException::withMessages([
                    'status' => 'Closed repair tickets cannot be modified.',
                ]);
            }

            if (in_array($newStatus, RepairTicket::APPROVAL_REQUIRED_STATUSES, true)) {
                if (! $lockedTicket->hasApprovedQuotation() || $lockedTicket->hasPendingRevision()) {
                    throw ValidationException::withMessages([
                        'status' => 'Customer approval on the active estimate is required before advancing device repair work.',
                    ]);
                }
            }

            if (in_array($newStatus, RepairTicket::ASSIGNMENT_REQUIRED_STATUSES, true) && $lockedTicket->technician_id === null) {
                throw ValidationException::withMessages([
                    'status' => 'A Manager must assign a repair technician before repair work can start.',
                ]);
            }

            $previousTicketStatus = $lockedTicket->status;
            $previousDeviceStatus = $lockedDevice->status;

            $updates = ['status' => $newStatus];
            if ($findings !== null && trim($findings) !== '') {
                $updates['findings'] = trim($findings);
            }
            if ($workPerformed !== null && trim($workPerformed) !== '') {
                $updates['work_performed'] = trim($workPerformed);
            }
            if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                if (! in_array($newStatus, RepairTicket::STATUS_TRANSITIONS[$lockedDevice->status] ?? [], true)) {
                    throw ValidationException::withMessages(['status' => 'Start repair or quality checking on this device before marking it ready.']);
                }
                $this->requireQualityEvidence($qualityChecked, $updates['work_performed'] ?? $lockedDevice->work_performed);
                $updates['completed_at'] = now();
                $note = trim((string) $note.' Quality check passed.');

            }

            $lockedDevice->update($updates);

            if ($newStatus === RepairTicket::STATUS_DIAGNOSING && $lockedTicket->diagnosed_by_user_id === null) {
                $lockedTicket->update([
                    'diagnosed_by_user_id' => $actor->id,
                    'diagnosed_at' => now(),
                ]);
            }

            $nextOverallStatus = $lockedTicket->syncOverallStatusFromDevices();

            if ($nextOverallStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                if ($newStatus === RepairTicket::STATUS_READY_FOR_PICKUP) {
                    $combinedWork = $lockedTicket->ticketDevices()
                        ->get()
                        ->map(static fn (RepairTicketDevice $td): ?string => $td->work_performed ? ($td->device?->brand_model.': '.$td->work_performed) : null)
                        ->filter()
                        ->implode(' | ');

                    $lockedTicket->update([
                        'work_performed' => $lockedTicket->work_performed ?: $combinedWork,
                        'completion_summary' => $lockedTicket->completion_summary ?: $combinedWork,
                        'completed_at' => $lockedTicket->completed_at ?? now(),
                        'completed_by_user_id' => $actor->id,
                        'quality_checked_at' => now(),
                    ]);
                }

                RepairAssignment::query()
                    ->where('repair_ticket_id', $lockedTicket->id)
                    ->where('status', RepairAssignment::STATUS_ACTIVE)
                    ->update([
                        'status' => RepairAssignment::STATUS_COMPLETED,
                        'ended_at' => now(),
                    ]);

                if ($lockedTicket->hasApprovedQuotation()) {
                    $this->invoicePaymentService->syncInvoiceForTicket($lockedTicket->fresh());
                }
            }

            $deviceLabel = $lockedDevice->device?->brand_model ?? 'Device';
            $notePart = trim((string) $note) !== '' ? ' — '.trim((string) $note) : '';
            $this->auditService->logTicketEvent(
                ticket: $lockedTicket,
                eventText: "{$deviceLabel}: {$previousDeviceStatus} -> {$newStatus}{$notePart}.",
                user: $actor,
            );

            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} updated {$deviceLabel} on {$lockedTicket->ticket_number} to {$newStatus}.",
                ticketNumber: $lockedTicket->ticket_number,
                user: $actor,
            );

            if ($nextOverallStatus !== $previousTicketStatus) {
                $freshTicket = $lockedTicket->fresh();
                DB::afterCommit(fn () => event(new RepairStatusUpdated(
                    ticket: $freshTicket,
                    previousStatus: $previousTicketStatus,
                    notifyCustomer: $notifyCustomer,
                    actorName: $actor->name,
                )));
            }

            return $lockedDevice->fresh('device') ?? $lockedDevice;
        });
    }

    public function cancelTicket(
        RepairTicket $ticket,
        string $reason,
        User $actor,
        bool $notifyCustomer = true,
    ): RepairTicket {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Provide a reason for cancelling this repair ticket.',
            ]);
        }

        if ($ticket->status === RepairTicket::STATUS_RELEASED) {
            throw ValidationException::withMessages([
                'status' => 'Released repair tickets cannot be cancelled.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $cleanReason, $actor, $notifyCustomer): RepairTicket {
            $lockedTicket = RepairTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if ($lockedTicket->released_at !== null || $lockedTicket->isClosed() || $lockedTicket->invoice?->isPaid()) {
                throw ValidationException::withMessages(['status' => 'A closed, paid, or handed-over device cannot be cancelled.']);
            }

            $previousStatus = $lockedTicket->status;

            $this->returnAttachedPartsOnClose($lockedTicket, $actor, "Auto-returned on repair cancellation: {$cleanReason}");

            $lockedTicket->update([
                'status' => RepairTicket::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => $cleanReason,
            ]);

            $lockedTicket->ticketDevices()->update(['status' => RepairTicket::STATUS_CANCELLED]);

            RepairAssignment::query()
                ->where('repair_ticket_id', $lockedTicket->id)
                ->where('status', RepairAssignment::STATUS_ACTIVE)
                ->update([
                    'status' => RepairAssignment::STATUS_REASSIGNED,
                    'ended_at' => now(),
                ]);

            $this->auditService->logTicketEvent($lockedTicket, "Repair cancelled by {$actor->name}. Reason: {$cleanReason}", $actor, previousStatus: $previousStatus);
            $this->auditService->log(
                category: 'user',
                actionText: "{$actor->name} cancelled {$lockedTicket->ticket_number}. Reason: {$cleanReason}",
                ticketNumber: $lockedTicket->ticket_number,
                user: $actor,
            );

            $freshTicket = $lockedTicket->fresh();
            DB::afterCommit(fn () => event(new RepairStatusUpdated(
                ticket: $freshTicket,
                previousStatus: $previousStatus,
                notifyCustomer: $notifyCustomer,
                actorName: $actor->name,
            )));

            return $freshTicket ?? $lockedTicket;
        });
    }

    private function returnAttachedPartsOnClose(RepairTicket $lockedTicket, User $actor, string $reason): void
    {
        $attachedParts = $lockedTicket->partsUsed()->with('part')->get();
        foreach ($attachedParts as $ticketPart) {
            if ($ticketPart->part !== null) {
                $this->inventoryService->adjustStock(
                    part: $ticketPart->part,
                    type: StockMovement::TYPE_RETURNED,
                    quantity: $ticketPart->quantity,
                    actor: $actor,
                    ticket: $lockedTicket,
                    reason: $reason,
                );
            }

            $partName = $ticketPart->part_name;
            $qty = $ticketPart->quantity;
            $ticketPart->delete();

            $this->auditService->logTicketEvent(
                ticket: $lockedTicket,
                eventText: "{$partName} (x{$qty}) automatically returned to stock.",
                user: $actor,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDetails(RepairTicket $ticket, array $data, User $actor): RepairTicket
    {
        return DB::transaction(function () use ($ticket, $data, $actor): RepairTicket {
            $ticket = RepairTicket::query()->lockForUpdate()->findOrFail($ticket->id);
            $updatingDiagnosis = array_intersect(RepairTicket::DIAGNOSIS_FIELDS, array_keys($data)) !== [];
            Gate::forUser($actor)->authorize($updatingDiagnosis ? 'diagnose' : 'update', $ticket);
            if ($ticket->invoice?->isPaid()) {
                throw ValidationException::withMessages(['details' => 'A paid device can only be handed over.']);
            }

            $previousStatus = $ticket->status;
            $updates = [];

            foreach (['due_label', 'physical_condition', 'intake_color', 'intake_notes', 'findings', 'customer_explanation', 'recommended_repair', 'technician_remarks', 'completion_summary', 'work_performed', 'completion_notes'] as $strField) {
                if (array_key_exists($strField, $data)) {
                    $updates[$strField] = $data[$strField] !== null ? trim((string) $data[$strField]) : null;
                }
            }

            if (array_key_exists('due_date', $data) && $data['due_date']) {
                $updates['due_date'] = $data['due_date'];
            }

            if (isset($data['accessories_received'])) {
                $updates['accessories_received'] = (bool) $data['accessories_received'];
            }

            $inspectionResults = $data['inspection_results'] ?? [];
            foreach (array_keys(RepairTicket::LEGACY_INSPECTION_DEFAULTS) as $field) {
                if (! isset($inspectionResults[$field]) && isset($data[$field])) {
                    $inspectionResults[$field] = $data[$field] ? 'yes' : 'no';
                }
                if (in_array($inspectionResults[$field] ?? null, ['yes', 'no'], true)) {
                    $updates[$field] = $inspectionResults[$field] === 'yes';
                }
            }

            if ($inspectionResults !== []) {
                $updates['inspection_results'] = array_replace($ticket->inspection_results ?? [], $inspectionResults);
            }

            // Saving technical diagnosis on a newly received ticket moves it cleanly into Diagnosing.
            $hasDiagnosisInput = ! empty($updates['findings']) || ! empty($updates['recommended_repair']);
            if ($hasDiagnosisInput) {
                if ($ticket->diagnosed_by_user_id === null) {
                    $updates['diagnosed_by_user_id'] = $actor->id;
                    $updates['diagnosed_at'] = now();
                }
                if (in_array($ticket->status, [RepairTicket::STATUS_RECEIVED, 'Pending Diagnosis'], true)) {
                    $updates['status'] = RepairTicket::STATUS_DIAGNOSING;
                }
            }

            // Do not allow silently overriding an already-approved quotation's pricing via details form.
            if (! $ticket->hasApprovedQuotation()) {
                foreach (['labor_cost', 'service_fee', 'discount'] as $moneyField) {
                    if (array_key_exists($moneyField, $data) && $data[$moneyField] !== null && $data[$moneyField] !== '') {
                        $updates[$moneyField] = max(0.0, (float) $data[$moneyField]);
                    }
                }
            }

            if ($updates !== []) {
                $ticket->update($updates);
                if ($ticket->status !== $previousStatus && $ticket->repair_order_id) {
                    $ticket->ticketDevices()->where('status', $previousStatus)->update(['status' => $ticket->status]);
                }
                if (array_key_exists('physical_condition', $updates)) {
                    $ticket->ticketDevices()->where('device_id', $ticket->device_id)->update(['physical_condition' => $updates['physical_condition']]);
                }
            }

            if (array_key_exists('findings', $data) || array_key_exists('recommended_repair', $data) || array_key_exists('customer_explanation', $data)) {
                $this->auditService->logTicketEvent($ticket, 'Device diagnosis saved.', $actor, previousStatus: $previousStatus);
            } elseif ($updates !== []) {
                $this->auditService->logTicketEvent($ticket, 'Intake or repair details updated.', $actor);
            }

            return $ticket->fresh(['customer', 'device', 'receivedBy', 'diagnosedBy', 'technician', 'partsUsed', 'invoice', 'quotations', 'previousRepairHistory', 'assignments']) ?? $ticket;
        });
    }

    public function attachPart(
        RepairTicket $ticket,
        Part $part,
        int $quantity,
        User $actor,
        ?string $operationKey = null,
        ?string $scope = null,
        ?string $reason = null,
        ?int $approvedEstimateId = null,
        bool $compatibilityConfirmed = false,
    ): void {
        $qty = max(1, $quantity);

        DB::transaction(function () use ($ticket, $part, $qty, $actor, $operationKey, $scope, $reason, $approvedEstimateId, $compatibilityConfirmed): void {
            $ticket = $this->lockRepairForStock($ticket, $actor);
            if ($this->stockOperationRecorded($ticket, $operationKey)) {
                return;
            }

            if ($ticket->statusGroup() !== RepairTicket::STATUS_IN_PROGRESS) {
                throw ValidationException::withMessages(['part_id' => 'Start or resume the repair before recording an installed part.']);
            }

            $approved = $ticket->approvedQuotation;
            if ($approvedEstimateId !== null && $approved?->id !== $approvedEstimateId) {
                throw ValidationException::withMessages(['part_id' => 'The approved estimate changed. Review Repair Progress before recording this part.']);
            }

            $quotedPart = collect($approved?->estimated_parts)->firstWhere('part_id', $part->id);
            $existing = $ticket->partsUsed()->where('part_id', $part->id)->first();
            $quotedUse = $scope === 'quoted' || $scope === null;
            if ($quotedUse && filled($approved?->estimated_parts) && $quotedPart === null) {
                throw ValidationException::withMessages(['part_id' => 'This part is not listed in the approved estimate. Choose the correct part usage.']);
            }
            if ($quotedPart !== null && $quotedUse && $qty + ($existing?->quantity ?? 0) > (int) $quotedPart['quantity']) {
                throw ValidationException::withMessages(['quantity' => 'This quantity exceeds the remaining quantity on the approved estimate.']);
            }

            if ($approvedEstimateId !== null || filled($approved?->estimated_parts)) {
                $part = Part::query()->lockForUpdate()->findOrFail($part->id);
                if (! $part->matchesDeviceModel($ticket->device?->brand_model)) {
                    if (! $compatibilityConfirmed) {
                        throw ValidationException::withMessages(['compatibility_confirmed' => 'Verify that this part fits the device before recording installation.']);
                    }

                    $reason = trim(($reason ?? '').' Compatibility verified by technician.');
                }
            }

            $purpose = StockMovement::REPAIR_PART_SCOPES[$scope] ?? 'Used in repair';
            $updatedPart = $this->inventoryService->adjustStock(
                part: $part,
                type: 'used',
                quantity: $qty,
                actor: $actor,
                ticket: $ticket,
                reason: $purpose,
                notes: $reason,
                repairOperationKey: $operationKey,
            );

            if ($existing) {
                $existing->increment('quantity', $qty);
            } else {
                RepairTicketPart::query()->create([
                    'repair_ticket_id' => $ticket->id,
                    'part_id' => $part->id,
                    'part_name' => $part->name,
                    'part_code' => $part->code,
                    'unit_cost' => $updatedPart->cost_price,
                    'unit_price' => $updatedPart->unit_price,
                    'quantity' => $qty,
                ]);
            }

            $this->invoicePaymentService->syncInvoiceForTicket($ticket);

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: "{$part->name} used (x{$qty}). {$purpose}.".($reason ? " {$reason}" : ''),
                user: $actor,
            );

        }, attempts: 3);
    }

    public function removePart(RepairTicket $ticket, RepairTicketPart $ticketPart, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($ticket, $ticketPart, $actor, $reason): void {
            $ticket = $this->lockRepairForStock($ticket, $actor);
            $ticketPart = $ticket->partsUsed()->with('part')->whereKey($ticketPart->id)->first();
            if ($ticketPart === null) {
                return;
            }

            if ($ticketPart->part) {
                $this->inventoryService->adjustStock(
                    part: $ticketPart->part,
                    type: 'returned',
                    quantity: $ticketPart->quantity,
                    actor: $actor,
                    ticket: $ticket,
                    reason: $reason ?: 'Unused part returned to stock',
                );
            }

            $partName = $ticketPart->part_name;
            $ticketPart->delete();

            $this->invoicePaymentService->syncInvoiceForTicket($ticket);
            $this->auditService->logTicketEvent($ticket, "{$partName} returned to stock.", $actor);
        });
    }

    public function reportDamagedPart(RepairTicket $ticket, Part $part, int $quantity, string $reason, User $actor, ?string $notes = null, ?string $operationKey = null): Part
    {
        $qty = max(1, $quantity);
        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Damaged / DOA during repair';

        return DB::transaction(function () use ($ticket, $part, $qty, $cleanReason, $notes, $actor, $operationKey): Part {
            $ticket = $this->lockRepairForStock($ticket, $actor);
            if ($this->stockOperationRecorded($ticket, $operationKey)) {
                return $part->refresh();
            }

            $updatedPart = $this->inventoryService->adjustStock(
                part: $part,
                type: 'damaged',
                quantity: $qty,
                actor: $actor,
                ticket: $ticket,
                reason: $cleanReason,
                notes: $notes,
                repairOperationKey: $operationKey,
            );

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: "Damaged/DOA part recorded: {$part->name} (x{$qty}) — {$cleanReason}. Not billed to customer.",
                user: $actor,
            );

            return $updatedPart;
        });
    }

    private function lockRepairForStock(RepairTicket $ticket, User $actor): RepairTicket
    {
        $ticket = RepairTicket::query()->lockForUpdate()->findOrFail($ticket->id);
        Gate::forUser($actor)->authorize('performRepair', $ticket);

        if (! $ticket->hasApprovedQuotation() || $ticket->hasPendingRevision() || $ticket->technician_id === null
            || $ticket->invoice?->isPaid() || ($ticket->isReadyForPickup() && str_starts_with($ticket->ticket_number, 'JOB-'))) {
            throw ValidationException::withMessages(['part_id' => 'Parts can only be recorded on an assigned repair with an approved estimate before it is ready for pickup.']);
        }

        return $ticket;
    }

    private function stockOperationRecorded(RepairTicket $ticket, ?string $operationKey): bool
    {
        return $operationKey !== null && StockMovement::query()
            ->where('repair_ticket_id', $ticket->id)->where('repair_operation_key', $operationKey)->exists();
    }

    public function addNote(RepairTicket $ticket, string $note, User $actor): RepairTicketLog
    {
        return $this->auditService->logTicketEvent(
            ticket: $ticket,
            eventText: 'Note: '.trim($note),
            user: $actor,
        );
    }

    public function uploadPhoto(
        RepairTicket $ticket,
        string $stage,
        UploadedFile $file,
        User $actor,
        ?string $caption = null,
    ): RepairTicketPhoto {
        $existingPhoto = RepairTicketPhoto::query()
            ->where('repair_ticket_id', $ticket->id)
            ->where('stage', $stage)
            ->first();

        $path = $file->store('repair-photos', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be saved. Try uploading it again.']);
        }

        if ($existingPhoto !== null && str_starts_with((string) $existingPhoto->file_path, 'repair-photos/') && $existingPhoto->file_path !== $path) {
            Storage::disk('local')->delete((string) $existingPhoto->file_path);
        }

        $photo = RepairTicketPhoto::query()->updateOrCreate(
            ['repair_ticket_id' => $ticket->id, 'stage' => $stage],
            [
                'file_path' => $path,
                'caption' => $caption ?: ucfirst(str_replace('_', ' ', $stage)).' photo added by '.$actor->name,
                'uploaded_by' => $actor->id,
            ]
        );

        $this->auditService->logTicketEvent($ticket, "Uploaded {$stage} photo.", $actor);

        return $photo;
    }

    public function attachLocalFileAsPhoto(
        RepairTicket $ticket,
        string $localStoragePath,
        User $actor,
        string $stage = 'before_front',
        string $caption = 'Condition photo from customer inquiry',
    ): ?RepairTicketPhoto {
        if ($localStoragePath === '' || ! Storage::disk('local')->exists($localStoragePath)) {
            return null;
        }

        if ($ticket->photos()->where('stage', $stage)->exists()) {
            return null;
        }

        $ext = pathinfo($localStoragePath, PATHINFO_EXTENSION) ?: 'jpg';
        $targetRelative = 'repair-photos/inq_'.$ticket->id.'_'.uniqid().'.'.$ext;
        $contents = Storage::disk('local')->get($localStoragePath);
        if (! Storage::disk('local')->put($targetRelative, $contents)) {
            throw ValidationException::withMessages(['photo' => 'The inquiry photo could not be saved to the repair job.']);
        }

        return RepairTicketPhoto::query()->create([
            'repair_ticket_id' => $ticket->id,
            'stage' => $stage,
            'file_path' => $targetRelative,
            'caption' => $caption,
            'uploaded_by' => $actor->id,
        ]);
    }

    public function deletePhoto(RepairTicket $ticket, RepairTicketPhoto $photo, User $actor): void
    {
        $stage = $photo->stage;
        $rawPath = (string) $photo->file_path;
        if (str_starts_with($rawPath, 'repair-photos/')) {
            Storage::disk('local')->delete($rawPath);
        }
        $rel = ltrim(str_replace('/storage/', '', $rawPath), '/');
        $filename = basename($rawPath);

        $candidates = [
            storage_path('app/public/'.$rel),
            public_path('storage/'.$rel),
            public_path('repair-photos/'.$filename),
            storage_path('app/public/repair-photos/'.$filename),
        ];

        foreach ($candidates as $filePath) {
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }

        $photo->delete();

        $this->auditService->logTicketEvent($ticket, "Deleted {$stage} photo.", $actor);
    }

    public function sendStaffReply(RepairTicket $ticket, string $body, User $actor): CustomerMessage
    {
        $roleLabel = strtolower($actor->role);
        $message = CustomerMessage::query()->create([
            'repair_ticket_id' => $ticket->id,
            'sender_type' => 'staff',
            'sender_name' => "{$actor->name}, {$roleLabel}",
            'body' => trim($body),
            'is_read' => true,
        ]);

        $this->auditService->logTicketEvent($ticket, 'Replied to the customer.', $actor);
        $this->auditService->log(
            category: 'user',
            actionText: "Reply sent to {$ticket->customer?->name} on {$ticket->ticket_number}. The customer is emailed.",
            ticketNumber: $ticket->ticket_number,
            user: $actor,
        );

        event(new CustomerMessageSent($ticket, $message));

        return $message;
    }
}
