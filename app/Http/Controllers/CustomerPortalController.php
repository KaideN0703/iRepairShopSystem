<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Inquiry;
use App\Models\RepairQuotation;
use App\Models\RepairTicket;
use App\Models\SystemNotification;
use App\Services\AuditService;
use App\Services\CustomerPortalService;
use App\Services\InquiryService;
use App\Services\RepairOrderService;
use App\Services\RepairTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class CustomerPortalController extends Controller
{
    public function __construct(
        public CustomerPortalService $customerPortalService,
        public RepairTicketService $repairTicketService,
        public AuditService $auditService,
        public InquiryService $inquiryService,
        public RepairOrderService $repairOrderService,
    ) {}

    public function show(Request $request): View|JsonResponse|RedirectResponse
    {
        $ref = $this->customerPortalService->normalizeReference((string) $request->query('ref', ''));
        $tab = (string) $request->query('tab', 'progress');
        if (! in_array($tab, ['progress', 'photos', 'messages'], true)) {
            $tab = 'progress';
        }

        $isInquiry = str_starts_with($ref, 'INQ-');

        $order = null;
        $summary = null;
        $ticket = null;
        if ($ref !== '' && ! $isInquiry && ! $request->expectsJson()) {
            $anchor = $this->customerPortalService->verifiedTicket($request, $ref);
            if ($anchor !== null) {
                $order = $anchor->repairOrder;
                $jobId = $request->query('device');
                if ($jobId !== null) {
                    abort_unless(is_string($jobId) && ctype_digit($jobId), 404);
                    $ticket = $this->customerPortalService->verifiedTicket($request, $ref, (int) $jobId);
                    abort_if($ticket === null, 404);
                } else {
                    $ticket = $anchor;
                }

                if ($order !== null) {
                    $order->load(['jobs.device', 'jobs.invoice', 'jobs.latestQuotation', 'jobs.ticketDevices']);
                    $summary = $this->repairOrderService->summary($order);
                }

                $ticket->loadMissing([
                    'customer', 'device', 'ticketDevices.device', 'technician', 'diagnosedBy', 'photos', 'messages',
                    'invoice', 'latestQuotation', 'approvedQuotation', 'review.images', 'logs',
                ]);
            }
        }

        if ($request->expectsJson()) {
            return $ref === ''
                ? response()->json(['found' => false, 'message' => 'Enter a repair or inquiry reference number.'], 422)
                : response()->json(['found' => true, 'redirect_url' => route('portal.track', ['ref' => $ref], false)]);
        }

        return view('portal.track', [
            'ref' => $ref,
            'tab' => $tab,
            'tried' => $ref !== '',
            'ticket' => $ticket,
            'order' => $order,
            'orderSummary' => $summary,
            'isInquiry' => $isInquiry,
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'digits:4'],
        ]);

        $reference = $this->customerPortalService->normalizeReference($validated['ref']);
        $key = 'repair-verification:'.hash('sha256', $reference);
        $ticket = null;
        if (! RateLimiter::tooManyAttempts($key, 8)) {
            RateLimiter::hit($key, 600);
            $ticket = $this->customerPortalService->findReference($reference);
        }

        $phone = preg_replace('/\D/', '', (string) $ticket?->customer?->mobile);
        if ($ticket === null || $phone === '09170001234' || ! hash_equals(substr($phone, -4), (string) $validated['phone'])) {
            return redirect()->route('portal.track', ['ref' => $reference])
                ->withErrors(['phone' => 'We could not verify this repair. Check the reference and the last four digits, or try again in a few minutes.']);
        }

        RateLimiter::clear($key);
        $this->customerPortalService->grantAccess($request, $ticket);

        return redirect()->route('portal.track', ['ref' => $reference]);
    }

    public function sendMessage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'device' => ['nullable', 'integer', 'min:1'],
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'max:5120'],
        ]);

        $ticket = $this->customerPortalService->verifiedTicket($request, $validated['ref'], isset($validated['device']) ? (int) $validated['device'] : null);
        if (! $ticket) {
            return redirect()
                ->route('portal.track', ['ref' => $validated['ref']])
                ->with('portal_error', 'Could not verify repair ticket.');
        }

        $body = trim((string) ($validated['body'] ?? ''));
        $attachment = $request->file('attachment');

        if ($body === '' && $attachment === null) {
            return redirect()
                ->route('portal.track', [
                    'ref' => $ticket->trackingReference(),
                    'device' => $ticket->repair_order_id ? $ticket->id : null,
                    'tab' => 'messages',
                ])
                ->with('portal_empty_msg', true);
        }

        $this->customerPortalService->sendCustomerMessage($ticket, $body, $attachment);

        return redirect()
            ->route('portal.track', [
                'ref' => $ticket->trackingReference(),
                    'device' => $ticket->repair_order_id ? $ticket->id : null,
                'tab' => 'messages',
            ])
            ->with('portal_sent', true);
    }

    public function decideQuotation(Request $request, RepairQuotation $quotation): RedirectResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'decision' => ['required', 'in:Approved,Declined'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ticket = $this->customerPortalService->verifiedTicket($request, $validated['ref'], $quotation->repair_ticket_id);
        if (! $ticket || $quotation->repair_ticket_id !== $ticket->id) {
            return redirect()
                ->route('portal.track', ['ref' => $validated['ref']])
                ->with('portal_error', 'Could not verify repair ticket or estimate.');
        }

        $updated = $this->repairTicketService->recordQuotationDecision(
            ticket: $ticket,
            quotation: $quotation,
            decision: $validated['decision'],
            notes: $validated['decision_notes'] ?? null,
            actor: null,
            decisionMethod: 'Customer Portal',
        );

        $msg = $updated->isApproved()
            ? "Thank you! You approved Estimate v{$updated->version}. Our manager will assign a repair technician shortly."
            : "You declined Estimate v{$updated->version}. No repair work will be charged.";

        return redirect()
            ->route('portal.track', [
                'ref' => $ticket->trackingReference(),
                    'device' => $ticket->repair_order_id ? $ticket->id : null,
                'tab' => 'progress',
            ])
            ->with('portal_decision_message', $msg);
    }

    public function submitInquiry(Request $request): RedirectResponse|JsonResponse
    {
        $request->merge([
            'mobile' => $request->input('mobile', $request->input('phone')),
            'brand_model' => $request->input('brand_model', $request->input('device_model')),
            'problem_description' => $request->input('problem_description', $request->input('concern')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/\d{4}/', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'device_type' => ['required', 'string', 'in:Phone,Smartphone,Tablet,Tablet / iPad,Laptop,Other'],
            'brand_model' => ['required', 'string', 'max:255'],
            'problem_description' => ['required', 'string', 'max:2000'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $normalizedType = match ($validated['device_type']) {
            'Smartphone' => 'Phone',
            'Tablet / iPad' => 'Tablet',
            default => $validated['device_type'],
        };

        $ticket = DB::transaction(function () use ($validated, $normalizedType): RepairTicket {
            $mobile = trim($validated['mobile']);
            $normalizedDigits = preg_replace('/\D+/', '', $mobile) ?? '';
            $email = trim((string) ($validated['email'] ?? '')) ?: null;

            $customer = null;
            if ($email !== null) {
                $customer = Customer::query()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
            }
            if ($customer === null && strlen($normalizedDigits) >= 7) {
                $customer = Customer::query()->get()->first(
                    static fn (Customer $c): bool => (preg_replace('/\D+/', '', $c->mobile) ?? '') === $normalizedDigits
                );
            }
            if ($customer === null) {
                $customer = Customer::query()->create([
                    'name' => trim($validated['name']),
                    'mobile' => $mobile,
                    'email' => $email,
                ]);
            }

            $device = Device::query()->create([
                'customer_id' => $customer->id,
                'type' => $normalizedType,
                'brand_model' => trim($validated['brand_model']),
            ]);

            $ticketNumber = $this->repairTicketService->previewNextTicketNumbers(1)[0];

            $ticket = RepairTicket::query()->create([
                'ticket_number' => $ticketNumber,
                'customer_id' => $customer->id,
                'device_id' => $device->id,
                'problem_description' => trim($validated['problem_description']),
                'quotation_status' => 'Pending',
                'status' => RepairTicket::STATUS_RECEIVED,
                'due_date' => now()->addDays(3)->toDateString(),
            ]);

            $extraMessage = trim((string) ($validated['message'] ?? ''));
            if ($extraMessage !== '') {
                $this->customerPortalService->sendCustomerMessage($ticket, $extraMessage);
            }

            $this->auditService->logTicketEvent(
                ticket: $ticket,
                eventText: 'Customer submitted repair inquiry online.',
                user: null,
            );

            SystemNotification::query()->create([
                'type' => 'Customer Inquiry',
                'channel' => 'Portal',
                'message' => "New customer repair inquiry {$ticket->ticket_number} ({$device->brand_model}) from {$customer->name}.",
                'repair_ticket_id' => $ticket->id,
                'is_read' => false,
            ]);

            return $ticket;
        });

        $trackingUrl = route('portal.track', [
            'ref' => $ticket->ticket_number,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ticket_number' => $ticket->ticket_number,
                'tracking_url' => $trackingUrl,
                'message' => "Inquiry submitted! Your reference number is {$ticket->ticket_number}.",
            ], 201);
        }

        return redirect($trackingUrl)
            ->with('portal_decision_message', "Inquiry submitted! Your reference number is {$ticket->ticket_number}. Bring your device to our counter for diagnosis.");
    }
}
