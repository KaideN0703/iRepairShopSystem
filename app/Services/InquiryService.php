<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Inquiry;
use App\Models\InquiryMessage;
use App\Models\InquiryMessageAttachment;
use App\Models\InquiryReadState;
use App\Models\InquiryStatusHistory;
use App\Models\SystemNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InquiryService
{
    public function __construct(
        public EmailService $emailService,
        public AuditService $auditService,
    ) {}

    public function generateReferenceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "INQ-{$year}-";

        $latest = Inquiry::query()
            ->where('reference_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('reference_number');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/INQ-\d{4}-(\d+)/', $latest, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        while (Inquiry::query()->where('reference_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * @param  array{
     *   name: string,
     *   email: string,
     *   phone: string,
     *   address?: ?string,
     *   device_type?: string,
     *   device_brand: string,
     *   device_model: string,
     *   issue_category: string,
     *   requested_service?: ?string,
     *   problem_description: string
     * }  $data
     * @return array{inquiry: Inquiry, plain_token: string, conversation_url: string}
     */
    public function createInquiry(array $data, ?UploadedFile $attachment = null): array
    {
        $plainToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $plainToken);

        $attachmentPath = $attachment !== null ? $this->storePrivateAttachment($attachment) : null;

        $inquiry = DB::transaction(function () use ($data, $attachment, $attachmentPath, $plainToken, $tokenHash): Inquiry {
            $inquiry = new Inquiry([
                'reference_number' => $this->generateReferenceNumber(),
                'customer_name' => trim($data['name']),
                'customer_email' => trim($data['email']),
                'customer_phone' => trim($data['phone']),
                'customer_address' => $data['address'] ?? null,
                'device_type' => trim((string) ($data['device_type'] ?? 'Phone')) ?: 'Phone',
                'device_brand' => trim($data['device_brand']),
                'device_model' => trim($data['device_model']),
                'issue_category' => trim($data['issue_category']),
                'requested_service' => $data['requested_service'] ?? null,
                'problem_description' => trim($data['problem_description']),
                'attachment_path' => $attachmentPath,
                'status' => Inquiry::STATUS_NEW,
                'access_token_hash' => $tokenHash,
                'access_token_encrypted' => Crypt::encryptString($plainToken),
                'access_token_expires_at' => now()->addDays(Inquiry::ACCESS_TOKEN_TTL_DAYS),
                'last_activity_at' => now(),
            ]);

            $inquiry->customer_id = $this->customerMatch($inquiry)['verified']?->id;
            $inquiry->save();

            $initialMessage = InquiryMessage::query()->create([
                'inquiry_id' => $inquiry->id,
                'sender_type' => 'customer',
                'sender_id' => null,
                'sender_name' => $inquiry->customer_name,
                'message' => $inquiry->problem_description,
                'is_internal_note' => false,
            ]);

            if ($attachment !== null && $attachmentPath !== null) {
                $this->createAttachmentRecord($initialMessage, $attachment, $attachmentPath);
            }

            InquiryStatusHistory::query()->create([
                'inquiry_id' => $inquiry->id,
                'previous_status' => null,
                'new_status' => Inquiry::STATUS_NEW,
                'changed_by' => null,
                'note' => 'Customer submitted online inquiry.',
            ]);

            $this->markCustomerRead($inquiry);

            SystemNotification::query()->create([
                'type' => 'Customer Inquiry',
                'channel' => 'Portal',
                'message' => "New inquiry {$inquiry->reference_number} ({$inquiry->deviceFullName()}) from {$inquiry->customer_name}.",
                'is_read' => false,
            ]);

            $this->auditService->log(
                category: 'customer',
                actionText: "Customer {$inquiry->customer_name} submitted inquiry {$inquiry->reference_number} for {$inquiry->deviceFullName()}.",
                user: null,
            );

            return $inquiry;
        }, attempts: 3);

        $conversationUrl = route('inquiry.conversation', ['token' => $plainToken]);
        $this->emailService->sendInquirySubmitted($inquiry, $conversationUrl);

        return [
            'inquiry' => $inquiry,
            'plain_token' => $plainToken,
            'conversation_url' => $conversationUrl,
        ];
    }

    /** @return array{verified: ?Customer, candidates: Collection<int, Customer>} */
    public function customerMatch(Inquiry $inquiry): array
    {
        $email = trim((string) $inquiry->customer_email);
        $mobile = Customer::normalizeMobile((string) $inquiry->customer_phone);

        $candidates = Customer::query()->where(function (Builder $query) use ($inquiry, $email, $mobile): void {
            $query->where(fn (Builder $contact) => $contact->withContactEmail($email))
                ->orWhere(fn (Builder $contact) => $contact->withContactMobile($mobile));

            if ($inquiry->customer_id !== null) {
                $query->orWhere('id', $inquiry->customer_id);
            }
        })->orderBy('id')->limit(20)->get();

        $verified = null;
        if ($candidates->count() === 1) {
            $candidate = $candidates->first();
            $savedEmail = mb_strtolower(trim((string) $candidate->email));
            $savedMobile = Customer::normalizeMobile((string) $candidate->mobile);
            $matchesEmail = $email !== '' && mb_strtolower($email) === $savedEmail;
            $matchesMobile = strlen($mobile) >= 7 && $mobile === $savedMobile;
            $sameText = static fn (?string $submitted, ?string $saved): bool => blank($submitted)
                || Str::lower(Str::squish($submitted)) === Str::lower(Str::squish((string) $saved));

            if (($matchesEmail || $matchesMobile)
                && ($email === '' || $matchesEmail)
                && ($mobile === '' || $matchesMobile)
                && $sameText($inquiry->customer_name, $candidate->name)
                && $sameText($inquiry->customer_address, $candidate->address)) {
                $verified = $candidate;
            }
        }

        return ['verified' => $verified, 'candidates' => $candidates];
    }

    public function findByToken(string $plainToken): ?Inquiry
    {
        if ($plainToken === '') {
            return null;
        }

        $hash = hash('sha256', $plainToken);
        $inquiry = Inquiry::query()->where('access_token_hash', $hash)->first();

        if (! $inquiry || ! hash_equals($inquiry->access_token_hash, $hash) || $inquiry->isAccessTokenExpired()) {
            return null;
        }

        return $inquiry;
    }

    public function conversationUrlFor(Inquiry $inquiry): string
    {
        if ($inquiry->access_token_encrypted && ! $inquiry->isAccessTokenExpired()) {
            try {
                $plainToken = Crypt::decryptString($inquiry->access_token_encrypted);

                return route('inquiry.conversation', ['token' => $plainToken]);
            } catch (\Throwable) {
                // Fall back to rotating token below if decryption fails
            }
        }

        $plainToken = $this->rotateToken($inquiry);

        return route('inquiry.conversation', ['token' => $plainToken]);
    }

    public function rotateToken(Inquiry $inquiry): string
    {
        $plainToken = bin2hex(random_bytes(24));
        $inquiry->update([
            'access_token_hash' => hash('sha256', $plainToken),
            'access_token_encrypted' => Crypt::encryptString($plainToken),
            'access_token_expires_at' => now()->addDays(Inquiry::ACCESS_TOKEN_TTL_DAYS),
        ]);

        return $plainToken;
    }

    public function requestOtp(string $referenceNumber, string $email): void
    {
        $ref = mb_strtoupper(trim($referenceNumber));
        $mail = mb_strtolower(trim($email));

        $inquiry = Inquiry::query()
            ->whereRaw('UPPER(reference_number) = ?', [$ref])
            ->whereRaw('LOWER(customer_email) = ?', [$mail])
            ->first();

        if (! $inquiry) {
            return;
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $inquiry->update([
            'otp_code_hash' => hash('sha256', $otp),
            'otp_expires_at' => now()->addMinutes(15),
            'otp_attempts' => 0,
        ]);

        $this->emailService->sendInquiryOtp($inquiry, $otp);
    }

    public function verifyOtp(string $referenceNumber, string $email, string $otp): ?string
    {
        $ref = mb_strtoupper(trim($referenceNumber));
        $mail = mb_strtolower(trim($email));
        $code = trim($otp);

        $inquiry = Inquiry::query()
            ->whereRaw('UPPER(reference_number) = ?', [$ref])
            ->whereRaw('LOWER(customer_email) = ?', [$mail])
            ->first();

        if (! $inquiry || ! $inquiry->otp_code_hash || ! $inquiry->otp_expires_at) {
            return null;
        }

        if ($inquiry->otp_expires_at->isPast() || (int) $inquiry->otp_attempts >= Inquiry::MAX_OTP_ATTEMPTS) {
            $inquiry->update([
                'otp_code_hash' => null,
                'otp_expires_at' => null,
            ]);

            return null;
        }

        $providedHash = hash('sha256', $code);
        if (! hash_equals($inquiry->otp_code_hash, $providedHash)) {
            $attempts = ((int) $inquiry->otp_attempts) + 1;
            $updates = ['otp_attempts' => $attempts];
            if ($attempts >= Inquiry::MAX_OTP_ATTEMPTS) {
                $updates['otp_code_hash'] = null;
                $updates['otp_expires_at'] = null;
            }
            $inquiry->update($updates);

            return null;
        }

        $inquiry->update([
            'otp_code_hash' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
        ]);

        return $this->rotateToken($inquiry);
    }

    public function addCustomerMessage(Inquiry $inquiry, string $message, ?UploadedFile $attachment = null): InquiryMessage
    {
        return DB::transaction(function () use ($inquiry, $message, $attachment): InquiryMessage {
            $body = trim($message);

            $msg = InquiryMessage::query()->create([
                'inquiry_id' => $inquiry->id,
                'sender_type' => 'customer',
                'sender_id' => null,
                'sender_name' => $inquiry->customer_name,
                'message' => $body !== '' ? $body : 'Attached a photo.',
                'is_internal_note' => false,
            ]);

            if ($attachment !== null) {
                $path = $this->storePrivateAttachment($attachment);
                $this->createAttachmentRecord($msg, $attachment, $path);
            }

            $previousStatus = $inquiry->status;
            $nextStatus = ($inquiry->isConverted() || $inquiry->isClosed() || ! $inquiry->canTransitionTo(Inquiry::STATUS_WAITING_FOR_STAFF))
                ? $inquiry->status
                : Inquiry::STATUS_WAITING_FOR_STAFF;

            $inquiry->update([
                'status' => $nextStatus,
                'last_activity_at' => now(),
            ]);

            if ($previousStatus !== $nextStatus) {
                InquiryStatusHistory::query()->create([
                    'inquiry_id' => $inquiry->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $nextStatus,
                    'changed_by' => null,
                    'note' => 'Customer replied to inquiry.',
                ]);
            }

            $this->markCustomerRead($inquiry);

            SystemNotification::query()->create([
                'type' => 'Inquiry Reply',
                'channel' => 'Portal',
                'message' => "Customer {$inquiry->customer_name} replied on {$inquiry->reference_number}.",
                'is_read' => false,
            ]);

            return $msg->load('attachments');
        });
    }

    public function addStaffMessage(Inquiry $inquiry, User $staff, string $message, ?UploadedFile $attachment = null): InquiryMessage
    {
        $msg = DB::transaction(function () use ($inquiry, $staff, $message, $attachment): InquiryMessage {
            $body = trim($message);

            $msg = InquiryMessage::query()->create([
                'inquiry_id' => $inquiry->id,
                'sender_type' => 'staff',
                'sender_id' => $staff->id,
                'sender_name' => $staff->name,
                'message' => $body !== '' ? $body : 'Attached a photo.',
                'is_internal_note' => false,
            ]);

            if ($attachment !== null) {
                $path = $this->storePrivateAttachment($attachment);
                $this->createAttachmentRecord($msg, $attachment, $path);
            }

            $previousStatus = $inquiry->status;
            $nextStatus = ($inquiry->isConverted() || $inquiry->isClosed() || ! $inquiry->canTransitionTo(Inquiry::STATUS_WAITING_FOR_CUSTOMER))
                ? $inquiry->status
                : Inquiry::STATUS_WAITING_FOR_CUSTOMER;

            $inquiry->update([
                'status' => $nextStatus,
                'last_activity_at' => now(),
            ]);

            if ($previousStatus !== $nextStatus) {
                InquiryStatusHistory::query()->create([
                    'inquiry_id' => $inquiry->id,
                    'previous_status' => $previousStatus,
                    'new_status' => $nextStatus,
                    'changed_by' => $staff->id,
                    'note' => "Staff {$staff->name} replied to customer.",
                ]);
            }

            $this->markStaffRead($inquiry, $staff);

            $this->auditService->log(
                category: 'user',
                actionText: "{$staff->name} replied to inquiry {$inquiry->reference_number}.",
                user: $staff,
            );

            return $msg->load('attachments');
        });

        $conversationUrl = $this->conversationUrlFor($inquiry);
        $this->emailService->sendInquiryReply($inquiry, $msg, $conversationUrl);

        return $msg;
    }

    public function changeStatus(Inquiry $inquiry, string $newStatus, User $staff, ?string $note = null): Inquiry
    {
        if (! $inquiry->canTransitionTo($newStatus)) {
            throw new \InvalidArgumentException("Cannot transition inquiry from {$inquiry->status} to {$newStatus}.");
        }

        if ($inquiry->status === $newStatus) {
            return $inquiry;
        }

        return DB::transaction(function () use ($inquiry, $newStatus, $staff, $note): Inquiry {
            $previous = $inquiry->status;

            $inquiry->update([
                'status' => $newStatus,
                'last_activity_at' => now(),
            ]);

            InquiryStatusHistory::query()->create([
                'inquiry_id' => $inquiry->id,
                'previous_status' => $previous,
                'new_status' => $newStatus,
                'changed_by' => $staff->id,
                'note' => $note ?: "Status updated from {$previous} to {$newStatus}.",
            ]);

            $this->auditService->log(
                category: 'user',
                actionText: "{$staff->name} changed inquiry {$inquiry->reference_number} status from {$previous} to {$newStatus}.",
                user: $staff,
            );

            return $inquiry->fresh();
        });
    }

    public function markStaffRead(Inquiry $inquiry, User $staff): void
    {
        InquiryReadState::query()->updateOrCreate(
            [
                'inquiry_id' => $inquiry->id,
                'participant_type' => 'staff',
                'user_id' => $staff->id,
            ],
            [
                'last_read_at' => now(),
            ]
        );
    }

    public function markCustomerRead(Inquiry $inquiry): void
    {
        InquiryReadState::query()->updateOrCreate(
            [
                'inquiry_id' => $inquiry->id,
                'participant_type' => 'customer',
                'user_id' => null,
            ],
            [
                'last_read_at' => now(),
            ]
        );
    }

    private function storePrivateAttachment(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $filename = Str::uuid()->toString().'.'.$ext;

        return (string) $file->storeAs('inquiry-attachments', $filename, 'local');
    }

    private function createAttachmentRecord(InquiryMessage $message, UploadedFile $file, string $storagePath): void
    {
        InquiryMessageAttachment::query()->create([
            'inquiry_message_id' => $message->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_filename' => basename($storagePath),
            'storage_path' => $storagePath,
            'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
            'file_size' => (int) $file->getSize(),
        ]);
    }

    /**
     * Delete the inquiry with its messages, history and photo files.
     */
    public function deleteInquiry(Inquiry $inquiry, User $staff): void
    {
        $attachmentPaths = InquiryMessageAttachment::query()
            ->whereIn('inquiry_message_id', $inquiry->allMessages()->select('id'))
            ->pluck('storage_path')
            ->all();

        DB::transaction(function () use ($inquiry, $staff): void {
            $inquiry->delete();

            $this->auditService->log(
                category: 'user',
                actionText: "{$staff->name} deleted inquiry {$inquiry->reference_number}.",
                user: $staff,
            );
        });

        Storage::disk('local')->delete($attachmentPaths);
    }

    public function attachmentExists(string $storagePath): bool
    {
        return Storage::disk('local')->exists($storagePath);
    }
}
