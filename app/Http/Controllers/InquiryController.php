<?php

namespace App\Http\Controllers;

use App\Models\Inquiry;
use App\Models\InquiryMessageAttachment;
use App\Models\InquiryStatusHistory;
use App\Models\RepairTicket;
use App\Services\EmailService;
use App\Services\InquiryService;
use App\Services\PhilippineAddressService;
use App\Services\RepairTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InquiryController extends Controller
{
    public function __construct(
        public InquiryService $inquiryService,
        public RepairTicketService $repairTicketService,
        public EmailService $emailService,
        public PhilippineAddressService $addressService,
    ) {}

    /**
     * Public: submit a new customer repair inquiry (never creates a RepairTicket).
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->merge([
            'phone' => $request->input('phone', $request->input('mobile')),
            'problem_description' => $request->input(
                'problem_description',
                $request->input('other_issue', $request->input('concern'))
            ),
        ]);

        // Support legacy single brand_model field if submitted by older clients
        if (! $request->filled('device_brand') && $request->filled('brand_model')) {
            $parts = preg_split('/\s+/', trim((string) $request->input('brand_model')), 2) ?: [];
            $request->merge([
                'device_brand' => $parts[0] ?? 'Device',
                'device_model' => $parts[1] ?? ($parts[0] ?? 'Model'),
            ]);
        }

        if (! $request->filled('issue_category')) {
            $request->merge(['issue_category' => 'Other Concern']);
        }

        $isOtherConcern = trim((string) $request->input('issue_category')) === 'Other Concern';

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]{7,25}$/', 'max:40'],
            'device_type' => ['nullable', 'string', 'in:Phone,Smartphone,Tablet,Tablet / iPad,Laptop,Other'],
            'device_brand' => ['required', 'string', 'max:100'],
            'device_model' => ['required', 'string', 'max:150'],
            'issue_category' => ['required', 'string', 'max:120'],
            'other_issue' => ['nullable', 'string', 'max:2000'],
            'problem_description' => $isOtherConcern
                ? ['required', 'string', 'min:3', 'max:2000']
                : ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'problem_description.required' => 'Please specify your concern when selecting Other Concern.',
            'problem_description.min' => 'Please enter at least 3 characters describing your concern.',
        ]);

        $description = trim((string) ($validated['problem_description'] ?? ''));
        if ($description === '') {
            $description = trim((string) $validated['issue_category']);
        }
        $validated['problem_description'] = $description;

        $normalizedType = match ($validated['device_type'] ?? 'Phone') {
            'Smartphone' => 'Phone',
            'Tablet / iPad' => 'Tablet',
            default => $validated['device_type'] ?? 'Phone',
        };
        $validated['device_type'] = $normalizedType;

        $result = $this->inquiryService->createInquiry(
            $validated,
            $request->file('attachment')
        );

        $inquiry = $result['inquiry'];
        $conversationUrl = $result['conversation_url'];

        if ($request->expectsJson()) {
            return response()->json([
                'reference_number' => $inquiry->reference_number,
                'conversation_url' => $conversationUrl,
                'status' => $inquiry->status,
                'message' => "Your inquiry has been successfully submitted! Reference Number: {$inquiry->reference_number}. Our staff will review your inquiry and respond as soon as possible. You will receive an email notification when we reply.",
            ], 201);
        }

        return redirect($conversationUrl)
            ->with('inquiry_submitted', "Your inquiry has been successfully submitted! Reference Number: {$inquiry->reference_number}.");
    }

    /**
     * Public: Redirect inquiry tracking directly to the unified customer portal.
     */
    public function trackForm(Request $request): RedirectResponse
    {
        $ref = trim((string) $request->query('ref', ''));

        $request->session()->reflash();

        return redirect()->route('portal.track', $ref !== '' ? ['ref' => $ref] : []);
    }

    /**
     * Public: Request OTP for Track My Inquiry without enumerating records.
     */
    public function requestOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $this->inquiryService->requestOtp(
            $validated['reference_number'],
            $validated['email']
        );

        return redirect()
            ->route('inquiry.track', [
                'ref' => strtoupper(trim($validated['reference_number'])),
            ])
            ->with(['otp_sent' => true, 'inquiry_verification_email' => trim($validated['email'])]);
    }

    /**
     * Public: Verify OTP and redirect to secure conversation link.
     */
    public function verifyOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
            'otp' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $newToken = $this->inquiryService->verifyOtp(
            $validated['reference_number'],
            $validated['email'],
            $validated['otp']
        );

        if ($newToken === null) {
            return redirect()
                ->route('inquiry.track', [
                    'ref' => strtoupper(trim($validated['reference_number'])),
                ])
                ->with(['otp_sent' => true, 'inquiry_verification_email' => trim($validated['email'])])
                ->withErrors(['otp' => 'Invalid or expired verification code. Please check your email and try again.']);
        }

        return redirect()->route('inquiry.conversation', ['token' => $newToken]);
    }

    /**
     * Public: Secure customer conversation page (Method A token).
     */
    public function customerConversation(string $token): View
    {
        $inquiry = $this->inquiryService->findByToken($token);
        abort_if($inquiry === null, 404);

        $inquiry->load(['messages.attachments', 'convertedRepair']);
        $this->inquiryService->markCustomerRead($inquiry);

        return view('portal.inquiry-conversation', [
            'inquiry' => $inquiry,
            'token' => $token,
        ]);
    }

    /**
     * Public: Customer sends a follow-up message or attachment.
     */
    public function customerReply(Request $request, string $token): RedirectResponse|JsonResponse
    {
        $inquiry = $this->inquiryService->findByToken($token);
        abort_if($inquiry === null, 404);

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $body = trim((string) ($validated['message'] ?? ''));
        $file = $request->file('attachment');

        if ($body === '' && $file === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please write a message or attach a photo before sending.'], 422);
            }

            return back()->withErrors(['message' => 'Please write a message or attach a photo before sending.']);
        }

        $msg = $this->inquiryService->addCustomerMessage($inquiry, $body, $file);
        Cache::forget($this->typingCacheKey($inquiry->id, 'customer'));

        if ($request->expectsJson()) {
            return response()->json([
                'message_id' => $msg->id,
                'status' => $inquiry->fresh()->status,
            ], 201);
        }

        return redirect()
            ->route('inquiry.conversation', ['token' => $token])
            ->with('inquiry_reply_sent', 'Your message has been sent to iRepairShop Staff.');
    }

    /**
     * Public: Poll new messages for customer conversation.
     */
    public function customerPoll(Request $request, string $token): JsonResponse
    {
        $inquiry = $this->inquiryService->findByToken($token);
        abort_if($inquiry === null, 404);

        $afterId = max(0, (int) $request->query('after', 0));
        $messages = $inquiry->messages()
            ->with('attachments')
            ->where('id', '>', $afterId)
            ->get()
            ->map(function ($msg) use ($token): array {
                return [
                    'id' => $msg->id,
                    'sender_type' => $msg->sender_type,
                    'sender_name' => $msg->sender_type === 'staff' ? 'iRepairShop Staff' : $msg->sender_name,
                    'message' => $msg->message,
                    'timestamp' => $msg->created_at?->format('M j, Y g:i A') ?? '',
                    'attachments' => $msg->attachments->map(static fn ($att): array => [
                        'id' => $att->id,
                        'name' => $att->original_filename,
                        'url' => route('inquiry.conversation.attachment', ['token' => $token, 'attachment' => $att->id]),
                    ])->all(),
                ];
            })->values();

        if ($messages->contains('sender_type', 'staff')) {
            $this->inquiryService->markCustomerRead($inquiry);
        }

        $staffTyping = Cache::get($this->typingCacheKey($inquiry->id, 'staff'));

        return response()->json([
            'status' => $inquiry->status,
            'messages' => $messages,
            'typing' => is_array($staffTyping),
            'typing_name' => is_array($staffTyping) ? 'iRepairShop Staff' : null,
        ]);
    }

    /**
     * Public: Broadcast customer typing indicator state for a short TTL.
     */
    public function customerTyping(Request $request, string $token): JsonResponse
    {
        $inquiry = $this->inquiryService->findByToken($token);
        abort_if($inquiry === null, 404);

        $cacheKey = $this->typingCacheKey($inquiry->id, 'customer');

        if ($request->boolean('typing', true)) {
            Cache::put($cacheKey, [
                'name' => $inquiry->customer_name,
            ], now()->addSeconds(6));
        } else {
            Cache::forget($cacheKey);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Public: Serve private attachment only for matching inquiry token.
     */
    public function customerAttachment(string $token, InquiryMessageAttachment $attachment): StreamedResponse
    {
        $inquiry = $this->inquiryService->findByToken($token);
        abort_if($inquiry === null, 404);

        $attachment->loadMissing('inquiryMessage');
        abort_if($attachment->inquiryMessage?->inquiry_id !== $inquiry->id, 404);
        abort_unless($this->inquiryService->attachmentExists($attachment->storage_path), 404);

        return Storage::disk('local')->response($attachment->storage_path, $attachment->original_filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Staff: Three-panel Inquiry Inbox & Messaging Workspace.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);

        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', ''));
        $selectedId = (int) $request->query('inquiry', 0);

        $allInquiries = Inquiry::query()
            ->with(['messages.attachments', 'readStates', 'convertedRepair', 'customer.addresses'])
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->get();

        $counts = [
            'all' => $allInquiries->count(),
            Inquiry::STATUS_NEW => $allInquiries->where('status', Inquiry::STATUS_NEW)->count(),
            Inquiry::STATUS_WAITING_FOR_CUSTOMER => $allInquiries->where('status', Inquiry::STATUS_WAITING_FOR_CUSTOMER)->count(),
            Inquiry::STATUS_WAITING_FOR_STAFF => $allInquiries->where('status', Inquiry::STATUS_WAITING_FOR_STAFF)->count(),
            Inquiry::STATUS_CONVERTED_TO_REPAIR => $allInquiries->where('status', Inquiry::STATUS_CONVERTED_TO_REPAIR)->count(),
            Inquiry::STATUS_CLOSED => $allInquiries->where('status', Inquiry::STATUS_CLOSED)->count(),
        ];

        $filtered = $allInquiries;
        if ($statusFilter !== '' && in_array($statusFilter, Inquiry::STATUSES, true)) {
            $filtered = $filtered->where('status', $statusFilter)->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filtered = $filtered->filter(static function (Inquiry $inq) use ($needle): bool {
                $hay = mb_strtolower(
                    $inq->reference_number.' '.$inq->customer_name.' '.$inq->customer_email.' '.$inq->device_brand.' '.$inq->device_model.' '.$inq->issue_category
                );

                return str_contains($hay, $needle);
            })->values();
        }

        $activeInquiry = $selectedId > 0
            ? $allInquiries->firstWhere('id', $selectedId)
            : $filtered->first();

        if ($activeInquiry) {
            $activeInquiry->load([
                'statusHistories.changedByUser',
                'customer.region',
                'customer.province',
                'customer.cityMunicipality',
                'customer.barangay',
            ]);
            $this->inquiryService->markStaffRead($activeInquiry, $user);
        }

        return view('staff.inquiries', [
            'inquiries' => $filtered,
            'activeInquiry' => $activeInquiry,
            'counts' => $counts,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'statuses' => Inquiry::STATUSES,
        ]);
    }

    /**
     * Staff: Poll active inquiry for new customer/staff messages.
     */
    public function staffPoll(Request $request, Inquiry $inquiry): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);

        $afterId = max(0, (int) $request->query('after', 0));
        $messages = $inquiry->messages()
            ->with('attachments')
            ->where('id', '>', $afterId)
            ->get()
            ->map(static function ($msg) use ($inquiry): array {
                return [
                    'id' => $msg->id,
                    'sender_type' => $msg->sender_type,
                    'sender_name' => $msg->sender_name,
                    'message' => $msg->message,
                    'timestamp' => $msg->created_at?->format('M j, Y g:i A') ?? '',
                    'attachments' => $msg->attachments->map(static fn ($att): array => [
                        'id' => $att->id,
                        'name' => $att->original_filename,
                        'url' => route('inquiries.attachments.show', ['inquiry' => $inquiry->id, 'attachment' => $att->id]),
                    ])->all(),
                ];
            })->values();

        if ($messages->isNotEmpty()) {
            $this->inquiryService->markStaffRead($inquiry, $user);
        }

        $customerTyping = Cache::get($this->typingCacheKey($inquiry->id, 'customer'));
        $staffTyping = Cache::get($this->typingCacheKey($inquiry->id, 'staff'));
        $otherStaffTyping = is_array($staffTyping) && (($staffTyping['user_id'] ?? null) !== $user->id)
            ? $staffTyping
            : null;

        $typingName = null;
        if (is_array($customerTyping)) {
            $typingName = (string) ($customerTyping['name'] ?? $inquiry->customer_name);
        } elseif ($otherStaffTyping !== null) {
            $typingName = (string) ($otherStaffTyping['name'] ?? 'Another staff member');
        }

        return response()->json([
            'status' => $inquiry->status,
            'messages' => $messages,
            'typing' => $typingName !== null,
            'typing_name' => $typingName,
        ]);
    }

    /**
     * Staff: Broadcast staff typing indicator state for a short TTL.
     */
    public function staffTyping(Request $request, Inquiry $inquiry): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);

        $cacheKey = $this->typingCacheKey($inquiry->id, 'staff');

        if ($request->boolean('typing', true)) {
            Cache::put($cacheKey, [
                'user_id' => $user->id,
                'name' => $user->name,
            ], now()->addSeconds(6));
        } else {
            Cache::forget($cacheKey);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Staff: Send a reply to the customer and notify via email.
     */
    public function staffReply(Request $request, Inquiry $inquiry): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $body = trim((string) ($validated['message'] ?? ''));
        $file = $request->file('attachment');

        if ($body === '' && $file === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Enter a reply or attach a photo before sending.'], 422);
            }

            return back()->withErrors(['message' => 'Enter a reply or attach a photo before sending.']);
        }

        $msg = $this->inquiryService->addStaffMessage($inquiry, $user, $body, $file);
        Cache::forget($this->typingCacheKey($inquiry->id, 'staff'));

        if ($request->expectsJson()) {
            return response()->json([
                'message_id' => $msg->id,
                'status' => $inquiry->fresh()->status,
            ], 201);
        }

        return redirect()
            ->route('inquiries.index', ['inquiry' => $inquiry->id])
            ->with('status_message', "Reply sent to {$inquiry->customer_name} and email notification dispatched.");
    }

    /**
     * Staff: Update inquiry status manually (enforcing allowed transitions).
     */
    public function updateStatus(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(Inquiry::STATUSES)],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($inquiry->isConverted()) {
            return back()->withErrors(['status' => 'Converted inquiries cannot change status because they are linked to an official repair ticket.']);
        }

        if (! $inquiry->canTransitionTo($validated['status'])) {
            return back()->withErrors(['status' => "Cannot change status from {$inquiry->status} to {$validated['status']}."]);
        }

        $this->inquiryService->changeStatus($inquiry, $validated['status'], $user, $validated['note'] ?? null);

        return redirect()
            ->route('inquiries.index', ['inquiry' => $inquiry->id])
            ->with('status_message', "Inquiry {$inquiry->reference_number} status updated to {$validated['status']}.");
    }

    /**
     * Staff: Launch existing repair intake workflow prefilled from this inquiry.
     */
    public function convertToRepair(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);
        abort_unless($user->can('create', RepairTicket::class), 403);

        if ($inquiry->isConverted() && $inquiry->converted_repair_id) {
            return redirect()
                ->route('repairs.show', $inquiry->converted_repair_id)
                ->with('status_message', "Inquiry {$inquiry->reference_number} was already converted to this repair ticket.");
        }

        if (! $inquiry->canConvertToRepair()) {
            return redirect()
                ->route('inquiries.index', ['inquiry' => $inquiry->id])
                ->withErrors(['status' => 'Closed inquiries must be reopened before converting to a repair.']);
        }

        return redirect()->route('repairs.create', ['inquiry_id' => $inquiry->id]);
    }

    /**
     * Staff: Directly convert an inquiry into an official repair ticket (supports multi-device & multiple addresses).
     */
    public function convertStore(Request $request, Inquiry $inquiry): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);
        abort_unless($user->can('create', RepairTicket::class), 403);

        if ($inquiry->isConverted() && $inquiry->converted_repair_id) {
            return redirect()
                ->route('repairs.show', $inquiry->converted_repair_id)
                ->with('status_message', "Inquiry {$inquiry->reference_number} was already converted to this repair ticket.");
        }

        if (! $inquiry->canConvertToRepair()) {
            return redirect()
                ->route('inquiries.index', ['inquiry' => $inquiry->id])
                ->withErrors(['status' => 'Closed inquiries must be reopened before converting to a repair.']);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['required', 'string', 'regex:/\d{4}/', 'max:40'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'region_id' => ['nullable', 'integer'],
            'province_id' => ['nullable', 'integer'],
            'city_municipality_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'street_address' => ['nullable', 'string', 'max:255'],
            'municipality_city' => ['nullable', 'string', 'max:180'],
            'barangay' => ['nullable', 'string', 'max:180'],
            'devices' => ['required', 'array', 'min:1', 'max:25'],
            'devices.*.type' => ['required', 'string', 'in:Phone,Tablet,Laptop,Other'],
            'devices.*.brand_model' => ['required', 'string', 'max:255'],
            'devices.*.serial_imei' => ['nullable', 'string', 'max:120'],
            'devices.*.accessories' => ['nullable', 'string', 'max:255'],
            'devices.*.problem_description' => ['required', 'string', 'max:2000'],
            'devices.*.physical_condition' => ['nullable', 'string', 'max:2000'],
        ]);

        $resolvedPsgc = $this->addressService->validateAndResolve($validated);

        $composed = implode(', ', array_filter([
            trim((string) ($validated['barangay'] ?? '')),
            trim((string) ($validated['municipality_city'] ?? '')),
        ], static fn (string $v): bool => $v !== ''));

        $resolvedAddress = $resolvedPsgc['has_structured']
            ? (string) ($resolvedPsgc['formatted_address'] ?? '')
            : ($composed !== ''
                ? $composed
                : trim((string) ($validated['address'] ?? '')));

        if ($resolvedAddress === '') {
            throw ValidationException::withMessages([
                'address' => 'Select the customer\'s region, city/municipality, and barangay.',
            ]);
        }

        $ticket = DB::transaction(function () use ($inquiry, $validated, $resolvedPsgc, $resolvedAddress, $user): RepairTicket {
            $lockedInquiry = Inquiry::query()->lockForUpdate()->findOrFail($inquiry->id);
            if ($lockedInquiry->isConverted()) {
                throw ValidationException::withMessages([
                    'inquiry' => "Inquiry {$lockedInquiry->reference_number} has already been converted.",
                ]);
            }

            $tickets = $this->repairTicketService->registerIntake(
                customerData: [
                    'mode' => $lockedInquiry->customer_id ? 'existing' : 'new',
                    'customer_id' => $lockedInquiry->customer_id,
                    'name' => $validated['name'],
                    'mobile' => $validated['mobile'],
                    'email' => $validated['email'],
                    'address' => $resolvedAddress,
                    'has_structured_address' => $resolvedPsgc['has_structured'],
                    'region_id' => $resolvedPsgc['region_id'],
                    'province_id' => $resolvedPsgc['province_id'],
                    'city_municipality_id' => $resolvedPsgc['city_municipality_id'],
                    'barangay_id' => $resolvedPsgc['barangay_id'],
                    'street_address' => $resolvedPsgc['street_address'],
                    'address_needs_review' => $resolvedPsgc['address_needs_review'],
                ],
                devicesData: $validated['devices'],
                technicianId: null,
                estimateAgreed: false,
                actor: $user,
                notifyIntake: false,
            );

            $firstTicket = $tickets[0];

            if ($lockedInquiry->attachment_path) {
                $this->repairTicketService->attachLocalFileAsPhoto(
                    ticket: $firstTicket,
                    localStoragePath: $lockedInquiry->attachment_path,
                    actor: $user,
                    stage: 'before_front',
                    caption: "Condition photo from inquiry {$lockedInquiry->reference_number}",
                );
            }

            $previousStatus = $lockedInquiry->status;
            $lockedInquiry->update([
                'customer_id' => $firstTicket->customer_id,
                'converted_repair_id' => $firstTicket->id,
                'status' => Inquiry::STATUS_CONVERTED_TO_REPAIR,
                'last_activity_at' => now(),
            ]);

            InquiryStatusHistory::query()->create([
                'inquiry_id' => $lockedInquiry->id,
                'previous_status' => $previousStatus,
                'new_status' => Inquiry::STATUS_CONVERTED_TO_REPAIR,
                'changed_by' => $user->id,
                'note' => "Converted directly to official repair ticket {$firstTicket->ticket_number}.",
            ]);

            return $firstTicket;
        });

        $this->emailService->sendInquiryConverted(
            $inquiry->fresh() ?? $inquiry,
            $ticket,
            $this->inquiryService->conversationUrlFor($inquiry)
        );

        return redirect()
            ->route('repairs.show', $ticket)
            ->with('status_message', "Inquiry {$inquiry->reference_number} converted to repair ticket {$ticket->ticket_number}.");
    }

    /**
     * Staff: Serve private inquiry attachment for authorized staff.
     */
    public function staffAttachment(Request $request, Inquiry $inquiry, InquiryMessageAttachment $attachment): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Inquiries'), 403);

        $attachment->loadMissing('inquiryMessage');
        abort_if($attachment->inquiryMessage?->inquiry_id !== $inquiry->id, 404);
        abort_unless($this->inquiryService->attachmentExists($attachment->storage_path), 404);

        return Storage::disk('local')->response($attachment->storage_path, $attachment->original_filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function typingCacheKey(int $inquiryId, string $role): string
    {
        return "inquiry:{$inquiryId}:typing:{$role}";
    }
}
