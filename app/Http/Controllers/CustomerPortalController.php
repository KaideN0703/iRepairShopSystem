<?php

namespace App\Http\Controllers;

use App\Models\CustomerMessage;
use App\Models\RepairQuotation;
use App\Models\ShopSetting;
use App\Services\AuditService;
use App\Services\CustomerPortalService;
use App\Services\InquiryService;
use App\Services\RepairOrderService;
use App\Services\RepairTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerPortalController extends Controller
{
    public function __construct(
        public CustomerPortalService $customerPortalService,
        public RepairTicketService $repairTicketService,
        public AuditService $auditService,
        public InquiryService $inquiryService,
        public RepairOrderService $repairOrderService,
    ) {}

    public function show(Request $request): Response|JsonResponse
    {
        $ref = $this->customerPortalService->normalizeReference((string) $request->query('ref', ''));
        $tab = (string) $request->query('tab', 'progress');
        if (! in_array($tab, ['progress', 'photos', 'messages'], true)) {
            $tab = 'progress';
        }

        $isInquiry = str_starts_with($ref, 'INQ-');

        $order = null;
        $ticket = null;
        $anchor = null;
        if ($ref !== '' && ! $isInquiry) {
            $anchor = $this->customerPortalService->findReference($ref);
        }

        if ($request->expectsJson()) {
            if ($ref === '') {
                return response()->json(['found' => false, 'message' => 'Enter a repair or inquiry reference number.'], 422);
            }

            if (! $isInquiry && $anchor === null) {
                return response()->json(['found' => false, 'message' => 'We could not find a repair with that reference number. Please check your reference number and try again.'], 404);
            }

            return response()->json(['found' => true, 'redirect_url' => route('portal.track', ['ref' => $ref], false)]);
        }

        $needsVerification = $anchor !== null && ! $this->customerPortalService->canOpenReference($request, $anchor);
        if ($anchor !== null && ! $needsVerification) {
            $order = $anchor->repairOrder;
            $jobId = $request->query('device');
            if ($jobId !== null) {
                abort_unless(is_string($jobId) && ctype_digit($jobId), 404);
                $ticket = $this->customerPortalService->verifiedTicket($request, $ref, (int) $jobId);
                abort_if($ticket === null, 404);
            } else {
                $ticket = $anchor;
            }

            if (! $this->customerPortalService->requiresPhoneVerification($anchor)) {
                $this->customerPortalService->grantAccess($request, $anchor);
            }
            if ($order !== null) {
                $jobs = $order->jobs()->where('customer_id', $order->customer_id)
                    ->with(['device', 'invoice', 'latestQuotation', 'approvedQuotation', 'ticketDevices.device'])
                    ->get();
                $order->setRelation('jobs', $jobs);
            }

            $ticket->loadMissing([
                'customer', 'device', 'ticketDevices.device', 'technician', 'diagnosedBy', 'photos', 'messages',
                'invoice', 'latestQuotation', 'approvedQuotation', 'review.images', 'logs', 'warranty',
            ]);
        }

        $receiptReference = null;
        if ($ticket && $ticket->hasResolvedCustody() && $ticket->invoice?->isPaid()) {
            $receiptReference = $ticket->invoice->invoice_number;
            if ($order && $ticket->invoice->repair_order_payment_id) {
                $receiptReference = $order->payments()->find($ticket->invoice->repair_order_payment_id)?->receiptNumber() ?? $receiptReference;
            }
        }

        return response()->view('portal.track', [
            'ref' => $ref,
            'tab' => $tab,
            'tried' => $ref !== '',
            'ticket' => $ticket,
            'order' => $order,
            'orderStatus' => $order && $order->jobs->count() > 1 ? $this->repairOrderService->summary($order)['status'] : null,
            'isInquiry' => $isInquiry,
            'tracking' => $ticket ? $this->customerPortalService->tracking($ticket) : null,
            'payment' => $ticket ? $this->customerPortalService->paymentSummary($order?->jobs ?? collect([$ticket])) : null,
            'needsVerification' => $needsVerification,
            'receiptReference' => $receiptReference,
            'shopSettings' => ShopSetting::allKeyed(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function verifyAccess(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:30'],
        ]);
        $ticket = $this->customerPortalService->findReference($data['ref']);
        abort_unless($ticket && $this->customerPortalService->requiresPhoneVerification($ticket), 404);

        $destination = to_route('portal.track', ['ref' => $ticket->trackingReference()]);
        if (! $this->customerPortalService->verifyLegacyAccess($request, $ticket, $data['phone'])) {
            return $destination->withErrors(['phone' => 'Enter the same phone number you gave the shop for this repair.']);
        }

        return $destination;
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

    public function messageAttachment(Request $request, CustomerMessage $message): StreamedResponse
    {
        $ticket = $message->repairTicket()->with(['customer', 'repairOrder'])->firstOrFail();
        abort_unless($request->user()?->can('view', $ticket) || $this->customerPortalService->hasAccess($request, $ticket), 403);

        $path = (string) $message->attachment_path;
        $legacy = str_starts_with($path, '/storage/');
        $path = $legacy ? substr($path, strlen('/storage/')) : $path;
        $disk = Storage::disk($legacy ? 'public' : 'local');

        abort_unless(str_starts_with($path, 'portal-attachments/') && $disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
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

        $ticket->refresh();
        $msg = $updated->isApproved()
            ? 'You approved the estimate. '.$ticket->customerStageHint()
            : 'You declined the estimate. '.($ticket->hasApprovedQuotation()
                ? 'Your previously approved estimate remains in effect.'
                : 'You can collect your device at the counter.');

        return redirect()
            ->route('portal.track', [
                'ref' => $ticket->trackingReference(),
                'device' => $ticket->repair_order_id ? $ticket->id : null,
                'tab' => 'progress',
            ])
            ->with('portal_decision_message', $msg);
    }
}
