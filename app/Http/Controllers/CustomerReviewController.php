<?php

namespace App\Http\Controllers;

use App\Models\CustomerReview;
use App\Models\ReviewImage;
use App\Services\AuditService;
use App\Services\CustomerPortalService;
use App\Services\CustomerReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerReviewController extends Controller
{
    public function __construct(
        public CustomerReviewService $reviewService,
        public CustomerPortalService $customerPortalService,
        public AuditService $auditService,
    ) {}

    public function publicIndex(Request $request): View
    {
        $filter = (string) $request->query('filter', 'all');
        if (! in_array($filter, ['all', 'with_photos', 'highest', 'lowest', 'recent'], true)) {
            $filter = 'all';
        }

        $query = CustomerReview::query()
            ->published()
            ->with([
                'customer',
                'repairTicket.device',
                'repairTicket.latestQuotation',
                'repairTicket.inquiry',
                'images',
            ]);

        if ($filter === 'with_photos') {
            $query->whereHas('images');
        }

        if ($filter === 'highest') {
            $query->orderByDesc('rating')->latest('id');
        } elseif ($filter === 'lowest') {
            $query->orderBy('rating')->latest('id');
        } else {
            $query->latest('id');
        }

        $reviews = $query->paginate(12)->withQueryString();
        $summary = $this->reviewService->summaryMetrics();

        return view('reviews.public-index', [
            'reviews' => $reviews,
            'summary' => $summary,
            'activeFilter' => $filter,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'device' => ['nullable', 'integer', 'min:1'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'feedback' => ['nullable', 'string', 'max:1000'],
            'publication_consent' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.CustomerReviewService::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'rating.required' => 'Please select a star rating from 1 to 5.',
            'rating.min' => 'Rating must be at least 1 star.',
            'rating.max' => 'Rating cannot exceed 5 stars.',
            'feedback.max' => 'Customer feedback must not exceed 1,000 characters.',
            'photos.max' => 'You may upload at most 3 photographs per review.',
            'photos.*.image' => 'Each uploaded file must be a valid image.',
            'photos.*.mimes' => 'Only JPG, JPEG, PNG, and WebP photographs are supported.',
            'photos.*.max' => 'Each photograph must be 5 MB or smaller.',
        ]);

        $ticket = $this->customerPortalService->verifiedTicket($request, $validated['ref'], isset($validated['device']) ? (int) $validated['device'] : null);
        if ($ticket === null) {
            return redirect()
                ->route('portal.track', ['ref' => $validated['ref']])
                ->with('portal_error', 'Could not verify repair ticket.');
        }

        // Prevent cross-customer / cross-transaction parameter tampering
        if (
            ($request->filled('repair_ticket_id') && (int) $request->input('repair_ticket_id') !== $ticket->id)
            || ($request->filled('customer_id') && (int) $request->input('customer_id') !== $ticket->customer_id)
        ) {
            abort(403, 'Customers cannot submit reviews for another customer or transaction.');
        }

        $photos = array_values(array_filter($request->file('photos', [])));

        $this->reviewService->submitReview(
            ticket: $ticket,
            rating: (int) $validated['rating'],
            feedback: $validated['feedback'] ?? null,
            publicationConsent: $request->boolean('publication_consent'),
            photos: $photos,
        );

        return redirect()
            ->route('portal.track', ['ref' => $ticket->trackingReference(), 'device' => $ticket->repair_order_id ? $ticket->id : null])
            ->with('review_submitted_message', 'Thank you for sharing your experience! Your feedback helps us improve our services.');
    }

    public function update(Request $request, CustomerReview $review): RedirectResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:50'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'feedback' => ['nullable', 'string', 'max:1000'],
            'publication_consent' => ['nullable', 'boolean'],
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => ['integer'],
            'photos' => ['nullable', 'array', 'max:'.CustomerReviewService::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'rating.required' => 'Please select a star rating from 1 to 5.',
            'rating.min' => 'Rating must be at least 1 star.',
            'rating.max' => 'Rating cannot exceed 5 stars.',
            'feedback.max' => 'Customer feedback must not exceed 1,000 characters.',
            'photos.max' => 'You may upload at most 3 photographs per review.',
            'photos.*.image' => 'Each uploaded file must be a valid image.',
            'photos.*.mimes' => 'Only JPG, JPEG, PNG, and WebP photographs are supported.',
            'photos.*.max' => 'Each photograph must be 5 MB or smaller.',
        ]);

        $ticket = $this->customerPortalService->verifiedTicket($request, $validated['ref'], $review->repair_ticket_id);
        if ($ticket === null || $review->repair_ticket_id !== $ticket->id || $review->customer_id !== $ticket->customer_id) {
            abort(403, 'You cannot modify a review belonging to another transaction or customer.');
        }

        $photos = array_values(array_filter($request->file('photos', [])));
        $removeIds = array_map('intval', $validated['remove_image_ids'] ?? []);

        $this->reviewService->updateReview(
            review: $review,
            ticket: $ticket,
            rating: (int) $validated['rating'],
            feedback: $validated['feedback'] ?? null,
            publicationConsent: $request->boolean('publication_consent'),
            removeImageIds: $removeIds,
            newPhotos: $photos,
        );

        return redirect()
            ->route('portal.track', ['ref' => $ticket->trackingReference(), 'device' => $ticket->repair_order_id ? $ticket->id : null])
            ->with('review_submitted_message', 'Thank you for sharing your experience! Your updated review has been saved.');
    }

    public function staffIndex(Request $request): View
    {
        abort_unless($request->user()->hasModuleAccess('Customer reviews'), 403);

        $rating = $request->query('rating', '');
        $photoFilter = (string) $request->query('photo_filter', '');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');
        $search = trim((string) $request->query('q', ''));

        $query = CustomerReview::query()
            ->with([
                'customer',
                'repairTicket.device',
                'repairTicket.latestQuotation',
                'repairTicket.inquiry',
                'images',
            ])
            ->latest('id');

        if ($rating !== '' && in_array((int) $rating, [1, 2, 3, 4, 5], true)) {
            $query->where('rating', (int) $rating);
        }

        if ($photoFilter === 'with_photos') {
            $query->whereHas('images');
        } elseif ($photoFilter === 'without_photos') {
            $query->whereDoesntHave('images');
        }

        if ($dateFrom !== '') {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(static function ($q) use ($like): void {
                $q->where('feedback', 'like', $like)
                    ->orWhereHas('customer', static fn ($cq) => $cq->where('name', 'like', $like))
                    ->orWhereHas('repairTicket', static fn ($tq) => $tq->where('ticket_number', 'like', $like)
                        ->orWhere('recommended_repair', 'like', $like)
                        ->orWhere('problem_description', 'like', $like));
            });
        }

        $reviews = $query->paginate(15)->withQueryString();

        $counts = [
            'total' => CustomerReview::query()->count(),
            'public' => CustomerReview::query()->published()->count(),
            'hidden' => CustomerReview::query()->where('status', CustomerReview::STATUS_HIDDEN)->count(),
            'with_photos' => CustomerReview::query()->whereHas('images')->count(),
        ];

        return view('staff.reviews', [
            'reviews' => $reviews,
            'counts' => $counts,
            'summary' => $this->reviewService->summaryMetrics(),
            'hideReasons' => CustomerReview::HIDE_REASONS,
            'canModerate' => $request->user()->hasModuleAccess('Customer reviews'),
            'filters' => [
                'rating' => $rating,
                'photo_filter' => $photoFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'q' => $search,
            ],
        ]);
    }

    public function moderate(Request $request, CustomerReview $review): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasModuleAccess('Customer reviews'), 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['hide', 'restore'])],
            'moderation_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validated['action'] === 'hide') {
            $reason = trim((string) ($validated['moderation_reason'] ?? ''));
            if ($reason === '') {
                return back()->withErrors(['moderation_reason' => 'Please choose or enter a reason for hiding this review.']);
            }

            $review->update([
                'status' => CustomerReview::STATUS_HIDDEN,
                'moderation_reason' => $reason,
                'moderated_by' => $user->id,
                'moderated_at' => now(),
            ]);

            $this->auditService->log(
                category: 'user',
                actionText: "Hid customer review #{$review->id} (Reason: {$reason}).",
                user: $user,
            );

            return back()->with('status_message', 'Review hidden from public listings.');
        }

        $review->update([
            'status' => CustomerReview::STATUS_PUBLISHED,
            'moderation_reason' => null,
            'moderated_by' => $user->id,
            'moderated_at' => now(),
        ]);

        $this->auditService->log(
            category: 'user',
            actionText: "Restored customer review #{$review->id} to published status.",
            user: $user,
        );

        return back()->with('status_message', 'Review restored to published status.');
    }

    public function viewImage(Request $request, ReviewImage $reviewImage): StreamedResponse|BinaryFileResponse
    {
        $review = $reviewImage->review()->with('repairTicket')->firstOrFail();

        $authorized = $review->isPubliclyVisible();

        if (! $authorized && $request->user() !== null && $request->user()->hasModuleAccess('Customer reviews')) {
            $authorized = true;
        }

        if (! $authorized) {
            $ref = strtoupper(trim((string) $request->query('ref', '')));
            if ($ref !== '' && $review->repair_ticket_id !== null && $this->customerPortalService->verifiedTicket($request, $ref, $review->repair_ticket_id) !== null) {
                $authorized = true;
            }
        }

        abort_unless($authorized, 403);

        $path = (string) $reviewImage->image_path;

        if ((str_starts_with($path, 'review-images/') || str_starts_with($path, 'portal-attachments/')) && Storage::disk('local')->exists($path)) {
            $mime = Storage::disk('local')->mimeType($path) ?: 'image/jpeg';

            return Storage::disk('local')->response($path, basename($path), [
                'Content-Type' => $mime,
                'Cache-Control' => 'private, max-age=86400',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $rel = ltrim(str_replace('/storage/', '', $path), '/');
        $candidates = [
            storage_path('app/public/'.$rel),
            public_path('storage/'.$rel),
            public_path(ltrim($path, '/')),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $mime = mime_content_type($candidate) ?: 'image/jpeg';

                return response()->file($candidate, [
                    'Content-Type' => $mime,
                    'Cache-Control' => 'private, max-age=86400',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        abort(404);
    }
}
