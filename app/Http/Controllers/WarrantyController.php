<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\RepairOrder;
use App\Models\RepairTicket;
use App\Models\ShopSetting;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Models\WarrantyClaimPart;
use App\Services\WarrantyService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class WarrantyController extends Controller
{
    public function __construct(
        public WarrantyService $warrantyService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Warranty::class);

        $user = $request->user();
        $search = trim((string) $request->query('q', ''));
        $searchLower = mb_strtolower($search);

        $defaultTab = match (true) {
            $user->isManager() => 'approvals',
            $user->isTechnician() => 'queue',
            default => 'all',
        };
        $tab = trim((string) $request->query('tab', $defaultTab));
        $allowedTabs = match (true) {
            $user->isCashier() => ['all', 'active', 'ready', 'closed'],
            $user->isManager() => ['approvals', 'all', 'active', 'ready', 'closed', 'records'],
            $user->isTechnician() => ['queue', 'all', 'ready', 'closed', 'records'],
            default => ['all', 'approvals', 'active', 'ready', 'closed', 'records'],
        };
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = $defaultTab;
        }

        $allClaims = WarrantyClaim::query()
            ->with([
                'warranty',
                'repairTicket.repairOrder',
                'repairTicket.device',
                'device',
                'customer',
                'assignedTechnician',
                'convertedRepairOrder',
            ])
            ->latest('id')
            ->get();

        $pendingInspectionCount = $allClaims->whereIn('status', [
            WarrantyClaim::STATUS_PENDING_INSPECTION,
            WarrantyClaim::STATUS_UNDER_INSPECTION,
            WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL,
        ])->count();

        $ongoingRepairsCount = $allClaims->whereIn('status', [
            WarrantyClaim::STATUS_APPROVED,
            WarrantyClaim::STATUS_IN_PROGRESS,
        ])->count();

        $readyForPickupCount = $allClaims->filter(
            static fn (WarrantyClaim $c): bool => $c->isReadyForRelease()
        )->count();

        $needsApprovalCount = $allClaims->where('status', WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL)->count();

        $techQueueCount = $allClaims->whereIn('status', [
            WarrantyClaim::STATUS_PENDING_INSPECTION,
            WarrantyClaim::STATUS_UNDER_INSPECTION,
            WarrantyClaim::STATUS_APPROVED,
            WarrantyClaim::STATUS_IN_PROGRESS,
        ])->count();

        $tabClaims = match ($tab) {
            'approvals' => $allClaims->where('status', WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL)->values(),
            'queue' => $allClaims->whereIn('status', [
                WarrantyClaim::STATUS_PENDING_INSPECTION,
                WarrantyClaim::STATUS_UNDER_INSPECTION,
                WarrantyClaim::STATUS_APPROVED,
                WarrantyClaim::STATUS_IN_PROGRESS,
            ])->values(),
            'active' => $allClaims->filter(static fn (WarrantyClaim $c): bool => ! $c->isClosed())->values(),
            'ready' => $allClaims->filter(static fn (WarrantyClaim $c): bool => $c->isReadyForRelease())->values(),
            'closed' => $allClaims->filter(static fn (WarrantyClaim $c): bool => $c->isClosed())->values(),
            default => $allClaims->values(),
        };

        $filteredClaims = $searchLower === ''
            ? $tabClaims
            : $tabClaims->filter(static function (WarrantyClaim $cl) use ($searchLower): bool {
                $hay = mb_strtolower(implode(' ', array_filter([
                    $cl->claim_number,
                    $cl->customer?->name,
                    $cl->deviceLabel(),
                    $cl->repairTicket?->ticket_number,
                    $cl->repairTicket?->trackingReference(),
                    $cl->issue_description,
                    $cl->status,
                ])));

                return str_contains($hay, $searchLower);
            })->values();

        $warranties = collect();
        if (! $user->isCashier()) {
            $allWarranties = Warranty::query()
                ->with(['repairTicket.repairOrder', 'repairTicket.device', 'device', 'customer', 'claims'])
                ->latest('id')
                ->get();

            $warranties = $searchLower === ''
                ? $allWarranties
                : $allWarranties->filter(static function (Warranty $w) use ($searchLower): bool {
                    $hay = mb_strtolower(implode(' ', array_filter([
                        $w->repairTicket?->ticket_number,
                        $w->repairTicket?->trackingReference(),
                        $w->customer?->name,
                        $w->device?->brand_model ?? $w->repairTicket?->device?->brand_model,
                        $w->parts_covered,
                    ])));

                    return str_contains($hay, $searchLower);
                })->values();
        }

        $warrantyDays = (int) ShopSetting::getValue('warranty_days', Warranty::DEFAULT_DURATION_DAYS);

        return view('staff.warranty', [
            'claims' => $filteredClaims,
            'allClaimsCount' => $allClaims->count(),
            'warranties' => $warranties,
            'pendingInspectionCount' => $pendingInspectionCount,
            'ongoingRepairsCount' => $ongoingRepairsCount,
            'readyForPickupCount' => $readyForPickupCount,
            'needsApprovalCount' => $needsApprovalCount,
            'techQueueCount' => $techQueueCount,
            'tab' => $tab,
            'allowedTabs' => $allowedTabs,
            'warrantyDays' => $warrantyDays,
            'search' => $search,
        ]);
    }

    /**
     * AJAX lookup for Cashier New Warranty Claim modal.
     * Supports RepairOrder reference_number (REP-...), legacy RS-..., or JOB-... ticket_number.
     */
    public function lookupRepair(Request $request): JsonResponse
    {
        Gate::authorize('create', Warranty::class);

        $raw = strtoupper(trim((string) $request->query('q', '')));
        if ($raw === '') {
            return response()->json(['found' => false, 'message' => 'Enter a repair reference number.'], 422);
        }

        $order = RepairOrder::query()
            ->with(['customer', 'jobs.device', 'jobs.warranty.claims', 'jobs.invoice', 'jobs.approvedQuotation'])
            ->whereRaw('UPPER(reference_number) = ?', [$raw])
            ->first();

        $tickets = collect();
        $customer = null;
        $referenceNumber = $raw;

        if ($order !== null) {
            $customer = $order->customer;
            $referenceNumber = $order->reference_number;
            $tickets = $order->jobs;
        } else {
            $ticket = RepairTicket::query()
                ->with(['customer', 'repairOrder.jobs.device', 'repairOrder.jobs.warranty.claims', 'repairOrder.jobs.invoice', 'repairOrder.jobs.approvedQuotation', 'device', 'warranty.claims', 'invoice', 'approvedQuotation'])
                ->whereRaw('UPPER(ticket_number) = ?', [$raw])
                ->first();

            if ($ticket === null) {
                return response()->json([
                    'found' => false,
                    'message' => "No repair record found for reference {$raw}.",
                ], 404)->header('Cache-Control', 'private, no-store');
            }

            if ($ticket->repairOrder !== null) {
                $order = $ticket->repairOrder;
                $customer = $order->customer ?? $ticket->customer;
                $referenceNumber = $order->reference_number;
                $tickets = $order->jobs;
            } else {
                $customer = $ticket->customer;
                $referenceNumber = $ticket->ticket_number;
                $tickets = collect([$ticket]);
            }
        }

        $devicesPayload = [];
        foreach ($tickets as $job) {
            $isReleased = $job->status === RepairTicket::STATUS_RELEASED && $job->released_at !== null;
            $warranty = $job->warranty;

            if ($isReleased && $warranty === null) {
                $warranty = $this->warrantyService->createForReleasedTicket($job);
                $warranty->load('claims');
            }

            $activeClaim = $warranty?->claims
                ->first(static fn (WarrantyClaim $c): bool => ! $c->isClosed());

            $repairSummary = $job->approvedQuotation?->recommended_repair
                ?: ($job->work_performed ?: ($job->completion_summary ?: $job->problem_description));

            $originalCost = (float) ($job->invoice?->total_due ?? $job->approved_amount ?? 0);

            $devicesPayload[] = [
                'ticket_id' => $job->id,
                'ticket_number' => $job->ticket_number,
                'device_label' => $job->deviceSummaryLabel(),
                'device_type' => $job->device?->type ?? 'Device',
                'repair_summary' => $repairSummary,
                'original_cost' => $originalCost,
                'original_cost_formatted' => '₱'.number_format($originalCost, 2),
                'status' => $job->status,
                'is_released' => $isReleased,
                'warranty_id' => $warranty?->id,
                'parts_covered' => $warranty?->parts_covered ?? 'Repair labor and service',
                'duration_days' => $warranty?->durationDays(),
                'released_on' => $warranty?->starts_at?->format('M j, Y') ?? $job->released_at?->format('M j, Y'),
                'expires_on' => $warranty?->expires_at?->format('M j, Y'),
                'warranty_status' => $warranty?->statusLabel() ?? 'Not Covered',
                'is_active' => $warranty?->isActive() ?? false,
                'days_remaining' => $warranty ? $warranty->daysRemaining() : null,
                'remaining_label' => $warranty?->remainingDaysLabel() ?? 'Not released',
                'has_active_claim' => $activeClaim !== null,
                'active_claim_number' => $activeClaim?->claim_number,
                'active_claim_url' => $activeClaim ? route('warranty.claims.show', $activeClaim) : null,
            ];
        }

        return response()->json([
            'found' => true,
            'reference_number' => $referenceNumber,
            'customer' => [
                'name' => $customer?->name ?? 'Customer',
                'mobile' => $customer?->mobile ?? '',
                'email' => $customer?->email ?? '',
            ],
            'registered_devices' => count($devicesPayload),
            'devices' => $devicesPayload,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function storeClaim(Request $request): RedirectResponse
    {
        Gate::authorize('create', Warranty::class);

        $validated = $request->validate([
            'warranty_id' => ['required', 'integer', 'exists:warranties,id'],
            'issue_description' => ['required', 'string', 'max:2000'],
            'physical_condition' => ['nullable', 'string', 'max:1000'],
            'received_accessories' => ['nullable', 'string', 'max:255'],
        ], [
            'warranty_id.required' => 'Search a repair reference and select a released device.',
            'issue_description.required' => 'Describe the customer complaint.',
        ]);

        $warranty = Warranty::query()->findOrFail($validated['warranty_id']);
        $claim = $this->warrantyService->registerClaim($warranty, $validated, $request->user());

        $message = $claim->status === WarrantyClaim::STATUS_PENDING_MANAGER_APPROVAL
            ? "Warranty claim {$claim->claim_number} registered as an expired warranty exception and forwarded to the Shop Manager."
            : "Warranty claim {$claim->claim_number} registered and forwarded to the Technician warranty queue.";

        return redirect()
            ->route('warranty.claims.show', $claim)
            ->with('status_message', $message);
    }

    public function show(Request $request, WarrantyClaim $claim): View
    {
        Gate::authorize('viewAny', Warranty::class);

        $claim->load([
            'warranty',
            'repairTicket.repairOrder',
            'repairTicket.device',
            'repairTicket.approvedQuotation',
            'repairTicket.invoice',
            'repairTicket.technician',
            'device',
            'customer',
            'submittedBy',
            'assignedTechnician',
            'inspectedBy',
            'managerDecidedBy',
            'qcCheckedBy',
            'releasedBy',
            'convertedRepairOrder',
            'convertedRepairTicket',
            'partsUsed.part',
            'partsUsed.usedBy',
            'logs',
        ]);

        $user = $request->user();
        $canInspect = $user->can('inspect', Warranty::class);
        $canManagerReview = $user->can('managerReview', Warranty::class);
        $canRelease = $user->can('release', Warranty::class);

        $availableParts = $canInspect
            ? Part::query()
                ->where('stock_quantity', '>', 0)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'category', 'compatible_model', 'stock_quantity'])
            : collect();

        return view('staff.warranty-show', [
            'claim' => $claim,
            'canInspect' => $canInspect,
            'canManagerReview' => $canManagerReview,
            'canRelease' => $canRelease,
            'availableParts' => $availableParts,
            'partOperationKey' => (string) Str::uuid(),
        ]);
    }

    public function startInspection(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('inspect', Warranty::class);

        $this->warrantyService->startInspection($claim, $request->user());

        return redirect()
            ->route('warranty.claims.show', $claim)
            ->with('status_message', "Technical inspection started for {$claim->claim_number}.");
    }

    public function submitInspection(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('inspect', Warranty::class);

        $validated = $request->validate([
            'begin_repair' => ['nullable', 'boolean'],
            'inspection_findings' => ['required', 'string', 'max:3000'],
            'eligibility_decision' => ['required', 'string', 'in:'.implode(',', WarrantyClaim::ELIGIBILITY_OPTIONS)],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->warrantyService->submitInspection($claim, $validated, $request->user());

        $msg = match ($updated->status) {
            WarrantyClaim::STATUS_IN_PROGRESS => "Inspection saved and warranty repair started for {$updated->claim_number}.",
            WarrantyClaim::STATUS_APPROVED => "Warranty repair approved for {$updated->claim_number}. You may begin covered repair work.",
            WarrantyClaim::STATUS_REJECTED => "Warranty claim {$updated->claim_number} marked Not Covered and queued for Counter return or paid quotation.",
            default => "Warranty claim {$updated->claim_number} forwarded to Shop Manager for review.",
        };

        return redirect()
            ->route('warranty.claims.show', $updated)
            ->with('status_message', $msg);
    }

    public function managerDecision(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('managerReview', Warranty::class);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'manager_notes' => ['nullable', 'string', 'max:2000'],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->warrantyService->recordManagerDecision($claim, $validated, $request->user());

        $msg = $validated['decision'] === 'approved'
            ? "Manager approval recorded for {$updated->claim_number}. Claim is now {$updated->status}."
            : "Warranty claim {$updated->claim_number} rejected and queued for Counter return.";

        return redirect()
            ->route('warranty.claims.show', $updated)
            ->with('status_message', $msg);
    }

    public function startRepair(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('inspect', Warranty::class);

        $this->warrantyService->startRepair($claim, $request->user());

        return redirect()
            ->route('warranty.claims.show', $claim)
            ->with('status_message', "Warranty repair is now In Progress for {$claim->claim_number}.");
    }

    public function attachPart(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('inspect', Warranty::class);

        $validated = $request->validate([
            'part_id' => ['required', 'integer', 'exists:parts,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'operation_key' => ['nullable', 'uuid'],
        ]);

        $part = Part::query()->findOrFail($validated['part_id']);
        $opKey = isset($validated['operation_key'])
            ? Uuid::uuid5(Uuid::NAMESPACE_URL, "warranty-stock/{$claim->id}/{$request->user()->id}/{$validated['operation_key']}")->toString()
            : null;

        $this->warrantyService->attachPart(
            claim: $claim,
            part: $part,
            quantity: (int) ($validated['quantity'] ?? 1),
            actor: $request->user(),
            operationKey: $opKey,
        );

        return redirect()
            ->route('warranty.claims.show', $claim)
            ->with('status_message', "Consumed {$part->name} for warranty repair {$claim->claim_number} (₱0.00 customer charge).");
    }

    public function removePart(Request $request, WarrantyClaim $claim, WarrantyClaimPart $claimPart): RedirectResponse
    {
        Gate::authorize('inspect', Warranty::class);

        if ($claimPart->warranty_claim_id !== $claim->id) {
            abort(404);
        }

        $this->warrantyService->removePart($claim, $claimPart, $request->user(), trim((string) $request->input('reason', '')) ?: null);

        return redirect()
            ->route('warranty.claims.show', $claim)
            ->with('status_message', 'Unused warranty part returned to inventory.');
    }

    public function submitQualityCheck(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('inspect', Warranty::class);

        $validated = $request->validate([
            'work_performed' => ['required', 'string', 'max:3000'],
            'qc_passed' => ['required', 'boolean'],
            'qc_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $this->warrantyService->submitQualityCheck($claim, [
            'work_performed' => $validated['work_performed'],
            'qc_passed' => $request->boolean('qc_passed'),
            'qc_notes' => $validated['qc_notes'] ?? null,
        ], $request->user());

        $msg = $updated->status === WarrantyClaim::STATUS_READY_FOR_PICKUP
            ? "Quality checking passed! {$updated->claim_number} is now in the Cashier's Ready for Pickup queue."
            : "Quality checking failed for {$updated->claim_number}. Claim remains In Progress for rework.";

        return redirect()
            ->route('warranty.claims.show', $updated)
            ->with('status_message', $msg);
    }

    public function releaseAndClose(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('release', Warranty::class);

        $validated = $request->validate([
            'released_to_name' => ['nullable', 'string', 'max:255'],
            'identity_verified' => ['accepted'],
            'accessories_returned' => ['accepted'],
            'customer_acknowledged' => ['accepted'],
            'release_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'identity_verified.accepted' => 'Confirm customer identity before releasing.',
            'accessories_returned.accepted' => 'Confirm the device is inspected and returned to the customer.',
            'customer_acknowledged.accepted' => 'Confirm customer receipt acknowledgment.',
        ]);

        $updated = $this->warrantyService->releaseAndClose($claim, [
            'released_to_name' => $validated['released_to_name'] ?? null,
            'identity_verified' => $request->boolean('identity_verified'),
            'accessories_returned' => $request->boolean('accessories_returned'),
            'customer_acknowledged' => $request->boolean('customer_acknowledged'),
            'release_notes' => $validated['release_notes'] ?? null,
        ], $request->user());

        return redirect()
            ->route('warranty.claims.show', $updated)
            ->with('status_message', "Device released to {$updated->released_to_name} and warranty claim {$updated->claim_number} closed.");
    }

    public function convertToPaidRepair(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        Gate::authorize('release', Warranty::class);

        $validated = $request->validate([
            'customer_approved_paid_repair' => ['accepted'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'customer_approved_paid_repair.accepted' => 'Confirm the customer agreed to proceed with a new paid repair quotation.',
        ]);

        $order = $this->warrantyService->convertRejectedToPaidOrder($claim, $request->user(), $validated['notes'] ?? null);

        return redirect()
            ->route('warranty.claims.show', $claim->fresh())
            ->with('status_message', "Created new paid repair order {$order->reference_number} for diagnosis & quotation, and closed rejected claim {$claim->claim_number}.");
    }

    public function toggleClaim(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        $claim->loadMissing('warranty');
        Gate::authorize('update', $claim->warranty);

        $updated = $this->warrantyService->toggleClaimStatus($claim, $request->user());

        return redirect()
            ->route('warranty.index')
            ->with('status_message', "Claim {$updated->claim_number} marked {$updated->status}.");
    }
}
