@props([
    'review',
    'headingLevel' => 3,
])

@php
    /** @var \App\Models\CustomerReview $review */
    $photoUrls = $review->images->map(static fn (\App\Models\ReviewImage $img): string => $img->url())->values()->all();
    $photoCount = count($photoUrls);
    $serviceLabel = $review->repairServiceLabel();
    $feedbackText = trim((string) ($review->feedback ?? ''));
    $isLongFeedback = mb_strlen($feedbackText) > 165;
    $displayName = $review->publicDisplayName();
    $initials = $review->publicInitials();
    $dateLabel = $review->created_at?->format('M j, Y') ?? '';
@endphp

<article class="satisfaction-card">
    @if($photoCount > 0)
        <div class="satisfaction-card-media">
            <button type="button"
                    class="satisfaction-photo-trigger"
                    data-review-photos='@json($photoUrls)'
                    data-review-index="0"
                    data-review-rating="{{ $review->rating }}"
                    data-review-service="{{ $serviceLabel }}"
                    data-review-author="{{ $displayName }}"
                    data-review-feedback="{{ $feedbackText }}"
                    data-review-date="{{ $dateLabel }}"
                    aria-label="Enlarge repair photograph for {{ $serviceLabel }} by {{ $displayName }}">
                <img src="{{ $photoUrls[0] }}"
                     alt="Repaired device photo for {{ $serviceLabel }}"
                     loading="lazy"
                     decoding="async">
            </button>
            @if($photoCount > 1)
                <span class="satisfaction-photo-count" aria-hidden="true">{{ $photoCount }} photos</span>
            @endif
        </div>
        @if($photoCount > 1)
            <div class="satisfaction-thumbs" aria-label="Additional photos for this review">
                @foreach($photoUrls as $idx => $pUrl)
                    <button type="button"
                            class="satisfaction-thumb-btn"
                            data-review-photos='@json($photoUrls)'
                            data-review-index="{{ $idx }}"
                            data-review-rating="{{ $review->rating }}"
                            data-review-service="{{ $serviceLabel }}"
                            data-review-author="{{ $displayName }}"
                            data-review-feedback="{{ $feedbackText }}"
                            data-review-date="{{ $dateLabel }}"
                            aria-label="View photo {{ $idx + 1 }} of {{ $photoCount }}">
                        <img src="{{ $pUrl }}" alt="Thumbnail {{ $idx + 1 }} for {{ $serviceLabel }}" loading="lazy" decoding="async">
                    </button>
                @endforeach
            </div>
        @endif
    @endif

    <div class="satisfaction-card-body">
        <div class="satisfaction-stars" role="img" aria-label="{{ $review->rating }} out of 5 stars ({{ $review->ratingLabel() }})">
            @for($star = 1; $star <= 5; $star++)
                <svg viewBox="0 0 20 20" fill="currentColor" class="{{ $star <= $review->rating ? '' : 'satisfaction-star-empty' }}" aria-hidden="true">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                </svg>
            @endfor
        </div>

        @if($headingLevel === 2)
            <h2 class="satisfaction-card-service">{{ $serviceLabel }}</h2>
        @else
            <h3 class="satisfaction-card-service">{{ $serviceLabel }}</h3>
        @endif

        @if($feedbackText !== '')
            <div class="satisfaction-card-feedback-wrap">
                <p class="satisfaction-card-feedback is-collapsed" data-review-feedback-text>“{{ $feedbackText }}”</p>
                <button type="button"
                        class="satisfaction-expand-btn"
                        aria-expanded="false"
                        @unless($isLongFeedback) hidden @endunless>Read more</button>
            </div>
        @endif

        <div class="satisfaction-card-footer">
            <div class="satisfaction-author-wrap">
                <span class="satisfaction-avatar" aria-hidden="true">{{ $initials }}</span>
                <div class="satisfaction-author-meta">
                    <span class="satisfaction-author-name">{{ $displayName }}</span>
                    <span class="satisfaction-verified">
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="10" cy="10" r="8"/>
                            <path d="m6.5 10.2 2.2 2.2 4.8-4.8"/>
                        </svg>
                        <span>Verified customer</span>
                    </span>
                </div>
            </div>
            @if($dateLabel !== '')
                <time class="satisfaction-date" datetime="{{ $review->created_at?->toDateString() }}">{{ $dateLabel }}</time>
            @endif
        </div>
    </div>
</article>
