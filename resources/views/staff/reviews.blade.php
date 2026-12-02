@extends('layouts.staff')
@section('title', 'Customer Reviews')
@section('crumb', 'Customer Reviews')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-10 flex flex-col gap-5"
      x-data="{
          previewImage: null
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
            <span class="hd text-2xl leading-none block tabular-nums text-[#17502F]">{{ $counts['public'] }}</span>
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
                                    <a href="{{ route('repairs.show', $rev->repairTicket) }}" class="lk text-xs font-semibold inline-block mt-1 tabular-nums">
                                        {{ $rev->repairTicket->ticket_number }}
                                    </a>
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
                                    <span class="ml-1 text-[#15211D] tabular-nums">{{ $rev->rating }}/5</span>
                                    <span class="hint font-normal">({{ $rev->ratingLabel() }})</span>
                                </div>
                                @if($rev->feedback)
                                    <p class="m-0 text-xs text-[#15211D] leading-relaxed whitespace-pre-line">{{ $rev->feedback }}</p>
                                @else
                                    <span class="hint text-xs italic">No written feedback provided</span>
                                @endif
                            </td>
                            <td>
                                @if($rev->images->isNotEmpty())
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @foreach($rev->images as $img)
                                            <button type="button"
                                                    class="p-0 border border-[#E3DFD5] rounded overflow-hidden cursor-pointer bg-[#F7F6F2] hover:border-[#C27800]"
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
                                @if($rev->publication_consent)
                                    <span class="inline-block text-[11px] font-semibold px-2 py-0.5 rounded bg-[#EBF7EF] text-[#17502F]">Public</span>
                                @else
                                    <span class="inline-block text-[11px] font-semibold px-2 py-0.5 rounded bg-[#F1EFEA] text-[#4F5D56]">Internal only</span>
                                @endif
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

    {{-- IMAGE PREVIEW LIGHTBOX --}}
    <dialog x-modal="previewImage !== null"
            @close="previewImage = null"
            closedby="any"
            aria-labelledby="staff-review-img-title"
            class="shop-dialog shop-dialog--narrow">
        <div class="p-5 flex flex-col gap-3 items-center">
            <template x-if="previewImage && previewImage.url">
                <img :src="previewImage.url" :alt="previewImage.title" class="max-h-[70dvh] w-auto max-w-full rounded-lg border border-[#E3DFD5]">
            </template>
            <h2 id="staff-review-img-title" class="font-bold text-sm m-0 text-center" x-text="previewImage ? previewImage.title : 'Review photo'"></h2>
            <button type="button" class="btn btn-q w-full" @click="previewImage = null">Close</button>
        </div>
    </dialog>
</main>
@endsection
