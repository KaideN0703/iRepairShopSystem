@extends('layouts.staff')
@section('title', 'Customer Reviews')
@section('crumb', 'Customer Reviews')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          previewImage: null,
          hideTarget: null,
          hideReason: @js($hideReasons[0] ?? 'Spam')
      }">
    <header class="flex flex-wrap gap-4 items-start justify-between">
        <div>
            <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Customer Satisfaction Reviews</h1>
            <p class="hint mt-1 mb-0 text-sm">Verified customer ratings, feedback, and repair photos submitted after device release.</p>
        </div>
        <div class="flex gap-2.5 flex-wrap items-center no-print">
            <a href="{{ route('home') }}#reviews" target="_blank" rel="noopener" class="btn btn-q">View on landing page</a>
            <a href="{{ route('reviews.public') }}" target="_blank" rel="noopener" class="btn btn-q">View public reviews</a>
        </div>
    </header>

    {{-- SUMMARY METRICS --}}
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-3" aria-label="Customer review metrics">
        <div class="panel px-4 py-3.5">
            <span class="hd text-2xl leading-none block tabular-nums">{{ $counts['total'] }}</span>
            <span class="font-semibold block mt-1 text-xs sm:text-sm">Total reviews</span>
            <span class="hint text-xs">Verified released repairs</span>
        </div>
        <div class="panel px-4 py-3.5">
            <span class="hd text-2xl leading-none block tabular-nums text-[var(--status-success-fg)]">{{ $counts['public'] }}</span>
            <span class="font-semibold block mt-1 text-xs sm:text-sm">Shown publicly</span>
            <span class="hint text-xs">With customer consent</span>
        </div>
        <div class="panel px-4 py-3.5">
            <span class="hd text-2xl leading-none block tabular-nums">{{ $counts['with_photos'] }}</span>
            <span class="font-semibold block mt-1 text-xs sm:text-sm">With photographs</span>
            <span class="hint text-xs">Includes repair photos</span>
        </div>
        <div class="panel px-4 py-3.5">
            <span class="hd text-2xl leading-none block tabular-nums">{{ $summary['count'] > 0 ? number_format($summary['average'], 1).' ★' : '—' }}</span>
            <span class="font-semibold block mt-1 text-xs sm:text-sm">Average rating</span>
            <span class="hint text-xs">{{ $summary['count'] }} {{ \Illuminate\Support\Str::plural('review', $summary['count']) }}</span>
        </div>
    </section>

    {{-- FILTERS --}}
    <section class="panel p-4" aria-label="Filter customer reviews">
        <form action="{{ route('reviews.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div class="fld">
                <label for="rev-q">Search</label>
                <input id="rev-q" type="search" name="q" value="{{ $filters['q'] }}" class="input-box" placeholder="Customer, ref #, service">
            </div>
            <div class="fld">
                <label for="rev-rating">Star rating</label>
                <select id="rev-rating" name="rating" class="input-box">
                    <option value="">All ratings</option>
                    @for($s = 5; $s >= 1; $s--)
                        <option value="{{ $s }}" @selected((string) $filters['rating'] === (string) $s)>{{ $s }} {{ \Illuminate\Support\Str::plural('star', $s) }}</option>
                    @endfor
                </select>
            </div>
            <div class="fld">
                <label for="rev-photos">Photographs</label>
                <select id="rev-photos" name="photo_filter" class="input-box">
                    <option value="">All reviews</option>
                    <option value="with_photos" @selected($filters['photo_filter'] === 'with_photos')>With photographs</option>
                    <option value="without_photos" @selected($filters['photo_filter'] === 'without_photos')>Without photographs</option>
                </select>
            </div>
            <div class="fld">
                <label for="rev-from">From date</label>
                <input id="rev-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="input-box">
            </div>
            <div class="flex items-center gap-2">
                <div class="fld flex-1">
                    <label for="rev-to">To date</label>
                    <input id="rev-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="input-box">
                </div>
                <button type="submit" class="btn btn-p h-10 px-4 text-xs shrink-0">Filter</button>
                @if(array_filter($filters) !== [])
                    <a href="{{ route('reviews.index') }}" class="sb shrink-0">Reset</a>
                @endif
            </div>
        </form>
    </section>

    {{-- REVIEWS TABLE --}}
    <section class="panel overflow-hidden" aria-label="Customer reviews table">
        <div class="table-scroll-wrap" tabindex="0" role="region" aria-label="Submitted customer reviews">
            <table class="shop-table min-w-[820px]">
                <caption class="visually-hidden">Verified customer repair reviews with ratings, feedback, photos, and submission dates</caption>
                <thead>
                    <tr>
                        <th scope="col">Customer &amp; Transaction</th>
                        <th scope="col">Repair Service</th>
                        <th scope="col">Rating &amp; Feedback</th>
                        <th scope="col">Photographs</th>
                        <th scope="col">Submitted</th>
                        <th scope="col">Visibility</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reviews as $rev)
                        <tr>
                            <td>
                                <div class="font-semibold text-sm">{{ $rev->customer?->name ?? 'Customer' }}</div>
                                <div class="hint text-xs">Public label: {{ $rev->publicDisplayName() }}</div>
                                @if($rev->repairTicket)
                                    @can('view', $rev->repairTicket)
                                        <a href="{{ route('repairs.show', $rev->repairTicket) }}" class="lk text-xs font-semibold inline-block mt-1 tabular-nums">
                                            {{ $rev->repairTicket->ticket_number }}
                                        </a>
                                    @elseif($rev->repairTicket->repairOrder && auth()->user()->can('viewAny', \App\Models\Invoice::class))
                                        <a href="{{ route('repair-orders.show', $rev->repairTicket->repairOrder) }}" class="lk text-xs font-semibold inline-block mt-1 tabular-nums">
                                            {{ $rev->repairTicket->trackingReference() }}
                                        </a>
                                    @else
                                        <span class="hint text-xs font-semibold inline-block mt-1 tabular-nums">{{ $rev->repairTicket->ticket_number }}</span>
                                    @endcan
                                @endif
                            </td>
                            <td>
                                <div class="font-medium text-sm">{{ $rev->repairServiceLabel() }}</div>
                                <div class="hint text-xs">{{ $rev->repairTicket?->deviceSummaryLabel() }}</div>
                            </td>
                            <td class="max-w-[360px]">
                                <div class="flex items-center gap-1 text-[#D98200] font-bold text-xs mb-1" aria-label="{{ $rev->rating }} out of 5 stars">
                                    @for($st = 1; $st <= 5; $st++)
                                        <span aria-hidden="true">{{ $st <= $rev->rating ? '★' : '☆' }}</span>
                                    @endfor
                                    <span class="ml-1 text-[var(--ink-primary)] tabular-nums">{{ $rev->rating }}/5</span>
                                    <span class="hint font-normal">({{ $rev->ratingLabel() }})</span>
                                </div>
                                @if($rev->feedback)
                                    <p class="m-0 text-xs text-[var(--ink-primary)] leading-relaxed whitespace-pre-line">{{ $rev->feedback }}</p>
                                @else
                                    <span class="hint text-xs italic">No written feedback provided</span>
                                @endif
                            </td>
                            <td>
                                @if($rev->images->isNotEmpty())
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @foreach($rev->images as $img)
                                            <button type="button"
                                                    class="p-0 border border-[var(--border-panel)] rounded overflow-hidden cursor-pointer bg-[#F7F6F2] hover:border-[#C27800]"
                                                    aria-label="Inspect uploaded review photo"
                                                    @click="previewImage = @js(['url' => $img->url(), 'title' => $rev->customer?->name.' — '.$rev->repairServiceLabel()])">
                                                <img src="{{ $img->url() }}" alt="Review attachment" class="w-12 h-12 object-cover block" loading="lazy">
                                            </button>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="hint text-xs">None</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-xs">
                                <div>{{ $rev->created_at?->format('M j, Y') }}</div>
                                <div class="hint">{{ $rev->created_at?->format('g:i A') }}</div>
                            </td>
                            <td>
                                <div class="flex flex-col items-start gap-1.5">
                                    @if($rev->status === \App\Models\CustomerReview::STATUS_HIDDEN)
                                        <span class="inline-block text-[11px] font-semibold px-2 py-0.5 rounded bg-[#FCEBE6] text-[var(--status-danger-fg)]">Hidden</span>
                                        @if($rev->moderation_reason)
                                            <span class="hint text-[11px] leading-tight">{{ $rev->moderation_reason }}</span>
                                        @endif
                                    @elseif($rev->publication_consent)
                                        <span class="inline-block text-[11px] font-semibold px-2 py-0.5 rounded bg-[var(--status-success-bg)] text-[var(--status-success-fg)]">Public</span>
                                    @else
                                        <span class="inline-block text-[11px] font-semibold px-2 py-0.5 rounded bg-[var(--surface-muted-pill)] text-[var(--ink-muted)]">Internal only</span>
                                    @endif

                                    @if($canModerate)
                                        @if($rev->status === \App\Models\CustomerReview::STATUS_HIDDEN)
                                            <form action="{{ route('reviews.moderate', $rev) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="action" value="restore">
                                                <button type="submit" class="lk text-xs font-semibold bg-transparent border-0 p-0 cursor-pointer">Restore</button>
                                            </form>
                                        @else
                                            <button type="button"
                                                    class="text-xs font-semibold text-[var(--status-danger-fg)] underline bg-transparent border-0 p-0 cursor-pointer"
                                                    @click="hideTarget = @js(['url' => route('reviews.moderate', $rev), 'customer' => $rev->customer?->name ?? 'Customer'])">
                                                Hide review
                                            </button>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center hint text-sm">
                                No customer reviews match the current filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($reviews->hasPages())
        <div>{{ $reviews->links() }}</div>
    @endif

    {{-- HIDE REVIEW MODERATION MODAL --}}
    @if($canModerate)
        <dialog x-modal="hideTarget !== null"
                @close="hideTarget = null"
                closedby="any"
                aria-labelledby="hide-review-title"
                class="shop-dialog shop-dialog--narrow">
            <form :action="hideTarget ? hideTarget.url : ''" method="POST" class="p-6 flex flex-col gap-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="action" value="hide">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="hide-review-title" class="hd text-xl m-0">Hide customer review</h2>
                        <p class="hint text-xs mt-1 mb-0" x-text="hideTarget ? 'Review by ' + hideTarget.customer : ''"></p>
                    </div>
                    <button type="button" class="sb" @click="hideTarget = null">Close</button>
                </div>
                <div class="fld">
                    <label for="moderation-reason">Moderation reason</label>
                    <select id="moderation-reason" name="moderation_reason" x-model="hideReason" class="input-box" required>
                        @foreach($hideReasons as $reasonOption)
                            <option value="{{ $reasonOption }}">{{ $reasonOption }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-q" @click="hideTarget = null">Cancel</button>
                    <button type="submit" class="btn btn-p">Hide review</button>
                </div>
            </form>
        </dialog>
    @endif

    {{-- IMAGE PREVIEW LIGHTBOX --}}
    <dialog x-modal="previewImage !== null"
            @close="previewImage = null"
            closedby="any"
            aria-labelledby="staff-review-img-title"
            class="shop-dialog shop-dialog--narrow">
        <div class="p-5 flex flex-col gap-3 items-center">
            <template x-if="previewImage && previewImage.url">
                <img :src="previewImage.url" :alt="previewImage.title" class="max-h-[70dvh] w-auto max-w-full rounded-lg border border-[var(--border-panel)]">
            </template>
            <h2 id="staff-review-img-title" class="font-bold text-sm m-0 text-center" x-text="previewImage ? previewImage.title : 'Review photo'"></h2>
            <button type="button" class="btn btn-q w-full" @click="previewImage = null">Close</button>
        </div>
    </dialog>
</main>
@endsection
