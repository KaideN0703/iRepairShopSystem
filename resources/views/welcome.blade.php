@php
  $shopName = trim((string) setting('shop_name', 'iRepair Gadget Service Center')) ?: 'iRepair Gadget Service Center';
  $shopTagline = trim((string) setting('shop_tagline', 'Phone, tablet, and laptop repair, diagnosed first and quoted before work starts.')) ?: 'Phone, tablet, and laptop repair, diagnosed first and quoted before work starts.';
  $resolvedAddresses = (isset($shopAddresses) && is_array($shopAddresses) && $shopAddresses !== [])
      ? $shopAddresses
      : \App\Models\ShopSetting::shopAddressesList();
  $primaryAddress = $resolvedAddresses[0] ?? \App\Models\ShopSetting::DEFAULT_ADDRESS;
  $shopLandmark = trim((string) setting('shop_landmark', ''));
  $shopPhone1 = trim((string) setting('shop_phone_1', '0976 066 6634'));
  $shopPhone2 = trim((string) setting('shop_phone_2', '0927 838 2900'));
  $shopEmail = trim((string) setting('shop_email', ''));
  $businessHoursSchedule = \App\Models\ShopSetting::businessHoursSchedule();
  $businessHours = \App\Models\ShopSetting::formattedBusinessHours();
  $shopHoursStatus = \App\Support\BusinessHours::status($businessHoursSchedule);
  $warrantyText = trim((string) setting('warranty_text', ''));
  $paymentMethods = trim((string) setting('payment_methods_text', \App\Models\ShopSetting::DEFAULT_PAYMENT_METHODS)) ?: \App\Models\ShopSetting::DEFAULT_PAYMENT_METHODS;
  $rawEmbedUrl = trim((string) setting('maps_embed_url', \App\Models\ShopSetting::DEFAULT_MAPS_EMBED_URL));
  $mapsEmbedUrl = \App\Models\ShopSetting::isSafeMapsEmbedUrl($rawEmbedUrl) ? $rawEmbedUrl : \App\Models\ShopSetting::DEFAULT_MAPS_EMBED_URL;
  $mapsDirectionsUrl = trim((string) setting('maps_directions_url', \App\Models\ShopSetting::DEFAULT_MAPS_DIRECTIONS_URL)) ?: \App\Models\ShopSetting::DEFAULT_MAPS_DIRECTIONS_URL;
  $facebookPageUrl = trim((string) setting('facebook_page_url', ''));
  $rawMessengerUrl = trim((string) setting('messenger_url', ''));
  $messengerUrl = \App\Models\ShopSetting::isValidMessengerUrl($rawMessengerUrl) ? $rawMessengerUrl : '';
  $googleReviewsUrl = str_starts_with((string) config('shop.google_reviews_url'), 'https://') ? (string) config('shop.google_reviews_url') : '';
  $pageDescription = "Phone, tablet, and laptop repair at {$shopName} in Cotabato City. Lock removal, hardware replacement, and board repair.";
  $socialImageUrl = asset('images/workshop-bench.jpg');
  $localBusiness = array_filter([
      '@context' => 'https://schema.org',
      '@type' => 'LocalBusiness',
      'name' => $shopName,
      'description' => $shopTagline,
      'url' => route('home'),
      'image' => $socialImageUrl,
      'address' => ['@type' => 'PostalAddress', 'streetAddress' => $primaryAddress, 'addressLocality' => 'Cotabato City', 'addressCountry' => 'PH'],
      'telephone' => array_values(array_filter([$shopPhone1, $shopPhone2])) ?: null,
      'email' => $shopEmail ?: null,
      'openingHoursSpecification' => \App\Support\BusinessHours::hasHours($businessHoursSchedule)
          ? collect($businessHoursSchedule)
              ->reject(fn (array $hours): bool => $hours['closed'] || $hours['open'] === '' || $hours['close'] === '')
              ->map(fn (array $hours, string $day): array => [
                  '@type' => 'OpeningHoursSpecification',
                  'dayOfWeek' => 'https://schema.org/'.\App\Support\BusinessHours::DAYS[$day]['full'],
                  'opens' => $hours['open'],
                  'closes' => $hours['close'],
              ])->values()->all()
          : null,
      'sameAs' => array_values(array_filter([$facebookPageUrl])) ?: null,
  ]);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('color-scheme') || localStorage.getItem('landing-color-scheme');
        document.querySelector('meta[name="color-scheme"]').content = saved === 'dark' ? 'dark' : 'light';
      } catch (e) {}
    })();
  </script>
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>iRepairLink | {{ $shopName }}</title>
  <meta name="description" content="{{ $pageDescription }}">
  <link rel="canonical" href="{{ route('home') }}">
  <link rel="icon" href="/images/irepair-logo.jpg" type="image/jpeg">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="iRepairLink">
  <meta property="og:title" content="iRepairLink | {{ $shopName }}">
  <meta property="og:description" content="{{ $pageDescription }}">
  <meta property="og:url" content="{{ route('home') }}">
  <meta property="og:image" content="{{ $socialImageUrl }}">
  <meta property="og:image:width" content="768">
  <meta property="og:image:height" content="1024">
  <meta property="og:image:alt" content="Technicians repairing smartphones at the {{ $shopName }} workbench">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="iRepairLink | {{ $shopName }}">
  <meta name="twitter:description" content="{{ $pageDescription }}">
  <meta name="twitter:image" content="{{ $socialImageUrl }}">
  <script type="application/ld+json">{!! json_encode($localBusiness, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Barlow:wght@600;700&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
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
      /* avoid-ai-design-ignore: C9 -- pairs #4a505a on #f8f9fb (7.72:1) and #b4bac4 on #17191d (9.02:1) */
      --muted-light: #4a505a;
      --muted-dark: #b4bac4;
      --rule-light: #e2e6ec;
      --rule-dark: #2d3139;

      /* Logo-aligned Amber-Gold primary action + Microscope Teal secondary signal */
      --action-light: #f5a614;
      --action-dark: #f5a614;
      --action-ink-light: #16181c;
      --action-ink-dark: #16181c;
      --action-text-light: #9a5400;
      --action-text-dark: #f5a614;
      --action-tint-light: rgba(245, 166, 20, 0.14);
      --action-tint-dark: rgba(245, 166, 20, 0.14);

      --status-light: #0f7688;
      --status-dark: #4cc9d8;
      --status-tint-light: rgba(15, 118, 136, 0.1);
      --status-tint-dark: rgba(76, 201, 216, 0.14);

      --ok-light: #157347;
      --ok-dark: #4ade80;
      --ok-bg-light: #edf9f2;
      --ok-bg-dark: #12291c;

      --danger-light: #b42318;
      --danger-dark: #f97066;
      --danger-bg-light: #fef3f2;
      --danger-bg-dark: #2d1617;

      --bg: var(--ground-light);
      --surface: var(--surface-light);
      --tray: var(--tray-light);
      --ink: var(--ink-light);
      --muted: var(--muted-light);
      --rule: var(--rule-light);
      --action: var(--action-light);
      --action-ink: var(--action-ink-light);
      --action-text: var(--action-text-light);
      --action-tint: var(--action-tint-light);
      --status: var(--status-light);
      --status-tint: var(--status-tint-light);
      --ok: var(--ok-light);
      --ok-bg: var(--ok-bg-light);
      --danger: var(--danger-light);
      --danger-bg: var(--danger-bg-light);

      --font-display: "Barlow", "IBM Plex Sans", system-ui, sans-serif;
      --font-body: "IBM Plex Sans", system-ui, -apple-system, sans-serif;

      --wrap: 100%;
      --r-slip: 5px;
      --r-panel: 10px;
      --r-pill: 999px;

      color-scheme: light;
      font-family: var(--font-body);
      accent-color: var(--action-text);
      scrollbar-color: var(--muted) var(--tray);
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
      --action-tint: var(--action-tint-dark);
      --status: var(--status-dark);
      --status-tint: var(--status-tint-dark);
      --ok: var(--ok-dark);
      --ok-bg: var(--ok-bg-dark);
      --danger: var(--danger-dark);
      --danger-bg: var(--danger-bg-dark);
    }

    @media (prefers-reduced-motion: no-preference) {
      ::view-transition-old(root),
      ::view-transition-new(root) {
        animation-duration: 260ms;
        animation-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
      }
    }

    *, *::before, *::after {
      box-sizing: border-box;
    }

    html {
      scroll-behavior: smooth;
      scroll-padding-top: 5rem;
      container-type: scroll-state;
    }

    body {
      margin: 0;
      background: var(--bg);
      color: var(--ink);
      font-family: var(--font-body);
      font-size: clamp(1rem, 0.96rem + 0.2vw, 1.0625rem);
      line-height: 1.55;
      font-synthesis: none;
      text-rendering: optimizeLegibility;
      text-align: start;
      -webkit-font-smoothing: antialiased;
    }

    html {
      font-size: 100%;
      -webkit-text-size-adjust: 100%;
    }

    .reviews-summary-score,
    .step-badge {
      font-variant-numeric: tabular-nums;
    }

    :where(a, button, input, select, textarea, summary, [tabindex]):focus-visible {
      outline: 2px solid var(--action-text);
      outline-offset: 3px;
    }

    ::selection {
      background: var(--action-tint);
      color: var(--ink);
    }

    :where(.lead, .faq-body, .inquiry-panel-head) a {
      color: var(--action-text);
      font-weight: 600;
      text-decoration-line: underline;
      text-decoration-thickness: 1px;
      text-underline-offset: 0.2em;
    }

    .skip-link {
      position: absolute;
      inset-inline-start: -9999px;
      inset-block-start: 0.5rem;
      background: var(--surface);
      color: var(--ink);
      border: 1px solid var(--rule);
      padding: 0.5rem 0.875rem;
      border-radius: var(--r-slip);
      z-index: 200;
      text-decoration: none;
      font-weight: 600;
    }

    .skip-link:focus {
      inset-inline-start: 0.75rem;
    }

    .visually-hidden:where(:not(:focus-within, :active)) {
      position: absolute !important;
      clip-path: inset(50%) !important;
      overflow: hidden !important;
      inline-size: 1px !important;
      block-size: 1px !important;
      margin: -1px !important;
      padding: 0 !important;
      border: 0 !important;
      white-space: nowrap !important;
    }

    .wrap {
      max-inline-size: var(--wrap);
      margin-inline: auto;
      padding-inline: clamp(1.25rem, 3.5vw, 3.5rem);
    }

    .wrap-wide {
      max-inline-size: 100%;
      margin-inline: auto;
      padding-inline: clamp(1.25rem, 3.5vw, 3.5rem);
    }

    h1, h2, h3 {
      font-family: var(--font-display);
      margin: 0 0 0.45em;
      font-weight: 700;
      letter-spacing: -0.02em;
      line-height: 1.1;
      text-wrap: balance;
    }

    h1 {
      font-size: clamp(2.1rem, 1.4rem + 2.6vw, 3.45rem);
    }

    h2 {
      font-size: clamp(1.6rem, 1.2rem + 1.5vw, 2.35rem);
    }

    h3 {
      font-size: 1.125rem;
      font-weight: 600;
    }

    p {
      margin: 0 0 1em;
      text-wrap: pretty;
      max-inline-size: 62ch;
    }

    .lead {
      color: var(--muted);
      font-size: clamp(1rem, 0.95rem + 0.35vw, 1.125rem);
      max-inline-size: 54ch;
    }


    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      min-block-size: 2.75rem;
      padding-block: 0.5rem;
      padding-inline: 1.25rem;
      border-radius: var(--r-slip);
      font: inherit;
      font-size: 0.9375rem;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
      border: 1px solid transparent;
      transition: background-color 150ms ease-out, border-color 150ms ease-out, color 150ms ease-out, scale 150ms ease-out, translate 150ms ease-out;
    }

    @media (hover: hover) and (prefers-reduced-motion: no-preference) {
      .btn:hover:not(:disabled) {
        translate: 0 -1px;
      }
    }

    .btn:active {
      scale: 0.98;
      translate: 0 0;
    }

    .btn-primary {
      background: var(--action);
      color: var(--action-ink);
    }

    .btn-primary:hover {
      filter: brightness(1.06);
    }

    .btn-secondary {
      background: var(--surface);
      border-color: var(--rule);
      color: var(--ink);
    }

    .btn-secondary:hover {
      border-color: var(--action-text);
      background: var(--tray);
    }

    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 0.75rem;
      align-items: center;
    }

    .site-header {
      position: sticky;
      inset-block-start: 0;
      z-index: 50;
      background: var(--bg);
      border-block-end: 1px solid var(--rule);
      padding-block-start: env(safe-area-inset-top, 0px);
      transition: transform 0.22s ease-out;
    }

    @container scroll-state((scrolled: bottom) and (scrollable: top)) {
      .site-header {
        transform: translateY(-100%);
      }
    }

    .site-header.is-hidden:not(:focus-within) {
      transform: translateY(-100%);
    }

    .site-header.is-measuring * {
      transition: none !important;
    }

    .site-header:focus-within {
      transform: none;
    }

    .header-inner {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1.5rem;
      min-block-size: 4rem;
    }

    .header-inner > * {
      flex-shrink: 0;
      white-space: nowrap;
    }

    .site-logo {
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 1.2rem;
      letter-spacing: -0.02em;
      color: var(--ink);
      text-decoration: none;
    }

    .menu-button {
      anchor-name: --menu-button;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      min-block-size: 2.5rem;
      padding-inline: 0.875rem;
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-slip);
      color: var(--ink);
      font: inherit;
      font-size: 0.875rem;
      font-weight: 600;
      cursor: pointer;
      transition: border-color 150ms ease-out, scale 150ms ease-out;
    }

    .menu-button:hover {
      border-color: var(--ink);
    }

    .menu-button:active {
      scale: 0.97;
    }

    .header-actions {
      display: flex;
      align-items: center;
      gap: 0.6rem;
    }

    .theme-toggle-btn {
      inline-size: 2.5rem;
      block-size: 2.5rem;
      border-radius: var(--r-slip);
      border: 1px solid var(--rule);
      background: var(--surface);
      color: var(--ink);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      flex-shrink: 0;
      transition: background-color 150ms ease, border-color 150ms ease, scale 150ms ease;
    }

    .theme-toggle-btn:hover {
      background: var(--tray);
      border-color: var(--ink);
    }

    .theme-toggle-btn:active {
      scale: 0.96;
    }

    .theme-toggle-btn .theme-icon-sun {
      display: none;
    }

    :root:has(> head > meta[name="color-scheme"][content="dark"]) .theme-toggle-btn .theme-icon-sun {
      display: block;
    }

    :root:has(> head > meta[name="color-scheme"][content="dark"]) .theme-toggle-btn .theme-icon-moon {
      display: none;
    }

    .site-menu {
      position: fixed;
      inset: auto;
      inset-block-start: 4.5rem;
      inset-block-start: anchor(--menu-button bottom);
      inset-inline-end: clamp(1.25rem, 4vw, 2.5rem);
      inline-size: min(82dvw, 18rem);
      max-inline-size: calc(100dvw - 2rem);
      block-size: fit-content;
      max-block-size: calc(100dvh - 6rem);
      margin: 0.5rem 0 0;
      padding: 0.5rem;
      list-style: none;
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      box-shadow: 0 12px 28px rgba(0, 0, 0, 0.14);
      overflow: auto;
      transform-origin: top right;
      opacity: 0;
      transition-property: opacity, transform, display, overlay;
      transition-duration: 0.2s;
      transition-timing-function: ease-out;
      transition-behavior: allow-discrete;
    }

    @media (prefers-reduced-motion: no-preference) {
      .site-menu {
        transform: scale(0.95) translateY(-6px);
      }
    }

    @media (prefers-reduced-motion: reduce) {
      .site-menu {
        transition-duration: 0.1s;
      }
    }

    .site-menu:not(:is(:popover-open, .\:popover-open)) {
      display: none;
    }

    .site-menu:is(:popover-open, .\:popover-open) {
      display: grid;
      gap: 0.125rem;
      opacity: 1;
      transform: scale(1) translateY(0);

      @starting-style {
        opacity: 0;
        transform: scale(0.95) translateY(-6px);
      }
    }

    .site-menu a {
      display: block;
      padding: 0.625rem 0.875rem;
      color: var(--muted);
      text-decoration: none;
      font-size: 0.9375rem;
      border-radius: var(--r-slip);
      border-inline-start: 3px solid transparent;
      transition: color 150ms ease-out, background-color 150ms ease-out, border-color 150ms ease-out;
    }

    .site-menu a:hover,
    .site-menu a[aria-current="true"] {
      color: var(--ink);
      background: var(--tray);
    }

    .site-menu a[aria-current="true"] {
      font-weight: 600;
      border-inline-start-color: var(--action);
    }

    .site-menu .nav-cta {
      margin-block-start: 0.375rem;
      background: var(--action);
      color: var(--action-ink);
      text-align: center;
      font-weight: 600;
      border-inline-start: 0;
    }

    .site-menu .nav-cta:hover {
      filter: brightness(1.06);
      background: var(--action);
      color: var(--action-ink);
    }

    .site-menu .nav-track {
      margin-block-start: 0.375rem;
      text-align: center;
      font-weight: 600;
      color: var(--ink);
      border: 1px solid var(--action);
    }

    .site-header.is-wide .menu-button {
      display: none;
    }

    .site-header.is-wide .site-menu {
      position: static;
      display: flex;
      align-items: center;
      gap: 0.25rem;
      inline-size: auto;
      max-inline-size: none;
      block-size: auto;
      max-block-size: none;
      overflow: visible;
      margin: 0;
      padding: 0;
      border: 0;
      background: transparent;
      box-shadow: none;
      opacity: 1;
      transform: none;
      transition: none;
    }

    .site-header.is-wide .site-menu::backdrop {
      display: none;
    }

    .site-header.is-wide .site-menu a {
      padding: 0.5rem 0.75rem;
      font-size: 0.9rem;
      border-radius: 0;
      border-inline-start: 0;
      border-block-end: 2px solid transparent;
    }

    .site-header.is-wide .site-menu a:hover,
    .site-header.is-wide .site-menu a[aria-current="true"] {
      background: transparent;
      border-block-end-color: var(--action);
    }

    .site-header.is-wide .site-menu .nav-track {
      margin: 0 0 0 0.75rem;
      padding: 0.5rem 1rem;
      border-radius: var(--r-slip);
      border: 1px solid var(--action);
    }

    .site-header.is-wide .site-menu .nav-cta {
      margin: 0 0 0 0.25rem;
      padding: 0.5rem 1rem;
      border-radius: var(--r-slip);
      border-block-end: 0;
    }

    .site-menu .nav-cta[aria-current="true"],
    .site-header.is-wide .site-menu .nav-cta[aria-current="true"] {
      background: var(--action);
      color: var(--action-ink);
    }

    @media (forced-colors: active) {
      :root {
        --action: Highlight;
        --action-ink: HighlightText;
        --action-text: Highlight;
        --status: LinkText;
      }

      .site-menu a[aria-current="true"],
      .site-header.is-wide .site-menu a[aria-current="true"],
      .tablist button[role="tab"][aria-selected="true"]::after {
        border-color: Highlight;
      }
    }

    .hero {
      padding-block: clamp(2.75rem, 5.5vw, 4.5rem) clamp(3rem, 6vw, 5rem);
      border-block-end: 1px solid var(--rule);
    }

    .hero h1 {
      font-size: clamp(2.35rem, 1.4rem + 3.1vw, 3.9rem);
      line-height: 1.02;
      letter-spacing: -0.03em;
      max-inline-size: 16ch;
      margin-block-end: 0.4em;
    }

    .hero h1 > span {
      display: block;
    }

    .hero .lead {
      font-size: clamp(1.0625rem, 1rem + 0.35vw, 1.25rem);
      line-height: 1.55;
      max-inline-size: 44ch;
      margin-block-end: 1.75rem;
    }

    .hero-grid {
      display: grid;
      grid-template-columns: 1.04fr 0.96fr;
      gap: clamp(2rem, 5vw, 4rem);
      align-items: center;
    }

    @media (prefers-reduced-motion: no-preference) {
      @keyframes hero-reveal {
        from {
          opacity: 0;
          translate: 0 14px;
        }
      }

      @keyframes frame-settle {
        from {
          opacity: 0;
        }
      }

      @keyframes img-settle {
        from {
          scale: 1.06;
        }
      }

      .hero-copy > * {
        animation: hero-reveal 0.45s cubic-bezier(0.22, 1, 0.36, 1) backwards;
      }

      .hero-copy > :nth-child(1) { animation-delay: 0.04s; }
      .hero-copy > :nth-child(2) { animation-delay: 0.09s; }
      .hero-copy > :nth-child(3) { animation-delay: 0.14s; }
      .hero-copy > :nth-child(4) { animation-delay: 0.19s; }
      .hero-copy > :nth-child(n + 5) { animation-delay: 0.24s; }

      .hero-photo {
        animation: frame-settle 0.5s cubic-bezier(0.22, 1, 0.36, 1) 0.12s backwards;
      }

      .hero-photo img {
        animation: img-settle 0.5s cubic-bezier(0.22, 1, 0.36, 1) 0.12s backwards;
      }
    }

    .hero-trust {
      list-style: none;
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem 1.25rem;
      margin: 1.25rem 0 0;
      padding: 0;
      font-size: 0.9rem;
      font-weight: 500;
    }

    .hero-trust li {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
    }

    .hero-trust li::before {
      content: "";
      inline-size: 0.9rem;
      block-size: 0.9rem;
      background-color: var(--ok);
      mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3 8.5l3.2 3L13 4.5'/%3E%3C/svg%3E") no-repeat center / contain;
    }

    .hero-track {
      margin-block-start: 1.5rem;
      max-inline-size: 30rem;
    }

    .hero-track label {
      display: block;
      font-size: 0.875rem;
      color: var(--muted);
      margin-block-end: 0.4rem;
    }

    .hero-track-row {
      display: flex;
      gap: 0.5rem;
    }

    .hero-track input {
      flex: 1 1 auto;
      min-inline-size: 0;
      min-block-size: 2.75rem;
      padding: 0.5rem 0.75rem;
      font: inherit;
      font-size: max(1rem, 0.9375rem);
      color: var(--ink);
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-slip);
    }

    .hero-location {
      margin-block-start: 1.5rem;
      padding-block-start: 1rem;
      border-block-start: 1px solid var(--rule);
      font-size: 0.9rem;
      color: var(--muted);
      max-inline-size: 56ch;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem 0.75rem;
    }

    .hero-location-text {
      margin: 0;
      max-inline-size: none;
    }

    .hero-shop-name,
    .hero-landmark {
      display: block;
    }

    .hero-shop-name {
      color: var(--ink);
      font-weight: 600;
    }

    .hours-status-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      padding: 0.2rem 0.65rem;
      border-radius: var(--r-pill);
      font-size: 0.8125rem;
      font-weight: 600;
      line-height: 1.3;
      white-space: nowrap;
    }

    .hours-status-badge.is-open {
      background: var(--ok-bg);
      color: var(--ok);
      border: 1px solid color-mix(in srgb, var(--ok) 28%, transparent);
    }

    .hours-status-badge.is-closed {
      background: var(--tray);
      color: var(--muted);
      border: 1px solid var(--rule);
    }

    .hours-status-dot {
      inline-size: 0.45rem;
      block-size: 0.45rem;
      border-radius: 50%;
      background: currentColor;
      flex-shrink: 0;
    }

    .hero-photo {
      margin: 0;
      aspect-ratio: 4 / 3;
      background: var(--tray);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      overflow: hidden;
    }

    .hero-photo img {
      inline-size: 100%;
      block-size: 100%;
      object-fit: cover;
      object-position: 50% 56%;
      display: block;
    }

    @media (max-width: 900px) {
      .hero-grid {
        grid-template-columns: 1fr;
      }

      .hero-photo {
        aspect-ratio: 16 / 10;
      }
    }

    @media (max-width: 480px) {
      .hero .actions .btn {
        flex: 1 1 100%;
        justify-content: center;
      }
    }

    .slip-state {
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--status);
      background: var(--status-tint);
      padding: 0.2rem 0.65rem;
      border-radius: var(--r-pill);
    }

    /* Compact Services Section with View More Toggle */
    .services-band {
      background: var(--tray);
      padding-block: clamp(3.25rem, 6vw, 5rem);
      border-block-end: 1px solid var(--rule);
    }

    .services-toolbar {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-end;
      gap: 1.5rem;
      margin-block-end: 2rem;
    }

    .services-controls {
      display: flex;
      flex-wrap: wrap;
      gap: 1rem;
      align-items: center;
      min-inline-size: 0;
      max-inline-size: 100%;
    }

    .tablist {
      display: flex;
      gap: 0.25rem;
      overflow-x: auto;
      border-block-end: 1px solid var(--rule);
      max-inline-size: 100%;
    }

    .tablist button[role="tab"] {
      position: relative;
      flex: none;
      background: transparent;
      border: 0;
      padding: 0.55rem 0.9rem;
      font: inherit;
      font-size: 0.9375rem;
      font-weight: 500;
      color: var(--muted);
      cursor: pointer;
      white-space: nowrap;
      transition: color 150ms ease-out;
    }

    @media (max-width: 480px) {
      .tablist button[role="tab"] {
        padding-inline: 0.55rem;
        font-size: 0.9rem;
      }
    }

    .tablist button[role="tab"]:hover {
      color: var(--ink);
    }

    .tablist button[role="tab"][aria-selected="true"] {
      color: var(--action-text);
      font-weight: 600;
    }

    .tablist button[role="tab"][aria-selected="true"]::after {
      content: "";
      position: absolute;
      inset: auto 0 0;
      border-block-end: 2px solid var(--action);
    }

    .service-search {
      min-inline-size: 15.5rem;
      min-block-size: 2.5rem;
      padding: 0.45rem 0.75rem;
      font: inherit;
      font-size: 0.9rem;
      color: var(--ink);
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-slip);
    }

    .tab-panels {
      display: grid;
    }

    .tab-panel {
      grid-area: 1 / 1;
    }

    @media (prefers-reduced-motion: no-preference) {
      ::view-transition-old(service-panel),
      ::view-transition-new(service-panel) {
        animation-duration: 220ms;
        animation-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
      }

      .tab-panels {
        view-transition-name: service-panel;
      }
    }

    .service-sections {
      display: grid;
      gap: 2rem;
    }

    .service-group[hidden] {
      display: none;
    }

    .service-group-layout {
      display: grid;
      grid-template-columns: 230px 1fr;
      gap: 1.25rem 2.25rem;
      align-items: start;
      padding-block-start: 1.5rem;
      border-block-start: 1px solid var(--rule);
    }

    .service-group:first-child .service-group-layout {
      padding-block-start: 0;
      border-block-start: 0;
    }

    .service-group-meta h3 {
      margin: 0 0 0.3rem;
      font-size: 1.3rem;
    }

    .service-group-desc {
      margin: 0;
      font-size: 0.9rem;
      color: var(--muted);
    }

    .service-group-note {
      margin: 0.6rem 0 0;
      padding-inline-start: 0.6rem;
      border-inline-start: 2px solid var(--action);
      font-size: 0.875rem;
      color: var(--ink);
    }

    .service-grid {
      list-style: none;
      margin: 0;
      padding: 0;
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
      gap: 0.75rem;
    }

    .service-grid li[hidden] {
      display: none;
    }

    .service-tile {
      width: 100%;
      block-size: 100%;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 0.5rem;
      padding: 0.95rem 1rem;
      text-align: start;
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-slip);
      color: var(--ink);
      font: inherit;
      cursor: pointer;
      transition: border-color 150ms ease-out, background-color 150ms ease-out, box-shadow 150ms ease-out, scale 150ms ease-out;
    }

    .service-tile:hover {
      border-color: var(--action);
      box-shadow: 0 6px 16px rgba(0, 0, 0, 0.08);
    }

    .service-tile:active {
      scale: 0.985;
    }

    .service-tile[aria-pressed="true"] {
      border-color: var(--action);
      background: var(--action-tint);
    }

    .service-tile-top {
      display: flex;
      align-items: flex-start;
      gap: 0.6rem;
    }

    .service-tile-name {
      font-weight: 600;
      font-size: 0.95rem;
      line-height: 1.3;
    }

    .service-tile-icon {
      flex-shrink: 0;
      color: var(--action-text);
    }

    .service-tile-ask {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--action-text);
    }

    .service-tile-ask svg {
      transition: translate 150ms ease-out;
    }

    .service-tile:hover .service-tile-ask svg {
      translate: 3px 0;
    }

    .service-tile-hint {
      font-size: 0.8125rem;
      line-height: 1.4;
      color: var(--muted);
    }

    .service-tile-meta {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.35rem 0.75rem;
      margin-block-start: auto;
      padding-block-start: 0.35rem;
      border-block-start: 1px solid var(--rule);
      font-size: 0.8125rem;
    }

    .service-tile-price {
      font-weight: 600;
      color: var(--action-text);
      font-variant-numeric: tabular-nums;
    }

    .service-tile-price.is-diagnosis {
      font-weight: 500;
      color: var(--muted);
    }

    .service-tile-turnaround {
      display: inline-flex;
      align-items: center;
      gap: 0.3rem;
      color: var(--muted);
      font-size: 0.78rem;
      white-space: nowrap;
    }

    .service-tile-turnaround svg {
      flex-shrink: 0;
      color: var(--muted);
    }

    .services-price-note {
      margin: 1.35rem 0 0;
      font-size: 0.84rem;
      color: var(--muted);
      max-inline-size: none;
    }

    .services-more-wrap {
      margin-block-start: 1.75rem;
      display: flex;
      justify-content: center;
    }

    .services-more-wrap[hidden] {
      display: none;
    }

    @media (max-width: 820px) {
      .service-group-layout {
        grid-template-columns: 1fr;
        gap: 1rem;
      }
    }

    .no-results {
      margin-block-start: 1.5rem;
      padding: 1rem 1.25rem;
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-slip);
      color: var(--muted);
    }

    .no-results[hidden] {
      display: none;
    }

    /* Opposing Dual-Row Live-Sliding Recent Repairs Gallery */
    .showcase-band {
      padding-block: clamp(3.25rem, 6vw, 4.75rem);
      border-block-end: 1px solid var(--rule);
      overflow-x: clip;
    }

    .showcase-head {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-end;
      gap: 1.25rem;
      margin-block-end: 1.75rem;
    }

    .gallery-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
      gap: 1rem;
    }

    .repair-chip {
      margin: 0;
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      overflow: hidden;
      display: flex;
      flex-direction: column;
      transition: border-color 150ms ease-out;
    }

    .repair-chip:hover {
      border-color: var(--action);
    }

    .repair-thumb-btn {
      display: block;
      width: 100%;
      padding: 0;
      border: 0;
      background: var(--tray);
      aspect-ratio: 4 / 3;
      overflow: hidden;
      cursor: zoom-in;
    }

    .repair-thumb-btn img {
      inline-size: 100%;
      block-size: 100%;
      object-fit: cover;
      display: block;
    }

    .repair-chip-meta {
      padding: 0.7rem 0.8rem 0.8rem;
      display: grid;
      gap: 0.3rem;
      border-block-start: 1px solid var(--rule);
      flex: 1;
    }

    .repair-chip-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
    }

    .repair-chip-tag {
      font-size: 0.72rem;
      font-weight: 600;
      color: var(--status);
    }

    .repair-chip-platform {
      font-size: 0.7rem;
      font-weight: 600;
      padding: 0.12rem 0.48rem;
      border-radius: var(--r-pill);
      background: var(--tray);
      border: 1px solid var(--rule);
      color: var(--muted);
    }

    .repair-chip-title {
      font-size: 0.9rem;
      font-weight: 600;
      color: var(--ink);
      line-height: 1.25;
    }

    .repair-chip-stars {
      display: inline-flex;
      align-items: center;
      gap: 0.15rem;
      color: #d98200;
      font-size: 0.78rem;
      font-weight: 700;
    }

    .repair-chip-stars svg {
      inline-size: 0.85rem;
      block-size: 0.85rem;
    }

    .repair-chip-star-empty {
      color: var(--rule);
    }

    .repair-chip-quote {
      margin: 0.1rem 0 0;
      font-size: 0.8rem;
      line-height: 1.4;
      color: var(--muted);
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .repair-chip-author {
      margin-top: auto;
      padding-top: 0.3rem;
      font-size: 0.74rem;
      color: var(--ink);
      font-weight: 500;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.4rem;
    }

    .showcase-rating-pill {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      padding: 0.42rem 0.85rem;
      border-radius: var(--r-pill);
      background: var(--surface);
      border: 1px solid var(--rule);
      font-size: 0.84rem;
      font-weight: 600;
      color: var(--ink);
    }

    .dialog-social-box {
      padding: 0.75rem 0.9rem;
      border-radius: var(--r-slip);
      background: var(--tray);
      border: 1px solid var(--rule);
      display: grid;
      gap: 0.35rem;
    }

    /* Native Top-Layer Lightbox Dialog with Bump Pop & Interactive Zoom */
    dialog.photo-dialog {
      margin: auto;
      padding: 0;
      max-inline-size: min(94dvw, 880px);
      max-block-size: 92dvh;
      background: var(--surface);
      color: var(--ink);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      overflow: hidden;
      opacity: 0;
      transition-property: opacity, transform, display, overlay;
      transition-duration: 0.3s;
      transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
      transition-behavior: allow-discrete;
    }

    @media (prefers-reduced-motion: no-preference) {
      dialog.photo-dialog {
        transform: scale(0.86);
      }
    }

    @media (prefers-reduced-motion: reduce) {
      dialog.photo-dialog {
        transition-duration: 0.1s;
        transition-timing-function: ease-out;
      }
    }

    dialog.photo-dialog::backdrop {
      background-color: rgba(15, 18, 24, 0);
      transition-property: background-color, display, overlay;
      transition-duration: 0.24s;
      transition-timing-function: ease-out;
      transition-behavior: allow-discrete;
    }

    dialog.photo-dialog[open]:where(:not([data-closing])) {
      opacity: 1;
      transform: scale(1);

      @starting-style {
        opacity: 0;
        transform: scale(0.86);
      }
    }

    dialog.photo-dialog[open]:where(:not([data-closing]))::backdrop {
      background-color: rgba(15, 18, 24, 0.78);

      @starting-style {
        background-color: rgba(15, 18, 24, 0);
      }
    }

    .dialog-shell {
      display: grid;
      grid-template-columns: 1fr 280px;
      max-block-size: 92dvh;
    }

    .dialog-media {
      position: relative;
      background: var(--tray);
      display: grid;
      place-items: center;
      overflow: hidden;
      user-select: none;
      touch-action: none;
    }

    .dialog-media img {
      max-inline-size: 100%;
      max-block-size: 82dvh;
      inline-size: auto;
      block-size: auto;
      object-fit: contain;
      display: block;
      cursor: zoom-in;
      transform-origin: center center;
      transition: transform 200ms cubic-bezier(0.22, 1, 0.36, 1);
      will-change: transform;
    }

    .dialog-media.is-zoomed img {
      cursor: grab;
    }

    .dialog-media.is-dragging img {
      cursor: grabbing;
      transition: none;
    }

    .dialog-zoom-bar {
      position: absolute;
      inset-block-end: 0.85rem;
      inset-inline-start: 50%;
      transform: translateX(-50%);
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      padding: 0.3rem 0.45rem;
      border-radius: 999px;
      background: rgba(15, 18, 24, 0.78);
      backdrop-filter: blur(8px);
      border: 1px solid rgba(255, 255, 255, 0.14);
      color: #ffffff;
      z-index: 2;
    }

    .dialog-zoom-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-inline-size: 32px;
      min-block-size: 32px;
      padding: 0 0.5rem;
      border: 0;
      border-radius: 999px;
      background: transparent;
      color: #ffffff;
      font-size: 0.85rem;
      font-weight: 600;
      cursor: pointer;
      transition: background-color 140ms ease;
    }

    .dialog-zoom-btn:hover:not(:disabled) {
      background: rgba(255, 255, 255, 0.16);
    }

    .dialog-zoom-btn:disabled {
      opacity: 0.4;
      cursor: not-allowed;
    }

    .dialog-zoom-level {
      font-family: var(--font-body);
      font-variant-numeric: tabular-nums slashed-zero;
      font-size: 0.78rem;
      min-inline-size: 3.1rem;
      text-align: center;
      color: rgba(255, 255, 255, 0.92);
    }

    .dialog-info {
      padding: 1.5rem;
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      border-inline-start: 1px solid var(--rule);
    }

    .dialog-info .actions {
      margin-block-start: auto;
    }

    /* Inquiry Confirmation Greeting Popup Dialog */
    dialog.inquiry-success-dialog {
      margin: auto;
      padding: 0;
      inline-size: min(calc(100dvw - 2rem), 440px);
      background: var(--surface);
      color: var(--ink);
      border: 1px solid var(--rule);
      border-block-start: 4px solid var(--action);
      border-radius: var(--r-panel);
      overflow: hidden;
      opacity: 0;
      box-shadow: 0 24px 60px -16px rgba(15, 18, 24, 0.38);
      transition-property: opacity, transform, display, overlay;
      transition-duration: 0.28s;
      transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
      transition-behavior: allow-discrete;
    }

    @media (prefers-reduced-motion: no-preference) {
      dialog.inquiry-success-dialog {
        transform: translateY(10px) scale(0.92);
      }
    }

    @media (prefers-reduced-motion: reduce) {
      dialog.inquiry-success-dialog {
        transition-duration: 0.1s;
        transition-timing-function: ease-out;
      }
    }

    dialog.inquiry-success-dialog::backdrop {
      background-color: rgba(15, 18, 24, 0);
      backdrop-filter: blur(0px);
      transition-property: background-color, backdrop-filter, display, overlay;
      transition-duration: 0.24s;
      transition-timing-function: ease-out;
      transition-behavior: allow-discrete;
    }

    dialog.inquiry-success-dialog[open]:where(:not([data-closing])) {
      opacity: 1;
      transform: translateY(0) scale(1);

      @starting-style {
        opacity: 0;
        transform: translateY(10px) scale(0.92);
      }
    }

    dialog.inquiry-success-dialog[open]:where(:not([data-closing]))::backdrop {
      background-color: rgba(15, 18, 24, 0.66);
      backdrop-filter: blur(4px);

      @starting-style {
        background-color: rgba(15, 18, 24, 0);
        backdrop-filter: blur(0px);
      }
    }

    .inquiry-modal-body {
      padding: 1.5rem;
      display: flex;
      flex-direction: column;
      gap: 1.1rem;
    }

    .inquiry-modal-head {
      display: grid;
      justify-items: center;
      gap: 0.45rem;
      text-align: center;
    }

    .inquiry-modal-badge {
      inline-size: 40px;
      block-size: 40px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: light-dark(#dcfce7, #0c3524);
      color: light-dark(#15803d, #86efac);
    }

    .inquiry-modal-badge svg {
      inline-size: 20px;
      block-size: 20px;
    }

    @media (prefers-reduced-motion: no-preference) {
      @keyframes badge-pop {
        from { opacity: 0; scale: 0.4; }
        70% { scale: 1.08; }
      }

      dialog.inquiry-success-dialog[open] .inquiry-modal-badge {
        animation: badge-pop 400ms cubic-bezier(0.22, 1, 0.36, 1) 120ms backwards;
      }

      dialog.inquiry-success-dialog[open] .inquiry-modal-badge svg {
        animation: badge-pop 300ms cubic-bezier(0.22, 1, 0.36, 1) 260ms backwards;
      }
    }

    .inquiry-modal-title {
      font-family: var(--font-display);
      font-size: 1.25rem;
      line-height: 1.25;
      margin: 0;
      color: var(--ink);
    }

    .inquiry-modal-greeting {
      margin: 0;
      font-size: 0.92rem;
      line-height: 1.55;
      color: var(--muted);
    }

    @media (min-width: 480px) {
      .inquiry-modal-head {
        grid-template-columns: auto 1fr;
        justify-items: start;
        align-items: center;
        column-gap: 0.85rem;
        text-align: start;
      }

      .inquiry-modal-badge {
        grid-row: span 2;
        align-self: start;
      }
    }

    .inquiry-modal-ref {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.7rem 0.9rem;
      border-radius: var(--r-control);
      background: var(--tray);
      border: 1px solid var(--rule);
    }

    .inquiry-modal-ref-label {
      display: block;
      font-size: 0.74rem;
      color: var(--muted);
    }

    .inquiry-modal-ref-code {
      font-family: var(--font-body);
      font-variant-numeric: tabular-nums slashed-zero;
      font-size: 1rem;
      font-weight: 700;
      color: var(--ink);
      letter-spacing: 0.03em;
      overflow-wrap: anywhere;
    }

    .inquiry-modal-copy {
      min-height: 36px;
      padding: 0.35rem 0.8rem;
      font-size: 0.82rem;
      flex: none;
    }

    .inquiry-modal-actions {
      display: flex;
      flex-direction: column-reverse;
      gap: 0.6rem;
    }

    .inquiry-modal-actions .btn {
      justify-content: center;
    }

    @media (min-width: 480px) {
      .inquiry-modal-actions {
        flex-direction: row;
        justify-content: flex-end;
      }
    }

    @media (max-width: 720px) {
      .dialog-shell {
        grid-template-columns: 1fr;
      }

      .dialog-media img {
        max-block-size: 52dvh;
      }

      .dialog-info {
        border-inline-start: 0;
        border-block-start: 1px solid var(--rule);
      }
    }

    /* Workflow Rail */
    .workflow-band {
      padding-block: clamp(3rem, 5.5vw, 4.75rem);
      border-block-end: 1px solid var(--rule);
    }

    .rail-wrap {
      position: relative;
      margin-block-start: 2rem;
    }

    .rail-line {
      position: absolute;
      background: var(--rule);
      inset-block: 1rem 0;
      inset-inline-start: calc(1rem - 1px);
      inline-size: 2px;
    }

    .rail-progress {
      block-size: 100%;
      background: var(--action);
      transform-origin: 50% 0;
    }

    @media (min-width: 860px) {
      .rail-line {
        inset-block: 1rem auto;
        inset-inline: 0;
        inline-size: auto;
        block-size: 2px;
      }

      .rail-progress {
        transform-origin: 0 50%;
      }
    }

    .workflow-steps {
      list-style: none;
      margin: 0;
      padding: 0;
      display: grid;
      gap: 1.5rem;
      position: relative;
    }

    .workflow-step {
      position: relative;
      display: grid;
      gap: 0.4rem;
      align-content: start;
      padding-inline-start: 3rem;
    }

    .workflow-step .step-badge {
      position: absolute;
      inset-block-start: 0;
      inset-inline-start: 0;
    }

    /* Masks the rail past the last badge so the line ends at step 5. */
    .workflow-step:last-child::before {
      content: "";
      position: absolute;
      inset-block: 2rem 0;
      inset-inline-start: 0;
      inline-size: 2rem;
      background: var(--bg);
    }

    @media (min-width: 860px) {
      .workflow-steps {
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 1.75rem;
      }

      .workflow-step {
        padding-inline-start: 0;
      }

      .workflow-step .step-badge {
        position: static;
      }

      .workflow-step:last-child::before {
        inset-block: calc(1rem - 1px) auto;
        block-size: 4px;
        inset-inline: 2rem 0;
        inline-size: auto;
      }
    }

    .step-badge {
      inline-size: 2rem;
      block-size: 2rem;
      border-radius: var(--r-pill);
      background: var(--surface);
      border: 2px solid var(--action);
      color: var(--action-text);
      font-family: var(--font-body);
      font-variant-numeric: tabular-nums slashed-zero;
      font-size: 0.875rem;
      font-weight: 500;
      display: grid;
      place-items: center;
    }

    .workflow-step h3 {
      margin: 0.35rem 0 0;
    }

    @media (max-width: 859.98px) {
      .workflow-step h3 {
        margin-block-start: 0.25rem;
      }
    }

    .workflow-step p {
      margin: 0;
      font-size: 0.92rem;
      color: var(--muted);
    }

    /* Track Repair Section */
    .track-band {
      padding-block: clamp(3.5rem, 6vw, 5.25rem);
      border-block-end: 1px solid var(--rule);
    }

    .track-stage {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: clamp(2rem, 3.5vw, 2.75rem);
    }

    .track-search-wrap {
      inline-size: 100%;
      max-inline-size: 680px;
    }

    .track-search-form {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }

    .track-search-row {
      display: flex;
      gap: 0.65rem;
      align-items: stretch;
    }

    .track-input-wrap {
      position: relative;
      flex: 1 1 auto;
      min-inline-size: 0;
    }

    .track-search-icon {
      position: absolute;
      inset-block: 0;
      inset-inline-start: 0.95rem;
      display: inline-flex;
      align-items: center;
      color: var(--muted);
      pointer-events: none;
    }

    .track-input-wrap input {
      inline-size: 100%;
      min-block-size: 3rem;
      padding-block: 0.65rem;
      padding-inline: 2.75rem 1rem;
      font: inherit;
      font-size: max(1rem, 0.95rem);
      color: var(--ink);
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      box-sizing: border-box;
    }

    .track-input-wrap input:focus-visible {
      outline: 2px solid var(--action-text);
      outline-offset: 2px;
      border-color: var(--action-text);
    }

    .track-input-wrap input:is(:user-invalid, .user-invalid-fallback, [aria-invalid="true"]) {
      border-color: var(--danger);
      background-color: var(--danger-bg);
    }

    .track-search-form:has(#track-not-found[hidden]):has(input:is(:user-invalid, .user-invalid-fallback, [aria-invalid="true"])) #err-track {
      display: block;
    }

    .track-search-btn {
      min-block-size: 3rem;
      padding-inline: 1.75rem;
      border-radius: var(--r-panel);
      flex-shrink: 0;
    }

    @media (max-width: 560px) {
      .track-search-row {
        flex-direction: column;
      }

      .track-search-btn {
        inline-size: 100%;
      }
    }

    .track-hero {
      text-align: center;
      display: flex;
      flex-direction: column;
      align-items: center;
      max-inline-size: 540px;
    }

    .track-hero h2 {
      font-size: clamp(1.95rem, 1.4rem + 2vw, 2.75rem);
      margin: 0;
    }

    .track-hero-lead {
      margin: 0.75rem 0 0;
      color: var(--muted);
      font-size: clamp(0.95rem, 0.9rem + 0.25vw, 1.05rem);
      line-height: 1.55;
      max-inline-size: 46ch;
    }

    .track-hero-lead strong {
      color: var(--ink);
      font-weight: 600;
    }

    .track-hero-note {
      margin: 0.65rem 0 0;
      font-size: 0.82rem;
      color: var(--muted);
    }

    .track-highlights {
      inline-size: 100%;
      margin: 0;
      padding: 0;
      list-style: none;
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 0 1.5rem;
    }

    @media (max-width: 900px) {
      .track-highlights {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }

    @media (max-width: 520px) {
      .track-highlights {
        grid-template-columns: 1fr;
      }
    }

    .track-card {
      border-block-start: 1px solid var(--rule);
      padding-block: 1rem;
    }

    .track-card h3 {
      margin: 0;
      font-size: 0.98rem;
      line-height: 1.3;
    }

    .track-card p {
      margin: 0.3rem 0 0;
      font-size: 0.88rem;
      line-height: 1.5;
      color: var(--muted);
    }

    /* Visit & Shop Info */
    .visit-band {
      padding-block: clamp(3.5rem, 6.5vw, 5.25rem);
      border-block-end: 1px solid var(--rule);
    }

    .visit-grid {
      display: grid;
      grid-template-columns: 1.05fr 0.95fr;
      gap: clamp(2rem, 5vw, 4.5rem);
      align-items: start;
    }

    .commitments {
      list-style: none;
      margin: 1.5rem 0 0;
      padding: 0;
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 0.75rem;
    }

    @media (max-width: 480px) {
      .commitments {
        grid-template-columns: 1fr;
      }
    }

    .commitments li {
      padding: 1rem 1.1rem;
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      display: grid;
      align-content: start;
      gap: 0.3rem;
    }

    .commitment-icon {
      color: var(--action-text);
      margin-block-end: 0.25rem;
    }

    .warranty-line {
      display: flex;
      gap: 0.5rem;
      align-items: flex-start;
      margin: 1rem 0 0;
      font-size: 0.92rem;
      color: var(--muted);
    }

    .warranty-line svg {
      flex-shrink: 0;
      color: var(--ok);
      margin-block-start: 0.1rem;
    }

    .warranty-line strong {
      color: var(--ink);
    }

    .commitments strong {
      font-size: 1rem;
    }

    .commitments span {
      font-size: 0.92rem;
      color: var(--muted);
    }

    .shop-card {
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      overflow: hidden;
    }

    .shop-photo {
      margin: 0;
      aspect-ratio: 5 / 4;
      background: var(--tray);
      border-block-end: 1px solid var(--rule);
      overflow: hidden;
    }

    .shop-photo img {
      inline-size: 100%;
      block-size: 100%;
      object-fit: cover;
      object-position: 50% 50%;
      display: block;
    }

    .shop-card-body {
      padding: clamp(1.35rem, 3vw, 2rem);
    }

    .facts {
      display: grid;
      gap: 1rem;
      margin: 1.25rem 0 0;
    }

    .facts > div {
      display: grid;
      gap: 0.2rem;
      padding-block-end: 0.85rem;
      border-block-end: 1px solid var(--rule);
    }

    .facts > div:last-child {
      padding-block-end: 0;
      border-block-end: 0;
    }

    .facts dt {
      font-size: 0.875rem;
      color: var(--muted);
    }

    .facts dd {
      margin: 0;
      font-weight: 500;
    }

    .facts a {
      color: var(--ink);
      text-decoration: none;
      border-bottom: 1px solid var(--rule);
    }

    .facts a:hover {
      color: var(--action-text);
      border-bottom-color: var(--action-text);
    }

    @media (max-width: 860px) {
      .visit-grid {
        grid-template-columns: 1fr;
      }

      .shop-photo {
        aspect-ratio: 16 / 10;
      }
    }

    /* Customer Ratings & Reviews Band */
    .reviews-band {
      padding-block: clamp(3rem, 5.5vw, 4.5rem);
      border-block-end: 1px solid var(--rule);
    }

    .reviews-head {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-end;
      gap: 1.25rem 2rem;
      margin-block-end: 2rem;
    }

    .reviews-head h2 {
      margin: 0;
    }

    .reviews-summary {
      display: inline-flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.65rem 1rem;
      border: 1px solid var(--rule);
      border-radius: 999px;
      background: var(--surface);
      font-size: 0.9375rem;
    }

    .reviews-summary-score {
      font-weight: 700;
      font-size: 1.05rem;
      color: var(--ink);
    }

    .reviews-summary-count {
      color: var(--muted);
      font-size: 0.875rem;
    }

    .review-stars {
      display: inline-flex;
      align-items: center;
      gap: 0.15rem;
      color: light-dark(#b45309, #f5a614);
    }

    .review-stars svg {
      width: 1rem;
      height: 1rem;
      flex-shrink: 0;
    }

    .review-star-empty {
      color: var(--rule);
    }

    .reviews-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 1.25rem;
    }

    .satisfaction-carousel {
      --review-gap: 1.25rem;
      --review-width: 100%;
    }

    .satisfaction-grid.satisfaction-carousel-track {
      display: flex;
      gap: var(--review-gap);
      overflow-x: auto;
      overscroll-behavior-x: contain;
      scroll-snap-type: x mandatory;
    }

    .satisfaction-carousel-slide {
      display: flex;
      flex: 0 0 var(--review-width);
      min-inline-size: 0;
      scroll-snap-align: start;
    }

    .satisfaction-carousel-slide > .satisfaction-card {
      inline-size: 100%;
    }

    @media (min-width: 640px) {
      .satisfaction-carousel {
        --review-width: calc((100% - var(--review-gap)) / 2);
      }
    }

    @media (min-width: 1024px) {
      .satisfaction-carousel {
        --review-width: calc((100% - 2 * var(--review-gap)) / 3);
      }
    }

    .satisfaction-carousel-controls:not([hidden]),
    .satisfaction-carousel-markers {
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .satisfaction-carousel-controls {
      gap: clamp(0.25rem, 1vw, 0.75rem);
      margin-block-end: 0.75rem;
    }

    .satisfaction-carousel-controls button {
      display: grid;
      place-items: center;
      min-block-size: 44px;
      border-radius: var(--r-pill);
      color: var(--ink);
      cursor: pointer;
    }

    .satisfaction-carousel-arrow {
      inline-size: 44px;
      border: 1px solid var(--rule);
      background: var(--surface);
    }

    .satisfaction-carousel-arrow[aria-disabled="true"] {
      color: var(--muted);
      background: var(--tray);
      opacity: 0.65;
      cursor: default;
    }

    .satisfaction-carousel-arrow:not([aria-disabled="true"]):hover {
      border-color: var(--action-text);
      color: var(--action-text);
    }

    .satisfaction-carousel-markers button {
      inline-size: 30px;
      padding: 0;
      border: 0;
      background: transparent;
    }

    .satisfaction-carousel-markers button[hidden] {
      display: none;
    }

    .satisfaction-carousel-markers button::before {
      content: "";
      inline-size: 8px;
      block-size: 8px;
      border: 1px solid var(--muted);
      border-radius: var(--r-pill);
    }

    .satisfaction-carousel-markers button[aria-current="true"]::before {
      inline-size: 20px;
      border-color: var(--action-text);
      background: var(--action-text);
    }

    .satisfaction-carousel :is(button, .satisfaction-carousel-track):focus-visible {
      outline: 2px solid var(--action-text);
      outline-offset: -2px;
    }

    @media (prefers-reduced-motion: no-preference) {
      .satisfaction-carousel-track {
        scroll-behavior: smooth;
      }

      @supports (animation-timeline: view()) and (animation-range: entry) {
        .satisfaction-carousel-track {
          padding-block-end: 6px;
        }

        .satisfaction-carousel-slide > .satisfaction-card {
          animation: satisfaction-card-arrive auto linear both;
          animation-timeline: view(inline);
          animation-range: entry;
        }

        @keyframes satisfaction-card-arrive {
          from { translate: 0 6px; }
          to { translate: 0 0; }
        }
      }
    }

    #reviews .satisfaction-header {
      flex-direction: row;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: flex-end;
      text-align: start;
      gap: 1rem 2rem;
    }

    #reviews .satisfaction-summary {
      margin: 0;
      flex-direction: row;
      align-items: center;
      gap: 0.6rem;
    }

    #reviews .satisfaction-empty {
      margin-inline: 0;
    }

    #reviews .satisfaction-footer-cta {
      justify-content: flex-start;
      flex-wrap: wrap;
      gap: 0.75rem;
    }

    .review-card {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: 1rem;
      padding: 1.35rem;
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      background: var(--surface);
      transition: transform 220ms cubic-bezier(0.22, 1, 0.36, 1), border-color 180ms ease-out, box-shadow 220ms ease-out;
    }

    .review-card:hover {
      transform: translateY(-4px);
      border-color: var(--action);
      box-shadow: 0 12px 26px -14px rgba(15, 18, 24, 0.28);
    }

    .review-quote {
      margin: 0;
      color: var(--ink);
      font-size: 0.96rem;
      line-height: 1.6;
    }

    .review-meta {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 0.75rem;
      padding-block-start: 0.85rem;
      border-block-start: 1px solid var(--rule);
      font-size: 0.84rem;
      color: var(--muted);
    }

    .review-author-wrap {
      display: flex;
      align-items: center;
      gap: 0.65rem;
      min-width: 0;
    }

    .review-avatar {
      flex: 0 0 38px;
      inline-size: 38px;
      block-size: 38px;
      border-radius: 50%;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-family: var(--font-display);
      font-size: 0.9rem;
      font-weight: 700;
      letter-spacing: 0.02em;
      border: 1.5px solid transparent;
      user-select: none;
    }

    .review-avatar.av-0 { background: light-dark(#fef3c7, #422b09); color: light-dark(#92400e, #fcd34d); border-color: light-dark(#fde68a, #78480f); }
    .review-avatar.av-1 { background: light-dark(#dcfce7, #0c3524); color: light-dark(#166534, #86efac); border-color: light-dark(#bbf7d0, #165e3d); }
    .review-avatar.av-2 { background: light-dark(#e0f2fe, #0c2d48); color: light-dark(#075985, #7dd3fc); border-color: light-dark(#bae6fd, #164e78); }
    .review-avatar.av-3 { background: light-dark(#ffedd5, #431c0a); color: light-dark(#9a3412, #fdba74); border-color: light-dark(#fed7aa, #7c3513); }
    .review-avatar.av-4 { background: light-dark(#f3e8ff, #2f184b); color: light-dark(#6b21a8, #d8b4fe); border-color: light-dark(#e9d5ff, #532a82); }
    .review-avatar.av-5 { background: light-dark(#fce7f3, #4a122c); color: light-dark(#9d174d, #f9a8d4); border-color: light-dark(#fbcfe8, #7e1f4d); }

    .review-author-info {
      display: flex;
      flex-direction: column;
      gap: 0.1rem;
      min-width: 0;
    }

    .review-author {
      font-weight: 600;
      color: var(--ink);
      line-height: 1.2;
    }

    .review-device {
      font-size: 0.78rem;
      color: var(--muted);
      line-height: 1.25;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .review-date {
      flex-shrink: 0;
      font-size: 0.78rem;
      color: var(--muted);
    }

    .reviews-empty {
      padding: 1.35rem 1.5rem;
      border: 1px dashed var(--rule);
      border-radius: var(--r-panel);
      color: var(--muted);
      font-size: 0.95rem;
    }

    .hero-rating-link {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      margin-block-start: 0.9rem;
      font-size: 0.9rem;
      font-weight: 500;
      color: var(--ink);
      text-decoration: none;
    }

    .hero-rating-link:hover {
      color: var(--action-text);
    }

    /* FAQ Band */
    .faq-band {
      padding-block: clamp(3rem, 5.5vw, 4.5rem);
      border-block-end: 1px solid var(--rule);
    }

    .faq-grid {
      display: grid;
      grid-template-columns: 0.78fr 1.22fr;
      gap: clamp(2rem, 4.5vw, 4rem);
      align-items: start;
    }

    @media (max-width: 919px) {
      .faq-grid {
        grid-template-columns: 1fr;
      }
    }

    /* Closing Split: Send an Inquiry + Find Our Shop */
    .closing-band {
      padding-block: clamp(3.5rem, 6.5vw, 5.25rem);
      border-block-end: 1px solid var(--rule);
    }

    .closing-grid {
      display: grid;
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      gap: clamp(1.5rem, 3vw, 2.25rem);
      align-items: stretch;
    }

    @media (max-width: 919px) {
      .closing-grid {
        grid-template-columns: 1fr;
      }
    }

    .faq-list {
      margin-block-start: 1.5rem;
      border-block-start: 1px solid var(--rule);
    }

    .faq-list details {
      border-block-end: 1px solid var(--rule);
    }

    .faq-list summary {
      list-style: none;
      cursor: pointer;
      padding-block: 1.1rem;
      font-weight: 600;
      font-size: 1rem;
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    .faq-list summary::-webkit-details-marker {
      display: none;
    }

    .faq-list summary::before {
      content: "";
      inline-size: 0.95rem;
      block-size: 0.95rem;
      flex-shrink: 0;
      background-color: var(--action-text);
      mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='black' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 6l4 4 4-4'/%3E%3C/svg%3E") no-repeat center / contain;
      rotate: -90deg;
    }

    .faq-list summary:dir(rtl)::before {
      rotate: 90deg;
    }

    .faq-list details[open] > summary::before {
      rotate: 0deg;
    }

    .faq-list details::details-content {
      interpolate-size: allow-keywords;
      overflow: clip;
      contain: layout;
    }

    .faq-list details:not([open])::details-content {
      block-size: 0;
    }

    .faq-list .faq-body {
      padding: 0 0 1.15rem 1.7rem;
      color: var(--muted);
      font-size: 0.9375rem;
    }

    .faq-list .faq-body p {
      margin: 0;
    }

    @media (prefers-reduced-motion: no-preference) {
      .faq-list summary::before {
        transition: rotate 0.2s ease;
      }

      .faq-list details::details-content {
        transition: block-size, content-visibility, display;
        transition-duration: 0.24s;
        transition-timing-function: ease-in-out;
        transition-behavior: allow-discrete;
      }
    }

    .inquiry-panel {
      background: var(--surface);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      padding: clamp(1.75rem, 3.2vw, 2.5rem);
      display: flex;
      flex-direction: column;
      gap: 1.35rem;
    }

    .inquiry-panel-head h2 {
      margin: 0 0 0.45rem;
      font-size: clamp(1.65rem, 2.6vw, 2.1rem);
      line-height: 1.15;
    }

    .inquiry-panel-head p {
      margin: 0;
      color: var(--muted);
      font-size: 0.95rem;
      line-height: 1.5;
    }

    .inquiry-form-grid {
      display: grid;
      gap: 0.95rem;
    }

    .inquiry-form-grid[hidden] {
      display: none;
    }

    .inquiry-form-actions {
      display: flex;
      justify-content: flex-end;
      padding-block-start: 0.35rem;
    }

    .inquiry-privacy-note {
      margin: 0;
      font-size: 0.78rem;
      line-height: 1.45;
      color: var(--muted);
      max-inline-size: none;
    }

    .map-card {
      position: relative;
      background: var(--tray);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      min-block-size: 560px;
      overflow: clip;
      display: flex;
      flex-direction: column;
    }

    .map-frame {
      position: relative;
      flex: 1 1 auto;
      min-block-size: 320px;
    }

    .map-frame iframe {
      position: absolute;
      inset: 0;
      display: block;
      inline-size: 100%;
      block-size: 100%;
      border: 0;
    }

    .map-view-switch {
      position: absolute;
      inset-block-start: 1rem;
      inset-inline-start: 1rem;
      z-index: 2;
      display: inline-flex;
      background: var(--surface);
      background: color-mix(in srgb, var(--surface) 92%, transparent);
      backdrop-filter: blur(6px);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      padding: 3px;
      gap: 2px;
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
    }

    .map-view-btn {
      font: inherit;
      font-size: 0.8rem;
      font-weight: 600;
      color: var(--muted);
      background: transparent;
      border: 0;
      border-radius: var(--r-slip);
      min-block-size: 2.25rem;
      padding: 0.35rem 0.8rem;
      cursor: pointer;
    }

    .map-view-btn[aria-pressed="true"] {
      background: var(--action);
      color: var(--action-ink);
    }

    .map-pin-badge {
      position: absolute;
      inset-block-start: 1rem;
      inset-inline-end: 1rem;
      z-index: 2;
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      padding: 0.45rem 0.85rem;
      border-radius: var(--r-panel);
      background: var(--surface);
      background: color-mix(in srgb, var(--surface) 92%, transparent);
      backdrop-filter: blur(6px);
      border: 1px solid var(--rule);
      font-size: 0.82rem;
      font-weight: 600;
      color: var(--ink);
      pointer-events: none;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.16);
    }

    .map-pin-dot {
      inline-size: 8px;
      block-size: 8px;
      border-radius: 50%;
      background: var(--ok);
      flex-shrink: 0;
    }

    .map-floating-bar {
      position: absolute;
      inset-block-end: 1rem;
      inset-inline-start: 1rem;
      inset-inline-end: 5rem;
      z-index: 2;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.65rem 1rem;
      padding: 0.75rem 1rem;
      border-radius: var(--r-panel);
      background: var(--surface);
      background: color-mix(in srgb, var(--surface) 94%, transparent);
      backdrop-filter: blur(6px);
      border: 1px solid var(--rule);
      box-shadow: 0 6px 20px rgba(0, 0, 0, 0.14);
      font-size: 0.85rem;
    }

    .map-floating-address {
      color: var(--ink);
      font-weight: 500;
      line-height: 1.35;
    }

    .map-phones {
      display: flex;
      flex-wrap: wrap;
      gap: 0 1rem;
      margin-top: 0.15rem;
    }

    .map-phones a {
      display: inline-flex;
      align-items: center;
      min-block-size: 2.75rem;
      color: var(--ink);
      font-weight: 600;
      text-decoration: underline;
      text-underline-offset: 0.2em;
    }

    .map-floating-actions {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }

    .map-floating-actions .btn {
      padding: 0.45rem 0.85rem;
      min-block-size: 2.35rem;
      font-size: 0.82rem;
    }

    .map-zoom-controls {
      position: absolute;
      inset-block-end: 1rem;
      inset-inline-end: 1rem;
      z-index: 2;
      display: flex;
      flex-direction: column;
      background: var(--surface);
      background: color-mix(in srgb, var(--surface) 94%, transparent);
      backdrop-filter: blur(6px);
      border: 1px solid var(--rule);
      border-radius: var(--r-panel);
      overflow: clip;
      box-shadow: 0 6px 18px rgba(0, 0, 0, 0.14);
    }

    .map-zoom-btn {
      inline-size: 2.75rem;
      block-size: 2.75rem;
      display: grid;
      place-items: center;
      border: 0;
      background: transparent;
      color: var(--ink);
      font-size: 1.2rem;
      font-weight: 600;
      line-height: 1;
      cursor: pointer;
    }

    .map-zoom-btn + .map-zoom-btn {
      border-block-start: 1px solid var(--rule);
    }

    .map-zoom-btn:hover {
      background: var(--tray);
    }

    @media (pointer: coarse) {
      .map-view-btn,
      .map-floating-actions .btn {
        min-block-size: 2.75rem;
      }
    }

    @media (max-width: 919px) {
      .map-card {
        min-block-size: 420px;
      }
    }

    @media (max-width: 560px) {
      .map-pin-badge {
        display: none;
      }

      .map-zoom-controls {
        inset-block-start: 1rem;
        inset-block-end: auto;
      }

      .map-floating-bar {
        position: static;
        inset: auto;
        border-radius: 0;
        border-inline: 0;
        border-block-end: 0;
        box-shadow: none;
      }
    }

    .btn-full {
      width: 100%;
      justify-content: center;
    }

    .form-stack {
      display: grid;
      gap: 1.25rem;
      margin-block-start: 1.15rem;
    }

    .form-section {
      border: 0;
      margin: 0;
      padding: 0;
      display: grid;
      gap: 0.9rem;
    }

    .form-section + .form-section {
      border-block-start: 1px solid var(--rule);
      padding-block-start: 1.15rem;
    }

    .form-section legend {
      padding: 0;
      margin-block-end: 0.65rem;
      font-size: 0.85rem;
      font-family: var(--font-body);
      font-variant-numeric: tabular-nums slashed-zero;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      font-weight: 600;
      color: var(--action-text);
    }

    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 0.9rem;
    }

    @media (max-width: 600px) {
      .form-row {
        grid-template-columns: 1fr;
      }
    }

    .form-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 1.15rem;
      margin-block-start: 1.5rem;
    }

    .form-grid .full {
      grid-column: 1 / -1;
    }

    @media (max-width: 600px) {
      .form-grid {
        grid-template-columns: 1fr;
      }
    }

    .field {
      display: flex;
      flex-direction: column;
    }

    .field[hidden] {
      display: none;
    }

    .field label {
      display: block;
      font-size: 0.875rem;
      font-weight: 600;
      margin-block-end: 0.4rem;
    }

    .field input,
    .field select,
    .field textarea {
      width: 100%;
      min-block-size: 2.75rem;
      padding: 0.55rem 0.75rem;
      font: inherit;
      font-size: 0.9375rem;
      color: var(--ink);
      background: var(--bg);
      border: 1px solid var(--rule);
      border-radius: var(--r-slip);
      transition: border-color 150ms ease-out, box-shadow 150ms ease-out;
    }

    /* 0.85 keeps placeholder text at 4.5:1 or better on the field background. */
    .field :is(input, textarea)::placeholder,
    .hero-track input::placeholder,
    .track-input-wrap input::placeholder,
    .service-search::placeholder {
      color: var(--muted);
      opacity: 0.85;
    }

    .field textarea {
      min-block-size: 6.25rem;
      resize: vertical;
    }

    .field select.is-highlighted {
      border-color: var(--action);
      box-shadow: 0 0 0 3px var(--action-tint);
    }

    .field-hint {
      margin: 0.35rem 0 0;
      font-size: 0.8125rem;
      color: var(--muted);
    }

    .error-msg {
      display: none;
      color: var(--danger);
      font-size: 0.8125rem;
      margin-block-start: 0.35rem;
    }

    .field :is(input, select, textarea):is(:user-invalid, .user-invalid-fallback) {
      border-color: var(--danger);
      background-color: var(--danger-bg);
    }

    .field :is(input, select, textarea):is(:user-invalid, .user-invalid-fallback) + .error-msg {
      display: block;
    }

    .field :is(input, select, textarea):is(:user-valid, .user-valid-fallback) {
      border-color: var(--ok);
    }

    .success-box {
      margin-block-start: 1.5rem;
      padding: 1.35rem;
      border: 1px solid var(--ok);
      background: var(--ok-bg);
      border-radius: var(--r-slip);
    }

    #inquiry-ticket-number {
      white-space: nowrap;
    }

    .success-box p:last-child {
      margin-block-end: 0;
    }

    /* avoid-ai-design-ignore: user requested dark statement + 4-column footer layout */
    .site-footer {
      background: #0e1116;
      color: #f3f4f6;
      border-block-start: 2px solid var(--action);
      padding-block: clamp(4rem, 7vw, 5.75rem) 2.5rem;
    }

    .footer-statement {
      text-align: center;
      padding-block-end: clamp(3rem, 5.5vw, 4.5rem);
      border-block-end: 1px solid rgba(255, 255, 255, 0.1);
    }

    .footer-statement-title {
      font-family: var(--font-display);
      font-size: clamp(2.25rem, 1.5rem + 3.4vw, 4.25rem);
      font-weight: 700;
      line-height: 1.04;
      letter-spacing: -0.025em;
      margin: 0 auto;
      color: #ffffff;
      max-inline-size: 16ch;
      text-wrap: balance;
    }

    .footer-statement-accent {
      display: block;
      color: var(--action);
    }

    .footer-statement-sub {
      margin: 1rem auto 0;
      font-size: 0.95rem;
      color: #b4bac4;
      max-inline-size: 46ch;
    }

    .footer-statement-actions {
      justify-content: center;
      margin-block-start: 1.75rem;
    }

    .footer-statement-actions .btn-secondary {
      background: transparent;
      border-color: rgba(255, 255, 255, 0.35);
      color: #ffffff;
    }

    .footer-statement-actions .btn-secondary:hover {
      background: rgba(255, 255, 255, 0.08);
      border-color: var(--action);
    }

    .footer-grid {
      display: grid;
      grid-template-columns: minmax(240px, 1.45fr) repeat(3, minmax(140px, 1fr));
      gap: 2.25rem clamp(1.5rem, 3.5vw, 3rem);
      padding-block: clamp(2.5rem, 4.5vw, 3.5rem) 2.25rem;
    }

    @media (max-width: 900px) {
      .footer-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
      }

      .footer-brand-col {
        grid-column: 1 / -1;
      }
    }

    @media (max-width: 640px) {
      .footer-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 2rem 1.25rem;
      }
    }

    .footer-brand-name {
      display: inline-block;
      font-family: var(--font-display);
      font-size: 1.45rem;
      font-weight: 700;
      letter-spacing: -0.02em;
      color: #ffffff;
      text-decoration: none;
    }

    .footer-brand-name:hover {
      color: var(--action);
    }

    .footer-brand-desc {
      margin: 0.75rem 0 1.25rem;
      font-size: 0.92rem;
      line-height: 1.55;
      color: #c7ccd4;
      max-inline-size: 32ch;
    }

    .footer-address {
      margin: 0;
      font-style: normal;
      font-size: 0.84rem;
      line-height: 1.6;
      color: #9aa3b2;
    }

    .footer-address strong {
      display: block;
      color: #cbd2dc;
      font-weight: 600;
      margin-block-end: 0.15rem;
    }

    .footer-col-title {
      margin: 0 0 0.9rem;
      font-family: var(--font-body);
      font-size: 0.875rem;
      font-weight: 600;
      letter-spacing: 0;
      color: #c7ccd4;
    }

    .footer-col-list {
      list-style: none;
      margin: 0;
      padding: 0;
      display: flex;
      flex-direction: column;
      gap: 0.55rem;
    }

    .footer-col-list a {
      display: inline-flex;
      align-items: center;
      min-block-size: 1.85rem;
      color: #d6dbe3;
      text-decoration: none;
      font-size: 0.92rem;
      transition: color 150ms ease;
    }

    .footer-col-list a:hover {
      color: var(--action);
    }

    .site-footer a:focus-visible {
      outline: 2px solid var(--action);
      outline-offset: 3px;
      border-radius: 3px;
    }

    .footer-meta {
      padding-block-start: 1.35rem;
      border-block-start: 1px solid rgba(255, 255, 255, 0.1);
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 0.75rem;
      font-size: 0.84rem;
      color: #9aa3b2;
    }

    .footer-meta a {
      color: #d6dbe3;
      text-decoration: none;
    }

    .footer-meta a:hover {
      color: var(--action);
      text-decoration: underline;
    }

    .footer-social-link {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
    }

    .footer-social-link svg {
      flex-shrink: 0;
    }

    .mobile-action-bar {
      display: none;
    }

    @media (max-width: 767.98px) {
      body {
        padding-block-end: calc(4.75rem + env(safe-area-inset-bottom, 0px));
      }

      .toasts {
        inset-block-end: calc(5.25rem + env(safe-area-inset-bottom, 0px));
      }

      .mobile-action-bar {
        position: fixed;
        inset-inline: 0;
        inset-block-end: 0;
        z-index: 60;
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: 1fr;
        gap: 0.5rem;
        padding: 0.55rem 0.75rem calc(0.55rem + env(safe-area-inset-bottom, 0px));
        background: var(--surface);
        border-block-start: 1px solid var(--rule);
        box-shadow: 0 -4px 16px rgba(0, 0, 0, 0.1);
      }

      .mobile-action-item {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.4rem;
        min-block-size: 2.75rem;
        padding: 0.45rem 0.5rem;
        border-radius: var(--r-slip);
        border: 1px solid var(--rule);
        background: var(--tray);
        color: var(--ink);
        font-size: 0.875rem;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
      }

      .mobile-action-item.is-primary {
        background: var(--action);
        border-color: var(--action);
        color: var(--action-ink);
      }

      .mobile-action-item svg {
        flex-shrink: 0;
      }
    }

    .toasts {
      position: fixed;
      inset-inline-end: 1.25rem;
      inset-block-end: 1.25rem;
      z-index: 90;
      display: grid;
      gap: 0.5rem;
      max-inline-size: min(22rem, calc(100dvw - 2.5rem));
    }

    .toast {
      background: var(--surface);
      color: var(--ink);
      border: 1px solid var(--rule);
      padding: 0.75rem 1rem;
      border-radius: var(--r-slip);
      font-size: 0.875rem;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.14);
    }

    @media (prefers-reduced-motion: no-preference) {
      @keyframes toast-in {
        from {
          opacity: 0;
          translate: 0 10px;
        }
      }

      .toast {
        animation: toast-in 0.2s ease-out both;
      }
    }

    .toast-ok {
      border-color: var(--ok);
    }

    .toast-error {
      border-color: var(--danger);
    }

    @media (prefers-reduced-motion: no-preference) {
      @keyframes showcase-unwrap {
        from {
          opacity: 0.35;
          clip-path: inset(0 3% 0 3%);
        }
        to {
          opacity: 1;
          clip-path: inset(0 0 0 0);
        }
      }

      @keyframes photo-zoom-settle {
        from { scale: 1.08; }
        to { scale: 1; }
      }

      @supports ((animation-timeline: view()) and (animation-range: entry)) {
        .shop-photo img {
          animation: photo-zoom-settle linear both;
          animation-timeline: view();
          animation-range: entry 0% cover 45%;
        }
      }
    }

    /* 44px minimum tap targets */
    .skip-link,
    .site-logo,
    .site-header.is-wide .site-menu a,
    .facts dd a,
    .map-view-btn,
    .map-floating-actions .btn,
    .footer-brand-name,
    .footer-col-list a,
    .footer-meta a {
      display: inline-flex;
      align-items: center;
      min-block-size: 2.75rem;
    }

    .menu-button,
    .service-search,
    .tablist button[role="tab"] {
      min-block-size: 2.75rem;
    }

    .theme-toggle-btn {
      inline-size: 2.75rem;
      block-size: 2.75rem;
    }

    .footer-col-list {
      gap: 0;
    }

    @media (prefers-reduced-motion: reduce) {
      *, *::before, *::after {
        animation: none !important;
        transition: none !important;
        scroll-behavior: auto !important;
      }
    }
  </style>
  @include('partials.satisfaction-styles')
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>

  <header class="site-header" id="site-header">
    <div class="wrap-wide header-inner" id="header-inner">
      <a class="site-logo" href="#home">iRepairLink</a>

      <div class="header-actions">
        <nav class="site-nav" aria-label="Primary">
          <button
            class="menu-button"
            type="button"
            popovertarget="site-menu"
            popovertargetaction="toggle"
            aria-controls="site-menu"
          >
            <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
              <path d="M3 6h14M3 10h14M3 14h14"/>
            </svg>
            <span>Menu</span>
          </button>

          <ul id="site-menu" class="site-menu" popover="auto">
            <li><a href="#services">Services</a></li>
            <li><a href="#workflow">How it works</a></li>
            <li><a href="#reviews">Reviews</a></li>
            <li><a href="#faq">Questions</a></li>
            <li><a class="nav-track" href="#track-repair">Track repair</a></li>
            <li><a class="nav-cta" href="#inquiry">Send inquiry</a></li>
          </ul>
        </nav>

        <button
          type="button"
          id="lp-theme-toggle"
          class="theme-toggle-btn"
          title="Switch theme"
          aria-label="Switch to dark mode"
          aria-pressed="false"
        >
          <svg class="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>
          </svg>
          <svg class="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="4"/>
            <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>
          </svg>
        </button>
      </div>
    </div>
  </header>

  <main id="main">
    <section id="home" class="hero">
      <div class="wrap-wide hero-grid">
        <div class="hero-copy">
          <h1><span>Broken phone, tablet, or laptop?</span> <span>Know the price before we fix it.</span></h1>
          <p class="lead">Tell us what's wrong online or walk in. A technician checks your device, you approve the price, and you pay only when you pick it up.</p>
          <div class="actions">
            <a class="btn btn-primary" href="#inquiry">Ask about your device</a>
            @if($messengerUrl !== '')
              <a class="btn btn-secondary" href="{{ $messengerUrl }}" target="_blank" rel="noopener noreferrer">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.477 2 2 6.145 2 11.243c0 2.912 1.447 5.511 3.713 7.211V22l3.405-1.869c.909.252 1.872.389 2.882.389 5.523 0 10-4.145 10-9.277C22 6.145 17.523 2 12 2zm1.003 12.463-2.546-2.716-4.969 2.716 5.466-5.802 2.608 2.716 4.907-2.716-5.466 5.802z"/></svg>
                <span>Message us on Messenger</span>
                <span class="visually-hidden"> (opens in new tab)</span>
              </a>
            @endif
            @if($shopPhone1 !== '')
              <x-phone-link :number="$shopPhone1" class="btn btn-secondary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                <span>Call {{ $shopPhone1 }}</span>
              </x-phone-link>
            @endif
          </div>
          <ul class="hero-trust" aria-label="How we work">
            <li>Quote before repair</li>
            <li>Pay on pickup</li>
            <li>Walk-ins welcome</li>
          </ul>
          <form class="hero-track" action="{{ route('portal.track', [], false) }}" method="GET">
            <input type="hidden" name="from" value="home">
            <label for="hero-ref">Already dropped off a device? Track it with your reference number.</label>
            <div class="hero-track-row">
              <input id="hero-ref" name="ref" type="search" required minlength="3" maxlength="40" placeholder="e.g. INQ-2026-0001" autocorrect="off" autocapitalize="characters" spellcheck="false" enterkeyhint="go" autocomplete="off">
              <button class="btn btn-secondary" type="submit">Track</button>
            </div>
          </form>
          <div class="hero-location">
            <p class="hero-location-text"><strong class="hero-shop-name">{{ $shopName }}</strong> {{ $primaryAddress }}@if($shopLandmark !== '')<span class="hero-landmark">{{ $shopLandmark }}</span>@endif</p>
            @if($shopHoursStatus !== null)
              <span class="hours-status-badge {{ $shopHoursStatus['is_open'] ? 'is-open' : 'is-closed' }}" id="hero-hours-badge">
                <span class="hours-status-dot" aria-hidden="true"></span>
                <span>{{ $shopHoursStatus['label'] }}</span>
              </span>
            @endif
          </div>
          @if(($ratingSummary['count'] ?? 0) > 0)
            <a class="hero-rating-link" href="#reviews">
              <span class="review-stars" role="img" aria-label="Rated {{ number_format((float) $ratingSummary['average'], 1) }} out of 5 stars">
                @for($star = 1; $star <= 5; $star++)
                  <svg viewBox="0 0 20 20" fill="currentColor" class="{{ $star <= round((float) $ratingSummary['average']) ? '' : 'review-star-empty' }}" aria-hidden="true">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                  </svg>
                @endfor
              </span>
              <span><strong>{{ number_format((float) $ratingSummary['average'], 1) }} / 5</strong> from {{ $ratingSummary['count'] }} customer {{ \Illuminate\Support\Str::plural('review', $ratingSummary['count']) }}</span>
            </a>
          @endif
        </div>

        <div>
          <figure class="hero-photo">
            <img
              src="/images/workshop-bench.jpg"
              alt="Three technicians repairing smartphones at the iRepair Gadget Service Center workbench"
              width="768"
              height="1024"
              fetchpriority="high"
              decoding="sync"
            >
          </figure>
        </div>
      </div>
    </section>

    @php
      $allServices = ($services ?? collect());
      $hasServices = $allServices->isNotEmpty();
      $popularCount = $allServices->where('is_popular', true)->count();
      $hasPopular = $popularCount > 0;
      $extraCount = $hasPopular ? max(0, $allServices->count() - $popularCount) : 0;
      $categoryMeta = [
          'Remove' => [
              'slug' => 'remove',
              'icon' => 'key-round',
              'desc' => 'Passcodes, pattern locks, and account locks.',
              'note' => 'Bring proof that you own the device for any lock or account removal.',
          ],
          'Replace' => [
              'slug' => 'replace',
              'icon' => 'smartphone',
              'desc' => 'Screens, batteries, charging ports, and antennas.',
          ],
          'Repair' => [
              'slug' => 'repair',
              'icon' => 'wrench',
              'desc' => 'Software, openline, board-level, and water damage repair.',
          ],
      ];
    @endphp

    <section id="services" class="services-band" aria-labelledby="services-heading">
      <div class="wrap-wide">
        <div class="services-toolbar">
          <div>
            <h2 id="services-heading">What's wrong with your device?</h2>
            <p class="lead" style="margin: 0;">Pick a problem to add it to your inquiry, or search for it.</p>
          </div>

          @if($hasServices)
            <div class="services-controls">
              <div class="tablist" role="tablist" aria-label="Service categories">
                <button type="button"
                        role="tab"
                        id="tab-all"
                        aria-selected="true"
                        tabindex="0"
                        data-popular-count="{{ $popularCount }}"
                        data-total-count="{{ $allServices->count() }}">{{ $hasPopular ? "Popular ({$popularCount})" : "All ({$allServices->count()})" }}</button>
                @foreach($categoryMeta as $catName => $meta)
                  @php $catServices = $allServices->where('category', $catName); @endphp
                  <button type="button" role="tab" id="tab-{{ $meta['slug'] }}" aria-selected="false" tabindex="-1">{{ $catName }} ({{ $catServices->count() }})</button>
                @endforeach
              </div>

              <label for="service-filter" class="visually-hidden">Filter services by keyword</label>
              <input
                id="service-filter"
                class="service-search"
                type="search"
                placeholder="Search, e.g. LCD or battery"
                autocomplete="off"
              >
            </div>
          @endif
        </div>

        @if($hasServices)
          <div class="tab-panels">
            <div class="tab-panel" id="services-panel" role="tabpanel" aria-labelledby="tab-all">
              <div class="service-sections">
                @foreach($categoryMeta as $catName => $meta)
                  @php
                    $catServices = $allServices->where('category', $catName)->values();
                    $hasPopularInCategory = $catServices->contains('is_popular', true);
                  @endphp
                  @if($catServices->isNotEmpty())
                    <section class="service-group" data-category="{{ $meta['slug'] }}" aria-labelledby="cat-{{ $meta['slug'] }}" @if($hasPopular && ! $hasPopularInCategory) hidden @endif>
                      <div class="service-group-layout">
                        <div class="service-group-meta">
                          <h3 id="cat-{{ $meta['slug'] }}">{{ $catName }}</h3>
                          <p class="service-group-desc">{{ $meta['desc'] }}</p>
                          @isset($meta['note'])
                            <p class="service-group-note">{{ $meta['note'] }}</p>
                          @endisset
                        </div>
                        <ul class="service-grid">
                          @foreach($catServices as $svc)
                            <li @if($hasPopular && ! $svc->is_popular) data-extra="true" hidden @endif>
                              <button type="button" class="service-tile" data-service="{{ $svc->name }}" aria-pressed="false">
                                <span class="service-tile-top">
                                  <x-icon :name="$meta['icon']" class="service-tile-icon" width="18" height="18" />
                                  <span class="service-tile-name">{{ $svc->name }}</span>
                                </span>
                                @if($svc->description)
                                  <span class="service-tile-hint">{{ $svc->description }}</span>
                                @endif
                                <span class="service-tile-meta">
                                  <span class="service-tile-price {{ $svc->estimated_price === null && $svc->price_max === null ? 'is-diagnosis' : '' }}">{{ $svc->priceLabel() }}</span>
                                  @if($svc->turnaround_text)
                                    <span class="service-tile-turnaround">
                                      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                      <span>{{ $svc->turnaround_text }}</span>
                                    </span>
                                  @endif
                                </span>
                                <span class="service-tile-ask">Ask about this <x-icon name="arrow-right" width="14" height="14" /></span>
                              </button>
                            </li>
                          @endforeach
                        </ul>
                      </div>
                    </section>
                  @endif
                @endforeach
              </div>

              <div class="services-more-wrap" id="more-services-wrap" @if($extraCount === 0) hidden @endif>
                <button class="btn btn-secondary" type="button" id="toggle-more-services" aria-expanded="false" data-more-count="{{ $extraCount }}">View more services ({{ $extraCount }} more)</button>
              </div>

              <p class="services-price-note">Final price is confirmed after in-person diagnosis. No repair starts without your approval.</p>

              <p class="no-results" id="no-service-match" hidden>No matching service. Clear the search or describe the issue in the inquiry form.</p>
            </div>
          </div>
        @else
          <p class="no-results" id="no-services-available" style="margin-block-start: 0;">Our repair services list is currently being updated. Send us an inquiry below and we will let you know how we can help.</p>
        @endif
      </div>
    </section>

    <section id="visit" class="visit-band" aria-labelledby="visit-heading">
      <div class="wrap visit-grid">
        <div>
          <h2 id="visit-heading">Clear quotes, careful repairs</h2>
          <p class="lead">What to expect when you bring a device to {{ $shopName }}.</p>

          <ul class="commitments">
            <li>
              <x-icon name="user-check" class="commitment-icon" width="20" height="20" />
              <strong>Experienced technicians</strong>
              <span>Locks, screens, batteries, and boards on phones, tablets, and laptops.</span>
            </li>
            <li>
              <x-icon name="receipt" class="commitment-icon" width="20" height="20" />
              <strong>Quote before repair</strong>
              <span>Nothing is fixed until you approve the price.</span>
            </li>
            <li>
              <x-icon name="wallet" class="commitment-icon" width="20" height="20" />
              <strong>Pay at pickup</strong>
              <span>No deposit or booking fee. {{ $paymentMethods }}</span>
            </li>
            <li>
              <x-icon name="message-square" class="commitment-icon" width="20" height="20" />
              <strong>Ask before you visit</strong>
              <span>Check if a lock can be removed or a part is in stock.</span>
            </li>
          </ul>
          @if($warrantyText !== '')
            <p class="warranty-line">
              <x-icon name="shield-check" width="18" height="18" />
              <span><strong>Repair warranty:</strong> {{ $warrantyText }}</span>
            </p>
          @endif
        </div>

        <aside class="shop-card" aria-label="Repair bench and shop location">
          <figure class="shop-photo">
            <img
              src="/images/microscope-repair.jpg"
              alt="Technician inspecting an open smartphone under a stereo microscope on the repair mat"
              width="768"
              height="1024"
              loading="lazy"
              decoding="async"
            >
          </figure>
          <div class="shop-card-body">
            <h3>{{ $shopName }}</h3>
            <dl class="facts">
              <div>
                <dt>Bench equipment</dt>
                <dd>Stereo microscope and ESD-safe stations for board-level work.</dd>
              </div>
              <div>
                <dt>{{ count($resolvedAddresses) > 1 ? 'Shop Locations' : 'Address' }}</dt>
                <dd id="shop-address">
                  @foreach($resolvedAddresses as $sAddr)
                    <div>{{ $sAddr }}</div>
                  @endforeach
                </dd>
              </div>
              @if($shopLandmark !== '')
                <div>
                  <dt>Landmark</dt>
                  <dd>{{ $shopLandmark }}</dd>
                </div>
              @endif
              @if($businessHours !== '')
                <div>
                  <dt>Business hours</dt>
                  <dd>{{ $businessHours }}</dd>
                </div>
              @endif
              @if($shopPhone1 !== '' || $shopPhone2 !== '' || $shopEmail !== '' || $messengerUrl !== '')
                <div>
                  <dt>Contact</dt>
                  <dd>
                    @if($shopPhone1 !== '')
                      <div><x-phone-link :number="$shopPhone1" /></div>
                    @endif
                    @if($shopPhone2 !== '')
                      <div><x-phone-link :number="$shopPhone2" /></div>
                    @endif
                    @if($shopEmail !== '')
                      <div><a href="mailto:{{ $shopEmail }}">{{ $shopEmail }}</a></div>
                    @endif
                    @if($messengerUrl !== '')
                      <div><a href="{{ $messengerUrl }}" target="_blank" rel="noopener noreferrer">Message us on Messenger<span class="visually-hidden"> (opens in new tab)</span></a></div>
                    @endif
                  </dd>
                </div>
              @endif
            </dl>
          </div>
        </aside>
      </div>
    </section>

    <section id="workflow" class="workflow-band" aria-labelledby="workflow-heading">
      <div class="wrap">
        <h2 id="workflow-heading">Drop-off to pickup in five steps</h2>

        <div class="rail-wrap">
          <div class="rail-line" aria-hidden="true">
            <div class="rail-progress" id="rail-progress"></div>
          </div>

          <ol class="workflow-steps">
            <li class="workflow-step">
              <span class="step-badge">1</span>
              <h3>Ask or walk in</h3>
              <p>Send an inquiry or bring your device to the counter.</p>
            </li>
            <li class="workflow-step">
              <span class="step-badge">2</span>
              <h3>We check your device</h3>
              <p>A technician finds the problem and gives you a quote.</p>
            </li>
            <li class="workflow-step">
              <span class="step-badge">3</span>
              <h3>You approve, we repair</h3>
              <p>Work starts only after you say yes. Follow each stage online.</p>
            </li>
            <li class="workflow-step">
              <span class="step-badge">4</span>
              <h3>We test the repair</h3>
              <p>We check that everything works and tell you when it's ready.</p>
            </li>
            <li class="workflow-step">
              <span class="step-badge">5</span>
              <h3>Pay at pickup</h3>
              <p>Check your device, then pay by {{ $paymentMethods }}</p>
            </li>
          </ol>
        </div>
      </div>
    </section>

    <section id="track-repair" class="track-band" aria-labelledby="track-repair-heading">
      <div class="wrap-wide">
        <div class="track-stage">
          <div class="track-hero">
            <h2 id="track-repair-heading">Track your repair</h2>
            <p class="track-hero-lead">Use the <strong>reference number</strong> on your repair slip or email.</p>
          </div>

          <search class="track-search-wrap" aria-labelledby="track-repair-heading">
            <form id="track-form" action="{{ route('portal.track', [], false) }}" method="GET" class="track-search-form" novalidate>
              <input type="hidden" name="from" value="home">
              <div class="track-search-row">
                <div class="track-input-wrap">
                  <label for="reference" class="visually-hidden">Repair or inquiry reference number</label>
                  <span class="track-search-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                  </span>
                  <input
                    id="reference"
                    name="ref"
                    type="search"
                    value="{{ session('track_ref', '') }}"
                    required
                    minlength="3"
                    maxlength="40"
                    placeholder="e.g. INQ-2026-0001"
                    autocorrect="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    enterkeyhint="search"
                    autocomplete="off"
                    data-error="err-track"
                    @if(session('track_error')) aria-invalid="true" aria-describedby="track-not-found" @endif
                  >
                </div>
                <button class="btn btn-primary track-search-btn" type="submit" id="track-submit-btn">Search</button>
              </div>
              <div id="err-track" class="error-msg" style="text-align: center;">Enter the reference number from your repair slip or email.</div>
              <div id="track-not-found"
                   role="alert"
                   @if(! session('track_error')) hidden @endif
                   style="margin-top: 0.25rem; padding: 0.7rem 1rem; border-radius: var(--r-panel); background: var(--danger-bg); color: var(--danger); font-size: 0.9rem; font-weight: 600; text-align: center;">
                {{ session('track_error', '') }}
              </div>
            </form>
          </search>

          <ul class="track-highlights">
            <li class="track-card">
              <h3>Live status</h3>
              <p>See each stage from check-in to pickup.</p>
            </li>
            <li class="track-card">
              <h3>Approve your quote</h3>
              <p>Review parts and labor, then approve online.</p>
            </li>
            <li class="track-card">
              <h3>No account needed</h3>
              <p>Your reference number is all you need.</p>
            </li>
            <li class="track-card">
              <h3>Message the shop</h3>
              <p>Ask questions and view repair photos.</p>
            </li>
          </ul>
        </div>
      </div>
    </section>

    <section id="reviews" class="satisfaction-band" aria-labelledby="reviews-heading">
      <div class="wrap-wide">
        <div class="satisfaction-header">
          <h2 id="reviews-heading">What our customers say</h2>

          @if(($ratingSummary['count'] ?? 0) > 0)
            <div class="satisfaction-summary" aria-label="Customer satisfaction summary">
              <span class="satisfaction-score-num">{{ number_format((float) $ratingSummary['average'], 1) }}</span>
              <span class="satisfaction-stars" role="img" aria-label="Average rating {{ number_format((float) $ratingSummary['average'], 1) }} out of 5 stars">
                @for($star = 1; $star <= 5; $star++)
                  <svg viewBox="0 0 20 20" fill="currentColor" class="{{ $star <= round((float) $ratingSummary['average']) ? '' : 'satisfaction-star-empty' }}" aria-hidden="true">
                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                  </svg>
                @endfor
              </span>
              <span class="satisfaction-count-label">
                Based on {{ $ratingSummary['count'] }} customer {{ \Illuminate\Support\Str::plural('review', $ratingSummary['count']) }}
              </span>
            </div>
          @endif
        </div>

        @if(isset($customerReviews) && $customerReviews->isNotEmpty())
          @if($customerReviews->count() === 1)
            <div class="satisfaction-grid">
              <x-review-card :review="$customerReviews->first()" />
            </div>
          @else
            <div class="satisfaction-carousel" role="region" aria-roledescription="carousel" aria-label="Recent customer reviews">
              <div class="satisfaction-carousel-controls" hidden>
                <button class="satisfaction-carousel-arrow" type="button" data-review-step="-1" aria-label="Previous review" aria-controls="review-carousel-track" aria-disabled="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </button>
                <div class="satisfaction-carousel-markers" role="group" aria-label="Choose a review">
                  @foreach($customerReviews as $review)
                    <button type="button" aria-label="Start at review {{ $loop->iteration }}" aria-controls="review-carousel-track"></button>
                  @endforeach
                </div>
                <button class="satisfaction-carousel-arrow" type="button" data-review-step="1" aria-label="Next review" aria-controls="review-carousel-track">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </button>
              </div>
              <div class="satisfaction-grid satisfaction-carousel-track" id="review-carousel-track" tabindex="0" role="group" aria-label="Review cards">
                @foreach($customerReviews as $review)
                  <div class="satisfaction-carousel-slide" role="group" aria-roledescription="slide" aria-label="{{ $loop->iteration }} of {{ $loop->count }}">
                    <x-review-card :review="$review" />
                  </div>
                @endforeach
              </div>
              <p class="visually-hidden" role="status" data-review-carousel-status></p>
            </div>
          @endif

        @else
          <div class="satisfaction-empty">
            No customer reviews yet.
          </div>
        @endif

        @if(($ratingSummary['count'] ?? 0) > 6 || $googleReviewsUrl !== '')
          <div class="satisfaction-footer-cta">
            @if(($ratingSummary['count'] ?? 0) > 6)
              <a href="{{ route('reviews.public') }}" class="btn btn-secondary">View all reviews</a>
            @endif
            @if($googleReviewsUrl !== '')
              <a href="{{ $googleReviewsUrl }}" class="btn btn-secondary" target="_blank" rel="noopener noreferrer">See all on Google<span class="visually-hidden"> (opens in new tab)</span></a>
            @endif
          </div>
        @endif
      </div>
    </section>

    <section id="faq" class="faq-band" aria-labelledby="faq-heading">
      <div class="wrap-wide faq-grid">
        <div>
          <h2 id="faq-heading">Before you visit</h2>
          <p class="lead" style="margin: 0;">Don't see your question? <a href="#inquiry">Send us an inquiry</a> and we'll reply by email.</p>
        </div>

        <div class="faq-list" style="margin-block-start: 0;">
          <details open>
            <summary>What happens after I submit an inquiry?</summary>
            <div class="faq-body">
              <p>We reply by email with a link to your conversation. An inquiry does not confirm a price or start a repair.</p>
            </div>
          </details>
          <details>
            <summary>Do I need an appointment?</summary>
            <div class="faq-body">
              <p>No. Walk in to {{ $primaryAddress }}.</p>
            </div>
          </details>
          <details>
            <summary>Can you check if a part is in stock before I visit?</summary>
            <div class="faq-body">
              <p>Yes. <a href="#inquiry">Send an inquiry</a> and we'll tell you if a lock can be removed or a part is in stock.</p>
            </div>
          </details>
          <details>
            <summary>Will I know the cost before the repair?</summary>
            <div class="faq-body">
              <p>Yes. A technician inspects your device and you approve the quote before any work begins.</p>
            </div>
          </details>
          <details>
            <summary>When do I pay?</summary>
            <div class="faq-body">
              <p>At pickup, after the repair is done. {{ $paymentMethods }}</p>
            </div>
          </details>
          <details>
            <summary>How can I check my repair progress?</summary>
            <div class="faq-body">
              <p>Enter the reference number from your slip in <a href="#track-repair">Track your repair</a> above.</p>
            </div>
          </details>
          @if($businessHours !== '')
            <details>
              <summary>What are your shop hours?</summary>
              <div class="faq-body">
                <p>{{ rtrim($businessHours, '.') }}.</p>
              </div>
            </details>
          @endif
          @if($warrantyText !== '')
            <details>
              <summary>Do repairs have a warranty?</summary>
              <div class="faq-body">
                <p>{{ $warrantyText }}</p>
              </div>
            </details>
          @endif
        </div>
      </div>
    </section>

    <section id="inquiry" class="closing-band" aria-labelledby="inquiry-heading">
      <div class="wrap-wide">
        <div class="closing-grid">
          <div class="inquiry-panel">
            <div class="inquiry-panel-head">
              <h2 id="inquiry-heading">Ask about your device</h2>
              <p>Ask if we can fix it or if a part is in stock. The final price is set after we inspect your device.</p>
            </div>

            <div id="inquiry-success" class="success-box" role="status" aria-live="polite" tabindex="-1" hidden>
              <p><strong>Inquiry sent</strong> · Reference <strong id="inquiry-ticket-number"></strong></p>
              <p style="color: var(--muted); font-size: 0.9rem; margin-top: 0.45rem;">
                We'll reply by email.
                <a id="inquiry-tracking-link" href="{{ route('inquiry.track') }}" style="font-weight: 600; text-decoration: underline;">Open conversation</a>
              </p>
            </div>

            <form id="inquiry-form" action="{{ route('portal.inquiries.store') }}" method="POST" enctype="multipart/form-data" class="inquiry-form-grid" aria-labelledby="inquiry-heading" novalidate>
              @csrf
              <div class="form-row">
                <div class="field">
                  <label for="name">Full name*</label>
                  <input id="name" name="name" required placeholder="e.g. Maria Santos" autocomplete="name" data-error="err-name">
                  <div id="err-name" class="error-msg">Enter your full name.</div>
                </div>

                <div class="field">
                  <label for="phone">Contact number*</label>
                  <input id="phone" name="phone" type="tel" inputmode="tel" required pattern="[0-9+\-\s\(\)]{7,25}" placeholder="09XXXXXXXXX" autocomplete="tel" data-error="err-phone">
                  <div id="err-phone" class="error-msg">Enter a valid 7–25 digit contact number.</div>
                </div>
              </div>

              <div class="field">
                <label for="email">Email address*</label>
                <input id="email" name="email" type="email" required placeholder="Enter your email address" autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" data-error="err-email">
                <div id="err-email" class="error-msg">Enter a valid email address.</div>
              </div>

              <div class="field">
                <label for="device_type">Device type*</label>
                <select id="device_type" name="device_type" required>
                  <option value="Phone" selected>Phone</option>
                  <option value="Tablet">Tablet</option>
                  <option value="Laptop">Laptop</option>
                  <option value="Other">Other</option>
                </select>
              </div>

              <div class="form-row">
                <div class="field">
                  <label for="device_brand">Device brand*</label>
                  <input id="device_brand" name="device_brand" required placeholder="e.g. Samsung, Apple, Xiaomi" data-error="err-device_brand">
                  <div id="err-device_brand" class="error-msg">Enter the device brand.</div>
                </div>

                <div class="field">
                  <label for="device_model">Device model*</label>
                  <input id="device_model" name="device_model" required placeholder="e.g. A15, iPhone 13" data-error="err-device_model">
                  <div id="err-device_model" class="error-msg">Enter the device model.</div>
                </div>
              </div>

              <div class="field">
                <label for="issue_category">Issue category*</label>
                <select id="issue_category" name="issue_category" required data-error="err-issue_category">
                  <option value="">Choose an issue category</option>
                  @foreach(\App\Models\Inquiry::ISSUE_CATEGORIES as $cat)
                    <option value="{{ $cat }}">{{ $cat }}</option>
                  @endforeach
                </select>
                <div id="err-issue_category" class="error-msg">Choose an issue category.</div>
              </div>

              <div id="other-issue-field" class="field" hidden>
                <label for="other_issue">Describe the issue*</label>
                <input id="other_issue" name="other_issue" type="text" disabled placeholder="e.g. speaker not working, camera blur" data-error="err-other_issue">
                <div id="err-other_issue" class="error-msg">Describe the issue.</div>
              </div>

              <div class="field">
                <label for="inquiry_attachment">Device photo (optional)</label>
                <input id="inquiry_attachment" name="attachment" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="inquiry_attachment_hint">
                <p class="field-hint" id="inquiry_attachment_hint">JPG, PNG, or WebP, up to 5 MB.</p>
              </div>

              <div class="inquiry-form-actions">
                <button class="btn btn-primary" type="submit">Send inquiry</button>
              </div>
              <p class="inquiry-privacy-note">Your information is used only to respond to your inquiry and process your repair, in line with the Data Privacy Act of 2012 (RA 10173).</p>
            </form>
          </div>

          <aside class="map-card" aria-label="Shop map and exact location">
            <div class="map-view-switch" role="group" aria-label="Map view mode">
              <button class="map-view-btn" type="button" data-map-type="m" aria-pressed="true">Map</button>
              <button class="map-view-btn" type="button" data-map-type="k" aria-pressed="false">Satellite</button>
            </div>

            <div class="map-pin-badge" aria-hidden="true">
              <span class="map-pin-dot"></span>
              <span>{{ $shopName }}</span>
            </div>

            <div class="map-frame">
              <iframe
                id="shop-map-iframe"
                title="Map of {{ $shopName }} at {{ $primaryAddress }}"
                src="{{ $mapsEmbedUrl }}"
                data-embed-url="{{ $mapsEmbedUrl }}"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen
              ></iframe>
              <noscript>
                <a class="btn btn-secondary" href="{{ $mapsDirectionsUrl }}" target="_blank" rel="noopener noreferrer">Open in Google Maps</a>
              </noscript>
            </div>

            <div class="map-floating-bar">
              <div class="map-floating-address">
                <div>{{ $primaryAddress }}</div>
                @if($shopLandmark !== '')
                  <div style="font-size: 0.8rem; color: var(--muted); font-weight: 400; margin-top: 0.15rem;">{{ $shopLandmark }}</div>
                @endif
                @if($businessHours !== '')
                  <div style="font-size: 0.8rem; color: var(--muted); font-weight: 400; margin-top: 0.15rem;">Hours: {{ $businessHours }}</div>
                @endif
                @if($shopPhone1 !== '' || $shopPhone2 !== '')
                  <div class="map-phones">
                    <x-phone-link :number="$shopPhone1" />
                    <x-phone-link :number="$shopPhone2" />
                  </div>
                @endif
              </div>
              <div class="map-floating-actions">
                <a class="btn btn-secondary" href="{{ $mapsDirectionsUrl }}" target="_blank" rel="noopener noreferrer">Directions <span aria-hidden="true">&#8599;</span></a>
                <button class="btn btn-secondary" type="button" id="map-copy-address">Copy</button>
              </div>
            </div>

            <div class="map-zoom-controls" role="group" aria-label="Map zoom controls">
              <button class="map-zoom-btn" type="button" id="map-zoom-in" aria-label="Zoom in">+</button>
              <button class="map-zoom-btn" type="button" id="map-zoom-out" aria-label="Zoom out">&minus;</button>
            </div>
          </aside>
        </div>
      </div>
    </section>
  </main>

  <footer class="site-footer">
    <div class="wrap-wide">
      <div class="footer-statement">
        <p class="footer-statement-title">
          Every repair,
          <span class="footer-statement-accent">one clear view.</span>
        </p>
        <p class="footer-statement-sub">Built inside a working repair shop in Cotabato City.</p>
        <div class="actions footer-statement-actions">
          <a class="btn btn-primary" href="#inquiry">Send inquiry</a>
          @if($shopPhone1 !== '')
            <x-phone-link :number="$shopPhone1" class="btn btn-secondary">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              <span>Call {{ $shopPhone1 }}</span>
            </x-phone-link>
          @endif
        </div>
      </div>

      <div class="footer-grid">
        <div class="footer-brand-col">
          <a href="#home" class="footer-brand-name">iRepairLink</a>
          <p class="footer-brand-desc">{{ $shopTagline }}</p>
          <address class="footer-address">
            <strong>{{ $shopName }}</strong>
            @foreach($resolvedAddresses as $sAddr)
              <div>{{ $sAddr }}</div>
            @endforeach
            @if($shopLandmark !== '')
              <div>{{ $shopLandmark }}</div>
            @endif
            @if($businessHours !== '')
              <div>Hours: {{ $businessHours }}</div>
            @endif
          </address>
        </div>

        <nav aria-labelledby="footer-col-services">
          <h2 id="footer-col-services" class="footer-col-title">Services</h2>
          <ul class="footer-col-list">
            <li><a href="#services">Repair catalog</a></li>
            <li><a href="#visit">Why choose us</a></li>
            <li><a href="#workflow">How it works</a></li>
            <li><a href="#reviews">Reviews</a></li>
          </ul>
        </nav>

        <nav aria-labelledby="footer-col-portal">
          <h2 id="footer-col-portal" class="footer-col-title">Customer portal</h2>
          <ul class="footer-col-list">
            <li><a href="{{ route('portal.track') }}">Track your repair</a></li>
            <li><a href="{{ route('inquiry.track') }}">Track your inquiry</a></li>
            <li><a href="#inquiry">Send an inquiry</a></li>
            <li><a href="#faq">Common questions</a></li>
          </ul>
        </nav>

        <nav aria-labelledby="footer-col-contact">
          <h2 id="footer-col-contact" class="footer-col-title">Shop and contact</h2>
          <ul class="footer-col-list">
            <li><a href="{{ $mapsDirectionsUrl }}" target="_blank" rel="noopener noreferrer">Get directions<span class="visually-hidden"> (opens in new tab)</span></a></li>
            @if($shopPhone1 !== '')
              <li><x-phone-link :number="$shopPhone1" /></li>
            @endif
            @if($shopPhone2 !== '')
              <li><x-phone-link :number="$shopPhone2" /></li>
            @endif
            @if($shopEmail !== '')
              <li><a href="mailto:{{ $shopEmail }}">{{ $shopEmail }}</a></li>
            @endif
            @if($messengerUrl !== '')
              <li>
                <a class="footer-social-link" href="{{ $messengerUrl }}" target="_blank" rel="noopener noreferrer">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.477 2 2 6.145 2 11.243c0 2.912 1.447 5.511 3.713 7.211V22l3.405-1.869c.909.252 1.872.389 2.882.389 5.523 0 10-4.145 10-9.277C22 6.145 17.523 2 12 2zm1.003 12.463-2.546-2.716-4.969 2.716 5.466-5.802 2.608 2.716 4.907-2.716-5.466 5.802z"/></svg>
                  <span>Message us on Messenger</span>
                  <span class="visually-hidden"> (opens in new tab)</span>
                </a>
              </li>
            @endif
            @if($facebookPageUrl !== '')
              <li>
                <a class="footer-social-link" href="{{ $facebookPageUrl }}" target="_blank" rel="noopener noreferrer">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M22 12.06C22 6.505 17.523 2 12 2S2 6.505 2 12.06c0 5.022 3.657 9.184 8.438 9.94v-7.03H7.898v-2.91h2.54V9.845c0-2.522 1.492-3.915 3.777-3.915 1.094 0 2.238.196 2.238.196v2.476h-1.26c-1.243 0-1.63.775-1.63 1.57v1.888h2.773l-.443 2.91h-2.33V22c4.78-.756 8.437-4.918 8.437-9.94z"/></svg>
                  <span>Facebook</span>
                  <span class="visually-hidden"> (opens in new tab)</span>
                </a>
              </li>
            @endif
          </ul>
        </nav>
      </div>

      <div class="footer-meta">
        <span>&copy; {{ date('Y') }} iRepairLink, {{ $shopName }}. All rights reserved.</span>
        <span>Pay on pickup: {{ $paymentMethods }}</span>
        <a href="#home">Back to top <span aria-hidden="true">&uarr;</span></a>
      </div>
    </div>
  </footer>

  <nav class="mobile-action-bar" aria-label="Quick contact actions">
    @if($shopPhone1 !== '')
      <x-phone-link :number="$shopPhone1" class="mobile-action-item">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        <span>Call</span>
      </x-phone-link>
    @endif
    @if($messengerUrl !== '')
      <a class="mobile-action-item" href="{{ $messengerUrl }}" target="_blank" rel="noopener noreferrer">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.477 2 2 6.145 2 11.243c0 2.912 1.447 5.511 3.713 7.211V22l3.405-1.869c.909.252 1.872.389 2.882.389 5.523 0 10-4.145 10-9.277C22 6.145 17.523 2 12 2zm1.003 12.463-2.546-2.716-4.969 2.716 5.466-5.802 2.608 2.716 4.907-2.716-5.466 5.802z"/></svg>
        <span>Message</span>
        <span class="visually-hidden"> (opens in new tab)</span>
      </a>
    @endif
    <a class="mobile-action-item is-primary" href="#inquiry">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="m22 2-7 20-4-9-9-4 20-7z"/></svg>
      <span>Send inquiry</span>
    </a>
  </nav>

  @include('partials.review-lightbox')

  <dialog class="inquiry-success-dialog" id="inquiry-success-dialog" aria-labelledby="inquiry-modal-title" aria-describedby="inquiry-modal-greeting">
    <div class="inquiry-modal-body">
      <div class="inquiry-modal-head">
        <span class="inquiry-modal-badge" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 6 9 17l-5-5"/>
          </svg>
        </span>
        <h3 class="inquiry-modal-title" id="inquiry-modal-title">Inquiry sent</h3>
        <p class="inquiry-modal-greeting" id="inquiry-modal-greeting">We'll reply by email. Keep this reference to follow up.</p>
      </div>
      <div class="inquiry-modal-ref">
        <div>
          <span class="inquiry-modal-ref-label">Reference number</span>
          <span class="inquiry-modal-ref-code" id="inquiry-modal-ref-code">—</span>
        </div>
        <button type="button" class="btn btn-secondary inquiry-modal-copy" id="inquiry-modal-copy">Copy</button>
      </div>
      <div class="inquiry-modal-actions">
        <button class="btn btn-secondary" type="button" id="inquiry-modal-close">Done</button>
        <a class="btn btn-primary" id="inquiry-modal-link" href="{{ route('inquiry.track') }}">Open conversation</a>
      </div>
    </div>
  </dialog>

  <div id="toasts" class="toasts" aria-live="polite"></div>

  <script type="module">
    if (!Object.hasOwn(HTMLElement.prototype, "popover")) {
      import("https://unpkg.com/@oddbird/popover-polyfill@latest/dist/popover.min.js");
    }

    const $ = (sel, root = document) => root.querySelector(sel);
    const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
    const prefersReducedMotion = () => matchMedia("(prefers-reduced-motion: reduce)").matches;

    const reviewCarousel = $(".satisfaction-carousel");
    if (reviewCarousel) {
      const track = $("#review-carousel-track", reviewCarousel);
      const controls = $(".satisfaction-carousel-controls", reviewCarousel);
      const markers = $$(".satisfaction-carousel-markers button", controls);
      const arrows = $$("[data-review-step]", controls);
      const status = $("[data-review-carousel-status]", reviewCarousel);
      const slides = [...track.children];
      let positions = [];
      let currentMarker = -1;
      let settledIndex = 0;
      let targetIndex = null;
      let frame = 0;
      let settleTimer;
      let trackWidth;

      function nearestReview() {
        const left = track.scrollLeft;
        return positions.reduce((nearest, position, index) =>
          Math.abs(position - left) < Math.abs(positions[nearest] - left) ? index : nearest, 0);
      }

      function markReview(index) {
        if (index === currentMarker) return;
        markers[currentMarker]?.removeAttribute("aria-current");
        markers[index].setAttribute("aria-current", "true");
        currentMarker = index;
        arrows[0].setAttribute("aria-disabled", String(index === 0));
        arrows[1].setAttribute("aria-disabled", String(index === positions.length - 1));
      }

      function settleReview() {
        targetIndex = null;
        const index = nearestReview();
        markReview(index);
        if (index === settledIndex) return;
        settledIndex = index;
        const lastVisible = index + slides.length - positions.length + 1;
        status.textContent = lastVisible === index + 1
          ? `Review ${index + 1} of ${slides.length}`
          : `Reviews ${index + 1} to ${lastVisible} of ${slides.length}`;
      }

      function scrollToReview(index) {
        if (index < 0 || index >= positions.length) return;
        targetIndex = index;
        markReview(index);
        const atTarget = Math.abs(track.scrollLeft - positions[index]) < 1;
        track.scrollTo({ left: positions[index], behavior: atTarget ? "instant" : "auto" });
        if (atTarget) settleReview();
      }

      function sizeReviewTrack() {
        const width = track.getBoundingClientRect().width;
        if (width === trackWidth) return;
        trackWidth = width;
        const maxScroll = track.scrollWidth - track.clientWidth;
        const firstLeft = slides[0].getBoundingClientRect().left;
        positions = slides.map((slide) => Math.min(maxScroll, slide.getBoundingClientRect().left - firstLeft))
          .filter((position, index, offsets) => index === 0 || position - offsets[index - 1] > 1);
        controls.hidden = positions.length < 2;
        markers.forEach((marker, index) => { marker.hidden = index >= positions.length; });
        targetIndex = null;
        markers[currentMarker]?.removeAttribute("aria-current");
        currentMarker = -1;
        settledIndex = nearestReview();
        markReview(settledIndex);
      }

      arrows.forEach((arrow) => arrow.addEventListener("click", () => {
        scrollToReview((targetIndex ?? nearestReview()) + Number(arrow.dataset.reviewStep));
      }));
      markers.forEach((marker, index) => marker.addEventListener("click", () => scrollToReview(index)));
      track.addEventListener("pointerdown", () => { targetIndex = null; });
      track.addEventListener("scroll", () => {
        if (targetIndex === null && !frame) {
          frame = requestAnimationFrame(() => {
            if (targetIndex === null) markReview(nearestReview());
            frame = 0;
          });
        }
        if (!("onscrollend" in track)) {
          clearTimeout(settleTimer);
          settleTimer = setTimeout(settleReview, 150);
        }
      }, { passive: true });
      if ("onscrollend" in track) track.addEventListener("scrollend", settleReview);

      sizeReviewTrack();
      new ResizeObserver(sizeReviewTrack).observe(track);
    }

    function toast(msg, type = "ok") {
      const host = $("#toasts");
      const el = document.createElement("div");
      el.className = `toast toast-${type}`;
      el.setAttribute("role", type === "error" ? "alert" : "status");
      el.textContent = msg;
      host.append(el);
      setTimeout(() => el.remove(), 4500);
    }

    // Scroll reveal: plays a fade-up when an element first touches the viewport. There is no resting hidden
    // state, so content stays visible without JS, in print and in full-page screenshots.
    if (!prefersReducedMotion() && "IntersectionObserver" in window) {
      const ease = "cubic-bezier(0.22, 1, 0.36, 1)";
      let initialPass = true;
      const revealObs = new IntersectionObserver((entries, obs) => {
        let batchIndex = 0;
        for (const entry of entries) {
          if (!entry.isIntersecting) continue;
          obs.unobserve(entry.target);
          if (initialPass) continue; // already on screen at load: leave it alone
          const el = entry.target;
          if (el.classList.contains("rail-progress")) {
            const vertical = el.offsetHeight > el.offsetWidth;
            el.animate([{ scale: vertical ? "1 0" : "0 1" }, { scale: "1 1" }], { duration: 500, easing: ease, fill: "backwards" });
            continue;
          }
          el.animate([{ opacity: 0, translate: "0 14px" }, { opacity: 1, translate: "0 0" }], {
            duration: 400,
            delay: Math.min(batchIndex++, 6) * 60,
            easing: ease,
            fill: "backwards",
          });
        }
        initialPass = false;
      });
      $$(".service-tile, .commitments > li, .workflow-step, .track-stage, #reviews .wrap-wide > :not(.satisfaction-header), .faq-list details, .inquiry-panel, .map-card, .rail-progress")
        .filter((el) => !el.closest("[hidden]"))
        .forEach((el) => revealObs.observe(el));
    }

    // Measure natural header row width rather than guessing a breakpoint
    const header = $("#site-header");
    const headerInner = $("#header-inner");
    const menu = $("#site-menu");
    let lastMeasuredWidth = 0;

    function updateNavLayout() {
      const currentWidth = header.clientWidth;
      const isWide = header.classList.contains("is-wide");
      if (!isWide && currentWidth <= lastMeasuredWidth && lastMeasuredWidth !== 0) return;

      const wasOpen = !isWide && menu.matches(":popover-open, .\\:popover-open");
      header.classList.add("is-measuring");
      header.classList.add("is-wide");
      menu.removeAttribute("popover");

      const fits = headerInner.scrollWidth <= headerInner.clientWidth;
      lastMeasuredWidth = currentWidth;

      if (!fits) {
        header.classList.remove("is-wide");
        menu.setAttribute("popover", "auto");
        if (wasOpen) menu.showPopover?.();
      }
      requestAnimationFrame(() => header.classList.remove("is-measuring"));
    }

    const navObserver = new ResizeObserver(updateNavLayout);
    navObserver.observe(header);
    navObserver.observe(menu);
    updateNavLayout();

    menu.addEventListener("click", (e) => {
      if (e.target.closest("a") && !header.classList.contains("is-wide")) {
        menu.hidePopover?.();
      }
    });

    if (!CSS.supports("container-type", "scroll-state")) {
      let lastY = scrollY;
      addEventListener("scroll", () => {
        const y = Math.max(0, Math.min(scrollY, document.documentElement.scrollHeight - innerHeight));
        if (y === lastY) return;
        header.classList.toggle("is-hidden", y > lastY && y > header.offsetHeight);
        lastY = y;
      }, { passive: true });
    }

    const sectionObserver = new IntersectionObserver((entries) => {
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        $$(".site-menu a[href^='#']").forEach((a) => {
          if (a.getAttribute("href") === `#${entry.target.id}`) {
            a.setAttribute("aria-current", "true");
          } else {
            a.removeAttribute("aria-current");
          }
        });
      }
    }, { rootMargin: "-40% 0px -55% 0px" });
    $$("main section[id]").forEach((s) => sectionObserver.observe(s));

    // Services: compact popular default with "View more services" toggle + tabs + search
    const tabs = $$('[role="tab"]');
    const serviceGroups = $$(".service-group");
    const searchInput = $("#service-filter");
    const emptyNotice = $("#no-service-match");
    const moreWrap = $("#more-services-wrap");
    const moreBtn = $("#toggle-more-services");
    const tabAll = $("#tab-all");
    let currentCategory = "all";
    let showAllInDefault = false;

    function filterServices() {
      if (!searchInput || !tabAll) return;
      const query = searchInput.value.trim().toLowerCase();
      const panel = $("#services-panel");
      const popularCount = Number(tabAll.dataset.popularCount || 0);
      const totalCount = Number(tabAll.dataset.totalCount || 0);
      const hasPopular = popularCount > 0;
      const expandExtras = !hasPopular || showAllInDefault || currentCategory !== "all" || query.length > 0;

      const updateDOM = () => {
        tabs.forEach((t) => {
          const selected = t.id === `tab-${currentCategory}`;
          t.setAttribute("aria-selected", selected);
          t.tabIndex = selected ? 0 : -1;
        });
        panel?.setAttribute("aria-labelledby", `tab-${currentCategory}`);

        let visibleTotal = 0;
        serviceGroups.forEach((group) => {
          const catMatch = currentCategory === "all" || group.dataset.category === currentCategory;
          let groupMatches = 0;
          $$(".service-grid li", group).forEach((li) => {
            const isExtra = li.hasAttribute("data-extra");
            const text = li.textContent.toLowerCase();
            const showItem = catMatch && (expandExtras || !isExtra) && (!query || text.includes(query));
            li.hidden = !showItem;
            if (showItem) groupMatches++;
          });
          group.hidden = !catMatch || groupMatches === 0;
          visibleTotal += groupMatches;
        });

        const moreCount = Number(moreBtn?.dataset.moreCount || 0);
        if (moreWrap) {
          moreWrap.hidden = !hasPopular || currentCategory !== "all" || query.length > 0 || moreCount === 0;
        }
        if (moreBtn) {
          moreBtn.setAttribute("aria-expanded", String(showAllInDefault));
          moreBtn.textContent = showAllInDefault ? "Show fewer services" : `View more services (${moreCount} more)`;
        }
        tabAll.textContent = (!hasPopular || showAllInDefault) ? `All (${totalCount})` : `Popular (${popularCount})`;
        if (emptyNotice) {
          emptyNotice.hidden = visibleTotal > 0;
        }
      };

      if (document.startViewTransition && !prefersReducedMotion()) {
        document.startViewTransition(updateDOM);
      } else {
        updateDOM();
      }
    }

    moreBtn?.addEventListener("click", () => {
      showAllInDefault = !showAllInDefault;
      filterServices();
    });

    tabs.forEach((tab, idx) => {
      tab.addEventListener("click", () => {
        currentCategory = tab.id.replace("tab-", "");
        filterServices();
      });
      tab.addEventListener("keydown", (e) => {
        let next = null;
        if (e.key === "ArrowRight") next = tabs[(idx + 1) % tabs.length];
        else if (e.key === "ArrowLeft") next = tabs[(idx - 1 + tabs.length) % tabs.length];
        else if (e.key === "Home") next = tabs[0];
        else if (e.key === "End") next = tabs[tabs.length - 1];
        if (next) {
          e.preventDefault();
          next.focus();
          currentCategory = next.id.replace("tab-", "");
          filterServices();
        }
      });
    });

    searchInput?.addEventListener("input", filterServices);

    const serviceIssueRules = [
      [/lcd|screen|display|glass|touch/i, "LCD / Screen Problem"],
      [/charg|port/i, "Charging Port"],
      [/batter|power/i, "Battery / Power Issue"],
      [/water|liquid/i, "Water / Liquid Damage"],
      [/software|boot|firmware|update/i, "Software / Bootloop"],
      [/board|hardware|short/i, "Board / Hardware Repair"],
    ];

    $("#issue_category")?.addEventListener("change", (e) => {
      if (e.target.dataset.autofilling !== "true") delete e.target.dataset.autofilled;
    });

    function fillInquiryIssue(serviceName) {
      const select = $("#issue_category");
      if (!select || (select.value !== "" && select.dataset.autofilled !== "true")) return false;
      const match = serviceIssueRules.find(([pattern]) => pattern.test(serviceName));
      const category = match ? match[1] : "Other Concern";
      if (![...select.options].some((option) => option.value === category)) return false;
      select.value = category;
      select.dataset.autofilled = "true";
      select.dataset.autofilling = "true";
      select.dispatchEvent(new Event("change", { bubbles: true }));
      delete select.dataset.autofilling;
      const otherIssue = $("#other_issue");
      if (category === "Other Concern" && otherIssue) otherIssue.value = serviceName;
      return true;
    }

    function selectServiceAndScroll(serviceName) {
      $$(".service-tile").forEach((tile) => {
        tile.setAttribute("aria-pressed", tile.dataset.service === serviceName);
      });
      const added = fillInquiryIssue(serviceName);
      $("#inquiry").scrollIntoView({ behavior: prefersReducedMotion() ? "auto" : "smooth" });
      setTimeout(() => $("#name").focus({ preventScroll: true }), 420);
      toast(added ? `Added ${serviceName} to your inquiry.` : "Your inquiry form is below.");
    }

    $$("[data-service]").forEach((btn) => {
      btn.addEventListener("click", () => selectServiceAndScroll(btn.dataset.service));
    });

    async function copyShopAddress() {
      const addr = $("#shop-address").textContent.trim();
      try {
        await navigator.clipboard.writeText(addr);
        toast("Shop address copied.");
      } catch {
        toast("Address: " + addr);
      }
    }

    $("#copy-address")?.addEventListener("click", copyShopAddress);
    $("#map-copy-address")?.addEventListener("click", copyShopAddress);

    const shopMapIframe = $("#shop-map-iframe");
    let currentMapType = "m";
    let currentMapZoom = 18;

    const updateShopMap = () => {
      if (!shopMapIframe) return;
      const baseEmbed = shopMapIframe.dataset.embedUrl || shopMapIframe.src;
      try {
        const parsed = new URL(baseEmbed);
        if (parsed.pathname === "/maps" || parsed.searchParams.has("output")) {
          parsed.searchParams.set("z", String(currentMapZoom));
          parsed.searchParams.set("t", currentMapType);
          shopMapIframe.src = parsed.toString();
        }
      } catch {}
    };

    $$(".map-view-btn").forEach((btn) => {
      btn.addEventListener("click", () => {
        currentMapType = btn.dataset.mapType || "m";
        $$(".map-view-btn").forEach((b) => b.setAttribute("aria-pressed", String(b === btn)));
        updateShopMap();
      });
    });

    $("#map-zoom-in")?.addEventListener("click", () => {
      currentMapZoom = Math.min(20, currentMapZoom + 1);
      updateShopMap();
    });

    $("#map-zoom-out")?.addEventListener("click", () => {
      currentMapZoom = Math.max(14, currentMapZoom - 1);
      updateShopMap();
    });

    // Accessible :user-invalid + ARIA synchronization + polite live-region announcer
    const linkError = (el, shown) => {
      const errorId = el.dataset.error;
      if (!errorId) return;
      const ids = (el.getAttribute("aria-describedby") || "")
        .split(/\s+/)
        .filter((id) => id && id !== errorId);
      if (shown) ids.push(errorId);
      if (ids.length) el.setAttribute("aria-describedby", ids.join(" "));
      else el.removeAttribute("aria-describedby");
    };

    const announcer = document.createElement("div");
    announcer.setAttribute("aria-live", "polite");
    announcer.classList.add("visually-hidden");
    document.body.append(announcer);
    let announceTimer;
    let announcedField;

    const announceError = (el) => {
      const error = document.getElementById(el.dataset.error);
      if (!error) return;
      const label = el.labels?.[0] ? `${el.labels[0].textContent.trim()}: ` : "";
      clearTimeout(announceTimer);
      announcer.textContent = "";
      announcedField = el;
      announceTimer = setTimeout(() => {
        announcer.textContent = label + error.textContent.replace(/\s+/g, " ").trim();
      }, 500);
    };

    const supportsUserInvalid = CSS.supports("selector(:user-invalid)");
    const dirtyState = new WeakMap();
    const flagged = new WeakSet();
    const announced = new WeakSet();

    const syncAria = (el, announce = false) => {
      if (!el.matches?.("input, select, textarea")) return;
      const invalid = supportsUserInvalid
        ? el.matches(":user-invalid")
        : el.classList.contains("user-invalid-fallback");

      if (invalid) {
        if (announce && !announced.has(el)) {
          announceError(el);
          announced.add(el);
        }
        el.setAttribute("aria-invalid", "true");
        linkError(el, true);
        flagged.add(el);
      } else if (flagged.has(el) || el.getAttribute("aria-invalid") !== "true") {
        el.setAttribute("aria-invalid", "false");
        linkError(el, false);
        flagged.delete(el);
        announced.delete(el);
        if (announcedField === el) {
          clearTimeout(announceTimer);
          announcer.textContent = "";
        }
      }
    };

    $$("input, select, textarea").forEach((el) => syncAria(el));

    if (!supportsUserInvalid) {
      const updateFallback = (input) => {
        const isValid = input.validity.valid;
        input.classList.toggle("user-invalid-fallback", !isValid);
        input.classList.toggle("user-valid-fallback", isValid);
      };
      document.addEventListener("blur", (e) => {
        const el = e.target;
        if (!el.checkValidity) return;
        const state = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
        state.hasBlurred = true;
        dirtyState.set(el, state);
        if (state.hasInteracted) updateFallback(el);
      }, true);
      document.addEventListener("input", (e) => {
        const el = e.target;
        if (!el.checkValidity) return;
        const state = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
        state.hasInteracted = true;
        dirtyState.set(el, state);
        if (state.hasBlurred) updateFallback(el);
      });
      document.addEventListener("change", (e) => {
        const el = e.target;
        if (!el.checkValidity) return;
        const state = dirtyState.get(el) || { hasInteracted: false, hasBlurred: false };
        state.hasInteracted = true;
        dirtyState.set(el, state);
        if (state.hasBlurred) updateFallback(el);
      });
    }

    document.addEventListener("blur", (e) => syncAria(e.target, true), true);
    document.addEventListener("input", (e) => {
      if (e.target.hasAttribute?.("aria-invalid")) syncAria(e.target);
    });
    document.addEventListener("change", (e) => syncAria(e.target, true), true);

    const inquiryForm = $("#inquiry-form");
    const issueCategorySelect = $("#issue_category");
    const otherIssueWrap = $("#other-issue-field");
    const otherIssueInput = $("#other_issue");

    const syncOtherIssueField = (shouldFocus = false) => {
      if (!issueCategorySelect || !otherIssueWrap || !otherIssueInput) return;
      const isOther = issueCategorySelect.value === "Other Concern";
      otherIssueWrap.hidden = !isOther;
      otherIssueInput.disabled = !isOther;
      otherIssueInput.required = isOther;
      if (!isOther) {
        otherIssueInput.value = "";
        otherIssueInput.classList.remove("user-invalid-fallback", "user-valid-fallback");
        otherIssueInput.setAttribute("aria-invalid", "false");
        linkError(otherIssueInput, false);
      } else if (shouldFocus) {
        otherIssueInput.focus();
      }
    };

    issueCategorySelect?.addEventListener("change", () => syncOtherIssueField(true));
    syncOtherIssueField(false);

    inquiryForm.addEventListener("submit", async (e) => {
      e.preventDefault();
      let firstInvalid = null;
      for (const field of inquiryForm.elements) {
        if (!field.checkValidity) continue;
        if (!field.checkValidity()) {
          if (!supportsUserInvalid) {
            field.classList.add("user-invalid-fallback");
            field.classList.remove("user-valid-fallback");
          }
          announced.add(field);
          syncAria(field);
          firstInvalid ??= field;
        }
      }
      if (firstInvalid) {
        firstInvalid.focus();
        toast("Check the highlighted fields.", "error");
        return;
      }

      const submitBtn = inquiryForm.querySelector('button[type="submit"]');
      const originalText = submitBtn.textContent;
      submitBtn.disabled = true;
      submitBtn.textContent = "Sending…";

      try {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
        const res = await fetch(inquiryForm.action, {
          method: "POST",
          headers: {
            "Accept": "application/json",
            "X-CSRF-TOKEN": csrf,
          },
          body: new FormData(inquiryForm),
        });
        const data = await res.json();
        if (!res.ok) {
          const msg = data?.message || "Please check your inquiry details and try again.";
          toast(msg, "error");
          submitBtn.disabled = false;
          submitBtn.textContent = originalText;
          return;
        }

        const customerNameRaw = String(inquiryForm.elements?.name?.value || "").trim();
        const firstName = customerNameRaw.split(/\s+/)[0] || "";
        const deviceBrand = String(inquiryForm.elements?.device_brand?.value || "").trim();
        const deviceModel = String(inquiryForm.elements?.device_model?.value || "").trim();
        const deviceLabel = [deviceBrand, deviceModel].filter(Boolean).join(" ");

        $("#inquiry-ticket-number").textContent = data.reference_number;
        const link = $("#inquiry-tracking-link");
        link.href = data.conversation_url;
        inquiryForm.hidden = true;
        const ok = $("#inquiry-success");
        ok.hidden = false;

        const inquiryModal = $("#inquiry-success-dialog");
        if (inquiryModal) {
          const modalTitle = $("#inquiry-modal-title");
          const modalGreeting = $("#inquiry-modal-greeting");
          const modalRef = $("#inquiry-modal-ref-code");
          const modalLink = $("#inquiry-modal-link");

          if (modalTitle) {
            modalTitle.textContent = firstName ? `Thanks, ${firstName}. Inquiry sent.` : "Inquiry sent.";
          }
          if (modalGreeting) {
            const devicePhrase = deviceLabel ? `your ${deviceLabel}` : "your device";
            modalGreeting.textContent = `We'll email you about ${devicePhrase}. Keep this reference to follow up.`;
          }
          if (modalRef) modalRef.textContent = data.reference_number || "—";
          if (modalLink) modalLink.href = data.conversation_url || "{{ route('inquiry.track') }}";

          inquiryModal.removeAttribute("data-closing");
          inquiryModal.showModal();
        } else {
          ok.focus();
          toast(data.message || "Inquiry sent.");
        }
      } catch {
        toast("Couldn't send. Check your connection and try again.", "error");
        submitBtn.disabled = false;
        submitBtn.textContent = originalText;
      }
    });

    const inquirySuccessDialog = $("#inquiry-success-dialog");
    const inquiryModalClose = $("#inquiry-modal-close");
    const inquiryModalCopy = $("#inquiry-modal-copy");

    const supportsTopLayerExit = () => CSS.supports("transition-behavior", "allow-discrete");

    async function closeInquiryDialog() {
      if (!inquirySuccessDialog?.open) return;
      if (!supportsTopLayerExit() && !prefersReducedMotion()) {
        inquirySuccessDialog.setAttribute("data-closing", "");
        const anims = inquirySuccessDialog.getAnimations({ subtree: true });
        if (anims.length) {
          await Promise.race([
            Promise.allSettled(anims.map((a) => a.finished)),
            new Promise((r) => setTimeout(r, 800))
          ]);
        }
        if (!inquirySuccessDialog.hasAttribute("data-closing")) return;
        inquirySuccessDialog.removeAttribute("data-closing");
      }
      inquirySuccessDialog.close();
      $("#inquiry-success")?.focus();
    }

    inquiryModalClose?.addEventListener("click", closeInquiryDialog);
    inquirySuccessDialog?.addEventListener("click", (e) => {
      if (e.target === inquirySuccessDialog) closeInquiryDialog();
    });
    inquirySuccessDialog?.addEventListener("cancel", (e) => {
      e.preventDefault();
      closeInquiryDialog();
    });
    inquiryModalCopy?.addEventListener("click", async () => {
      const code = $("#inquiry-modal-ref-code")?.textContent?.trim() || "";
      if (!code || code === "—") return;
      try {
        await navigator.clipboard.writeText(code);
        toast(`Reference ${code} copied.`);
      } catch {
        toast(`Reference: ${code}`);
      }
    });

    const trackForm = $("#track-form");
    const trackRef = trackForm?.elements?.ref;
    const trackNotFound = $("#track-not-found");
    const trackSubmitBtn = $("#track-submit-btn");

    const normalizeTrackRef = (value) => String(value || "")
      .replace(/[\s\u200B-\u200D\uFEFF]+/g, "")
      .trim();

    if (trackForm && trackRef) {
      const clearTrackErrors = () => {
        if (trackNotFound) {
          trackNotFound.hidden = true;
          trackNotFound.textContent = "";
        }
        trackRef.setCustomValidity("");
        trackRef.classList.remove("user-invalid-fallback");
        trackRef.setAttribute("aria-invalid", "false");
        flagged.delete(trackRef);
        announced.delete(trackRef);
        linkError(trackRef, false);
      };

      trackRef.addEventListener("paste", (e) => {
        const pasted = e.clipboardData?.getData("text");
        if (typeof pasted === "string") {
          e.preventDefault();
          const cleaned = normalizeTrackRef(pasted);
          const start = trackRef.selectionStart ?? trackRef.value.length;
          const end = trackRef.selectionEnd ?? trackRef.value.length;
          const next = trackRef.value.slice(0, start) + cleaned + trackRef.value.slice(end);
          trackRef.value = normalizeTrackRef(next);
          clearTrackErrors();
          return;
        }
        requestAnimationFrame(() => {
          trackRef.value = normalizeTrackRef(trackRef.value);
          clearTrackErrors();
        });
      });

      trackRef.addEventListener("input", () => {
        const cleaned = normalizeTrackRef(trackRef.value);
        if (cleaned !== trackRef.value) {
          trackRef.value = cleaned;
        }
        clearTrackErrors();
      });

      trackForm.addEventListener("submit", async (e) => {
        e.preventDefault();
        trackRef.value = normalizeTrackRef(trackRef.value);

        if (trackNotFound) {
          trackNotFound.hidden = true;
          trackNotFound.textContent = "";
        }

        if (trackRef.value.length < 3) {
          trackRef.setCustomValidity("Enter a valid repair or inquiry reference number.");
          trackRef.classList.add("user-invalid-fallback");
          trackRef.setAttribute("aria-invalid", "true");
          flagged.add(trackRef);
          linkError(trackRef, true);
          announced.add(trackRef);
          trackRef.focus();
          return;
        }
        trackRef.setCustomValidity("");

        const originalLabel = trackSubmitBtn?.textContent || "Search";
        if (trackSubmitBtn) {
          trackSubmitBtn.disabled = true;
          trackSubmitBtn.textContent = "Checking...";
        }

        try {
          const actionPath = trackForm.getAttribute("action") || "/track";
          const url = new URL(actionPath, window.location.origin);
          url.searchParams.set("ref", trackRef.value);

          const res = await fetch(url.toString(), {
            headers: { "Accept": "application/json" },
          });
          const data = await res.json().catch(() => ({}));

          if (res.ok && data.found && data.redirect_url) {
            window.location.href = data.redirect_url;
            return;
          }

          trackRef.classList.add("user-invalid-fallback");
          trackRef.setAttribute("aria-invalid", "true");
          flagged.add(trackRef);
          if (trackNotFound) {
            trackNotFound.textContent = data.message || "We could not find a repair or inquiry with that reference number. Please check your reference number and try again.";
            trackNotFound.hidden = false;
            trackRef.setAttribute("aria-describedby", "track-not-found");
          }
          trackRef.focus();
        } catch {
          if (trackNotFound) {
            trackNotFound.textContent = "Could not check that reference number right now. Please try again.";
            trackNotFound.hidden = false;
          }
        } finally {
          if (trackSubmitBtn) {
            trackSubmitBtn.disabled = false;
            trackSubmitBtn.textContent = originalLabel;
          }
        }
      });
    }

    const lpThemeToggle = $("#lp-theme-toggle");
    const lpColorMeta = document.querySelector('meta[name="color-scheme"]');
    if (lpThemeToggle && lpColorMeta) {
      const syncLpThemeButton = (mode) => {
        const isDark = mode === "dark";
        lpThemeToggle.setAttribute("aria-pressed", String(isDark));
        lpThemeToggle.setAttribute("aria-label", isDark ? "Switch to light mode" : "Switch to dark mode");
        lpThemeToggle.title = isDark ? "Switch to light mode" : "Switch to dark mode";
      };

      syncLpThemeButton(lpColorMeta.content);

      lpThemeToggle.addEventListener("click", () => {
        const next = lpColorMeta.content === "dark" ? "light" : "dark";
        const update = () => {
          lpColorMeta.content = next;
          try {
            localStorage.setItem("color-scheme", next);
            localStorage.setItem("landing-color-scheme", next);
          } catch {}
          syncLpThemeButton(next);
        };

        if (!prefersReducedMotion() && typeof document.startViewTransition === "function") {
          document.startViewTransition(update);
        } else {
          update();
        }
      });
    }
  </script>
</body>
</html>
