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
use App\Services\RepairTicketService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerPortalController extends Controller
{
    public function __construct(
        public CustomerPortalService $customerPortalService,
        public RepairTicketService $repairTicketService,
        public AuditService $auditService,
        public InquiryService $inquiryService,
    ) {}

    public function show(Request $request): View|JsonResponse|RedirectResponse
    {
        $rawRef = (string) $request->query('ref', '');
        $ref = trim((string) preg_replace('/[\s\x{200B}-\x{200D}\x{FEFF}]+/u', '', $rawRef));
        $tab = (string) $request->query('tab', 'progress');
        if (! in_array($tab, ['progress', 'photos', 'messages'], true)) {
            $tab = 'progress';
        }

        $tried = $request->has('ref');
        $ticket = null;
        $inquiryRedirectUrl = null;

        if ($ref !== '') {
            $ticket = $this->customerPortalService->lookupTicket($ref);

            if (! $ticket) {
                $inquiry = Inquiry::query()
                    ->with('convertedRepair')
                    ->whereRaw('UPPER(reference_number) = ?', [strtoupper($ref)])
                    ->first();

                if ($inquiry !== null) {
                    if ($inquiry->convertedRepair !== null) {
                        $inquiryRedirectUrl = route('portal.track', ['ref' => $inquiry->convertedRepair->ticket_number], false);
                    } else {
                        $fullConversationUrl = $this->inquiryService->conversationUrlFor($inquiry);
                        $inquiryRedirectUrl = (string) (parse_url($fullConversationUrl, PHP_URL_PATH) ?: $fullConversationUrl);
                    }
                }
            }
        }

        if ($request->expectsJson()) {
            if ($inquiryRedirectUrl !== null) {
                return response()->json([
                    'found' => true,
                    'redirect_url' => $inquiryRedirectUrl,
                ]);
            }

            if (! $ticket) {
                return response()->json([
                    'found' => false,
                    'message' => 'We could not find a repair or inquiry with that reference number. Please check your reference number and try again.',
                ], 404);
            }

            return response()->json([
                'found' => true,
                'redirect_url' => route('portal.track', ['ref' => $ticket->ticket_number], false),
            ]);
        }

        if ($inquiryRedirectUrl !== null) {
            return redirect()->to($inquiryRedirectUrl);
        }

        if ($tried && ! $ticket && $request->query('from') === 'home') {
            return redirect(route('home').'#track-repair')
                ->with('track_error', 'We could not find a repair or inquiry with that reference number. Please check your reference number and try again.')
                ->with('track_ref', $ref);
        }

        return view('portal.track', [
            'ref' => $ref,
            'tab' => $tab,
            'tried' => $tried,
            'ticket' => $ticket,
        ]);
    }

    public function sendMessage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'max:5120'],
        ]);

        $ticket = $this->customerPortalService->lookupTicket($validated['ref']);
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
                    'ref' => $ticket->ticket_number,
                    'tab' => 'messages',
                ])
                ->with('portal_empty_msg', true);
        }

        $this->customerPortalService->sendCustomerMessage($ticket, $body, $attachment);

        return redirect()
            ->route('portal.track', [
                'ref' => $ticket->ticket_number,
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

        $ticket = $this->customerPortalService->lookupTicket($validated['ref']);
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
                'ref' => $ticket->ticket_number,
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
