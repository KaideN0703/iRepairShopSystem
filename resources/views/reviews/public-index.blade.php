<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('landing-color-scheme');
        document.querySelector('meta[name="color-scheme"]').content = saved === 'dark' ? 'dark' : 'light';
      } catch (e) {}
    })();
  </script>
  <title>Customer Reviews — iRepairLink</title>
  <link rel="icon" href="/images/irepair-logo.jpg" type="image/jpeg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@600;700&family=IBM+Plex+Mono:wght@500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <style>
    :root {
      --ground-light: #f8f9fb;
      --ground-dark: #17191d;
      --surface-light: #ffffff;
      --surface-dark: #1f2228;
      --tray-light: #f1f3f6;
      --tray-dark: #121417;
      --ink-light: #16181c;
      --ink-dark: #f3f4f6;
      --muted-light: #4a505a;
      --muted-dark: #b4bac4;
      --rule-light: #e2e6ec;
      --rule-dark: #2d3139;
      --action-light: #f5a614;
      --action-dark: #f5a614;
      --action-ink-light: #16181c;
      --action-ink-dark: #16181c;
      --action-text-light: #9a5400;
      --action-text-dark: #f5a614;
      --ok-light: #157347;
      --ok-dark: #4ade80;

      --bg: var(--ground-light);
      --surface: var(--surface-light);
      --tray: var(--tray-light);
      --ink: var(--ink-light);
      --muted: var(--muted-light);
      --rule: var(--rule-light);
      --action: var(--action-light);
      --action-ink: var(--action-ink-light);
      --action-text: var(--action-text-light);
      --ok: var(--ok-light);

      --font-display: "Barlow", "IBM Plex Sans", system-ui, sans-serif;
      --font-body: "IBM Plex Sans", system-ui, -apple-system, sans-serif;
      --r-slip: 5px;
      --r-panel: 10px;
      --r-pill: 999px;

      color-scheme: light;
      font-family: var(--font-body);
    }

    :root:has(> head > meta[name="color-scheme"][content="dark"]) {
      color-scheme: dark;
      --bg: var(--ground-dark);
      --surface: var(--surface-dark);
      --tray: var(--tray-dark);
      --ink: var(--ink-dark);
      --muted: var(--muted-dark);
      --rule: var(--rule-dark);
      --action: var(--action-dark);
      --action-ink: var(--action-ink-dark);
      --action-text: var(--action-text-dark);
      --ok: var(--ok-dark);
    }

    *, *::before, *::after { box-sizing: border-box; }

    body {
      margin: 0;
      background: var(--bg);
      color: var(--ink);
      font-family: var(--font-body);
      font-size: 1rem;
      line-height: 1.55;
      -webkit-font-smoothing: antialiased;
    }

    .wrap-wide {
      max-inline-size: 1320px;
      margin-inline: auto;
      padding-inline: clamp(1.25rem, 3.5vw, 3rem);
    }

    .site-header {
      position: sticky;
      inset-block-start: 0;
      z-index: 40;
      background: var(--bg);
      border-block-end: 1px solid var(--rule);
    }

    .header-inner {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1rem;
      min-block-size: 4rem;
    }

    .site-logo {
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 1.2rem;
      color: var(--ink);
      text-decoration: none;
    }

    .section-label {
      display: inline-block;
      font-size: 0.875rem;
      font-weight: 600;
      color: var(--action-text);
      margin: 0 0 0.45rem;
    }

    h1, h2, h3 {
      font-family: var(--font-display);
      font-weight: 700;
      letter-spacing: -0.02em;
      line-height: 1.12;
    }

    h1 {
      margin: 0;
      font-size: clamp(1.75rem, 1.3rem + 1.5vw, 2.5rem);
    }

    .lead {
      color: var(--muted);
      font-size: 1rem;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      min-block-size: 2.5rem;
      padding: 0.45rem 1.05rem;
      border-radius: var(--r-slip);
      font: inherit;
      font-size: 0.875rem;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
      border: 1px solid var(--rule);
      background: var(--surface);
      color: var(--ink);
    }

    .btn-primary {
      background: var(--action);
      color: var(--action-ink);
      border-color: var(--action);
    }

    .btn-secondary:hover {
      border-color: var(--action-text);
      background: var(--tray);
    }

    .pagination-wrap {
      margin-block-start: 2rem;
      display: flex;
      justify-content: center;
    }

    .pagination-wrap nav {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.4rem;
    }
  </style>
  @include('partials.satisfaction-styles')
</head>
<body>
  <header class="site-header">
    <div class="wrap-wide header-inner">
      <a class="site-logo" href="{{ route('home') }}">iRepairLink</a>
      <div style="display: flex; align-items: center; gap: 0.65rem;">
        <a class="btn btn-secondary" href="{{ route('home') }}#reviews">&larr; Back to Home</a>
        <a class="btn btn-primary" href="{{ route('portal.track') }}">Track Your Repair</a>
      </div>
    </div>
  </header>

  <main class="satisfaction-band" style="border-block-end: 0;">
    <div class="wrap-wide">
      <div class="satisfaction-header">
        <h1>What Our Customers Say</h1>

        @if(($summary['count'] ?? 0) > 0)
          <div class="satisfaction-summary" aria-label="Customer satisfaction summary">
            <span class="satisfaction-score-num">{{ number_format((float) $summary['average'], 1) }}</span>
            <span class="satisfaction-stars" role="img" aria-label="Average rating {{ number_format((float) $summary['average'], 1) }} out of 5 stars">
              @for($star = 1; $star <= 5; $star++)
                <svg viewBox="0 0 20 20" fill="currentColor" class="{{ $star <= round((float) $summary['average']) ? '' : 'satisfaction-star-empty' }}" aria-hidden="true">
                  <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                </svg>
              @endfor
            </span>
            <span class="satisfaction-count-label">
              Based on {{ $summary['count'] }} customer {{ \Illuminate\Support\Str::plural('review', $summary['count']) }}
            </span>
          </div>
        @endif
      </div>

      @if($reviews->isNotEmpty())
        <div class="satisfaction-grid">
          @foreach($reviews as $review)
            <x-review-card :review="$review" :heading-level="2" />
          @endforeach
        </div>

        @if($reviews->hasPages())
          <div class="pagination-wrap">
            {{ $reviews->links() }}
          </div>
        @endif
      @else
        <div class="satisfaction-empty">
          @if($reviews->total() > 0)
            No reviews on this page. <a href="{{ $reviews->url(1) }}">Go to the first page</a>
          @elseif($activeFilter === 'with_photos' && ($summary['count'] ?? 0) > 0)
            No reviews with photos. <a href="{{ route('reviews.public') }}">View all reviews</a>
          @else
            No customer reviews yet.
          @endif
        </div>
      @endif
    </div>
  </main>

  @include('partials.review-lightbox')
</body>
</html>
