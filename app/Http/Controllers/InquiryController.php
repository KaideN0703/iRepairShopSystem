<?php

namespace App\Http\Controllers;

use App\Models\Inquiry;
use App\Models\InquiryMessageAttachment;
use App\Models\RepairTicket;
use App\Services\InquiryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InquiryController extends Controller
{
    public function __construct(
        public InquiryService $inquiryService,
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
            'address' => ['nullable', 'string', 'max:500'],
            'device_type' => ['nullable', 'string', 'in:Phone,Smartphone,Tablet,Tablet / iPad,Laptop,Other'],
            'device_brand' => ['required', 'string', 'max:100'],
            'device_model' => ['required', 'string', 'max:150'],
            'issue_category' => ['required', 'string', Rule::in(array_keys(Inquiry::ISSUE_CATEGORIES))],
            'requested_service' => ['nullable', 'string', 'max:120', Rule::exists('services', 'name')->where('is_active', true)],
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
            $description = trim((string) ($validated['requested_service'] ?? '')) ?: trim((string) $validated['issue_category']);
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
                'message' => "Inquiry {$inquiry->reference_number} sent. We'll reply by email.",
            ], 201);
        }

        return redirect($conversationUrl)
            ->with('inquiry_submitted', "Inquiry {$inquiry->reference_number} sent. We'll reply by email.");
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

        $inquiry->load(['messages.attachments', 'convertedRepair.customer', 'convertedRepair.repairOrder']);
        $this->inquiryService->markCustomerRead($inquiry);

        return view('portal.inquiry-conversation', [
            'inquiry' => $inquiry,
            'token' => $token,
            'canShowRepairTracking' => $inquiry->convertedRepair?->customer !== null
                && $inquiry->canShareRepairTrackingWithInquiryContact($inquiry->convertedRepair->customer),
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
            ->with(['messages.attachments', 'readStates', 'convertedRepair.repairOrder', 'customer.addresses'])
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

    public function destroy(Request $request, Inquiry $inquiry): RedirectResponse
    {
        abort_unless($inquiry->canBeDeletedBy($request->user()), 403);

        $this->inquiryService->deleteInquiry($inquiry, $request->user());

        return redirect()
            ->route('inquiries.index')
            ->with('status_message', "Inquiry {$inquiry->reference_number} deleted.");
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
                ->route('repairs.show', $inquiry->convertedRepair)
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
