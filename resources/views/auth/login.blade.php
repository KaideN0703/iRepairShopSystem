<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Login — iRepair Gadget Service Center</title>
    <meta name="description" content="Staff login portal for iRepair Gadget Service Center management system.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@600;700&family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    {{-- Change 5: Restore ir-* color tokens for Tailwind consistency --}}
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'ir-void':         '#0B0B0C',
                        'ir-carbon':       '#17181A',
                        'ir-gold':         '#F5A623',
                        'ir-amber-deep':   '#B97A1A',
                        'ir-copper':       '#7A4A12',
                        'ir-bone':         '#EDE6D6',
                        'ir-signal-green': '#35D07F',
                        'ir-alert':        '#E5484D',
                    },
                    fontFamily: {
                        'display': ['Oswald', 'sans-serif'],
                        'body':    ['Inter', 'sans-serif'],
                        'mono':    ['JetBrains Mono', 'monospace'],
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    @vite(['resources/css/app.css'])

    <style>
        /* ── Tokens ────────────────────────────────────────────────── */
        :root {
            --gold:   #F5A623;
            --copper: #7A4A12;
            --void:   #0B0B0C;
            --carbon: #17181A;
            --bone:   #EDE6D6;
            --alert:  #E5484D;
        }

        *, *::before, *::after { box-sizing: border-box; }

        html, body {
            height: 100%;
            margin: 0;
            background-color: var(--void);
            color: var(--bone);
            font-family: 'Inter', sans-serif;
            overflow-x: hidden;
        }

        /* ── PCB hex tile ──────────────────────────────────────────── */
        .bg-pcb {
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='56' height='100'%3E%3Cpath d='M28 66 L56 50 L56 16 L28 0 L0 16 L0 50 Z' fill='none' stroke='%23F5A623' stroke-width='0.6' opacity='0.07'/%3E%3Cpath d='M28 100 L56 84 L56 50 L28 34 L0 50 L0 84 Z' fill='none' stroke='%23F5A623' stroke-width='0.6' opacity='0.07'/%3E%3C/svg%3E");
            background-size: 56px 100px;
        }

        /* ── Page shell ────────────────────────────────────────────── */
        .page-shell {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .page-center {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1rem;
        }

        /* ── Outer glow wrapper ─────────────────────────────────────── */
        .login-shell {
            width: 100%;
            max-width: 880px;
            position: relative;
        }

        .login-shell::before {
            content: '';
            position: absolute;
            inset: -60px;
            background: radial-gradient(ellipse 55% 45% at 50% 50%,
                rgba(245,166,35,0.09) 0%, transparent 70%);
            pointer-events: none;
            z-index: 0;
        }

        /* ── Split card ─────────────────────────────────────────────── */
        .login-card {
            position: relative;
            z-index: 1;
            display: flex;
            border-radius: 16px;
            overflow: hidden;
            box-shadow:
                0 0 0 1px rgba(122,74,18,0.55),
                0 0 0 3px rgba(245,166,35,0.05),
                0 32px 90px rgba(0,0,0,0.75),
                0  6px 28px rgba(0,0,0,0.55);
            animation: cardRise 0.42s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        @keyframes cardRise {
            from { opacity: 0; transform: translateY(20px) scale(0.98); }
            to   { opacity: 1; transform: translateY(0)    scale(1);    }
        }

        /* Gold top edge */
        .login-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 2px;
            background: linear-gradient(90deg,
                transparent 0%, #7A4A12 15%, #F5A623 50%, #7A4A12 85%, transparent 100%);
            z-index: 20;
        }

        /* ── Left decorative panel ──────────────────────────────────── */
        .panel-left {
            display: none;
            flex: 0 0 320px;
            background-color: #0F1012;
            position: relative;
            overflow: hidden;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 2.5rem 1.75rem;
            gap: 1.4rem;
        }

        @media (min-width: 768px) { .panel-left { display: flex; } }

        /* PCB on left panel */
        .panel-left-bg {
            position: absolute;
            inset: 0;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='56' height='100'%3E%3Cpath d='M28 66 L56 50 L56 16 L28 0 L0 16 L0 50 Z' fill='none' stroke='%23F5A623' stroke-width='0.6' opacity='0.10'/%3E%3Cpath d='M28 100 L56 84 L56 50 L28 34 L0 50 L0 84 Z' fill='none' stroke='%23F5A623' stroke-width='0.6' opacity='0.10'/%3E%3C/svg%3E");
            background-size: 56px 100px;
        }

        /* Divider between panels */
        .panel-left::after {
            content: '';
            position: absolute;
            top: 0; right: 0; bottom: 0;
            width: 1px;
            background: linear-gradient(180deg,
                transparent 0%,
                rgba(122,74,18,0.9) 20%,
                rgba(245,166,35,0.45) 50%,
                rgba(122,74,18,0.9) 80%,
                transparent 100%);
        }

        /* Change 2 & 3: Orb and scan-line removed — PCB hex tile provides
           sufficient texture; the button shimmer is the single delight moment. */

        /* Logo ring */
        .panel-logo {
            position: relative;
            z-index: 1;
            width: 118px; height: 118px;
            border-radius: 50%;
            overflow: hidden;
            border: 2px solid rgba(245,166,35,0.28);
            box-shadow:
                0 0 0 7px rgba(245,166,35,0.05),
                0 0 32px rgba(245,166,35,0.18);
            transition: box-shadow 0.3s ease, transform 0.3s ease;
            flex-shrink: 0;
        }

        .panel-logo:hover {
            transform: scale(1.04);
            box-shadow:
                0 0 0 7px rgba(245,166,35,0.10),
                0 0 44px rgba(245,166,35,0.28);
        }

        .panel-logo img {
            width: 100%; height: 100%;
            object-fit: cover;
            transform: scale(1.32);
            transform-origin: center;
        }

        /* Brand name */
        .panel-brand {
            position: relative; z-index: 1;
            font-family: 'Oswald', sans-serif;
            font-size: 1.1rem; font-weight: 700;
            letter-spacing: 0.08em; text-transform: uppercase;
            color: var(--gold); text-align: center; line-height: 1.35;
        }

        /* Horizontal rule */
        .panel-rule {
            position: relative; z-index: 1;
            width: 55%; height: 1px;
            background: linear-gradient(90deg,
                transparent, rgba(122,74,18,0.75), transparent);
        }

        /* Security badge */
        .panel-badge {
            position: relative; z-index: 1;
            display: inline-flex; align-items: center; gap: 0.4rem;
            padding: 0.28rem 0.75rem;
            background: rgba(245,166,35,0.06);
            border: 1px solid rgba(245,166,35,0.20);
            border-radius: 999px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.62rem; letter-spacing: 0.07em;
            color: var(--gold);
        }

        /* ── Right form panel ───────────────────────────────────────── */
        .panel-right {
            flex: 1;
            background-color: var(--carbon);
            padding: 2.25rem 1.75rem;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 0;
        }

        @media (min-width: 768px) { .panel-right { padding: 2.5rem 2.25rem; } }

        /* Mobile-only logo block */
        .mobile-header {
            display: flex; flex-direction: column;
            align-items: center; text-align: center;
            gap: 0.6rem; margin-bottom: 1.75rem;
        }

        @media (min-width: 768px) { .mobile-header { display: none; } }

        .mobile-logo {
            width: 78px; height: 78px;
            border-radius: 50%; overflow: hidden;
            border: 2px solid rgba(245,166,35,0.22);
            box-shadow: 0 0 18px rgba(245,166,35,0.12);
        }

        .mobile-logo img {
            width: 100%; height: 100%;
            object-fit: cover;
            transform: scale(1.32); transform-origin: center;
        }

        /* ── Form heading ───────────────────────────────────────────── */
        .form-title {
            font-family: 'Oswald', sans-serif;
            font-size: 1.5rem; font-weight: 700;
            letter-spacing: 0.03em; text-transform: uppercase;
            color: var(--bone); line-height: 1.2; margin: 0 0 0.35rem;
        }

        .form-title span { color: var(--gold); }

        .form-sub {
            font-size: 0.78rem;
            /* Change 4: 0.50→0.62 — safely clears WCAG AA 4.5:1 on #17181A */
            color: rgba(237,230,214,0.62);
            margin: 0 0 1.65rem; line-height: 1.55;
        }

        /* ── Fields ─────────────────────────────────────────────────── */
        .field { margin-bottom: 1rem; }

        .field-label {
            display: block;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.67rem; font-weight: 600;
            letter-spacing: 0.1em; text-transform: uppercase;
            color: rgba(237,230,214,0.65);
            margin-bottom: 0.4rem;
        }

        .input-row {
            display: flex; align-items: center;
            background-color: rgba(11,11,12,0.75);
            border: 1px solid rgba(122,74,18,0.60);
            border-radius: 8px;
            padding: 0.68rem 0.85rem;
            gap: 0.6rem;
            transition: border-color 180ms ease, box-shadow 180ms ease, background-color 180ms ease;
        }

        .input-row:focus-within {
            border-color: var(--gold);
            background-color: rgba(245,166,35,0.025);
            box-shadow: 0 0 0 3px rgba(245,166,35,0.10),
                        inset 0 1px 0 rgba(245,166,35,0.04);
        }

        .input-row:focus-within .fi { color: var(--gold); }

        .input-row.has-error {
            border-color: var(--alert);
            background-color: rgba(229,72,77,0.04);
            box-shadow: 0 0 0 3px rgba(229,72,77,0.09);
        }

        .input-row.has-error .fi { color: var(--alert); }

        .fi {
            color: rgba(122,74,18,0.85);
            font-size: 0.82rem; width: 14px;
            text-align: center; flex-shrink: 0;
            transition: color 180ms ease;
        }

        .input-row input {
            flex: 1; min-width: 0;
            background: transparent; border: none; outline: none;
            color: var(--bone); font-size: 0.875rem;
            font-family: 'Inter', sans-serif; padding: 0; line-height: 1.4;
        }

        .input-row input::placeholder { color: rgba(237,230,214,0.20); }

        /* ── Password toggle ────────────────────────────────────────── */
        .pw-toggle {
            background: transparent; border: none; cursor: pointer;
            color: rgba(237,230,214,0.28); font-size: 0.82rem;
            padding: 0; flex-shrink: 0; transition: color 150ms ease; line-height: 1;
        }

        .pw-toggle:hover { color: var(--gold); }

        /* ── Aux row ────────────────────────────────────────────────── */
        .aux-row {
            display: flex; align-items: center;
            justify-content: space-between;
            margin: 0.5rem 0 1.4rem;
        }

        .remember {
            display: flex; align-items: center; gap: 0.45rem;
            cursor: pointer; color: rgba(237,230,214,0.58);
            font-size: 0.74rem; transition: color 150ms ease;
            padding: 4px 4px 4px 0;
        }

        .remember:hover { color: var(--bone); }

        .remember input[type="checkbox"] {
            width: 15px; height: 15px;
            accent-color: var(--gold); cursor: pointer; flex-shrink: 0;
        }

        .link-aux {
            font-size: 0.71rem; color: rgba(185,122,26,0.80);
            text-decoration: none; transition: color 150ms ease; padding: 4px 0;
        }

        .link-aux:hover { color: var(--gold); }

        /* ── Submit button ──────────────────────────────────────────── */
        .btn-submit {
            width: 100%;
            padding: 0.85rem 1.25rem;
            background: linear-gradient(155deg, #F5A623 0%, #D08210 100%);
            color: #0B0B0C;
            font-family: 'Inter', sans-serif;
            font-weight: 700; font-size: 0.875rem;
            letter-spacing: 0.03em;
            border: none; border-radius: 8px; cursor: pointer;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
            position: relative; overflow: hidden;
            transition: transform 120ms ease, box-shadow 180ms ease, filter 180ms ease;
            box-shadow: 0 2px 14px rgba(245,166,35,0.22), 0 1px 4px rgba(0,0,0,0.40);
        }

        /* Shimmer sweep */
        .btn-submit::after {
            content: '';
            position: absolute; top: 0; bottom: 0;
            left: -100%; right: 100%;
            background: linear-gradient(90deg,
                transparent 0%, rgba(255,255,255,0.20) 50%, transparent 100%);
            transition: left 0.38s ease, right 0.38s ease;
        }

        .btn-submit:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 28px rgba(245,166,35,0.40), 0 2px 8px rgba(0,0,0,0.40);
            filter: brightness(1.06);
        }

        .btn-submit:hover:not(:disabled)::after {
            left: 100%; right: -100%;
        }

        .btn-submit:active:not(:disabled) {
            transform: scale(0.97) translateY(0);
            box-shadow: 0 1px 8px rgba(245,166,35,0.18);
            filter: brightness(0.94);
        }

        .btn-submit:disabled { opacity: 0.65; cursor: not-allowed; }

        /* ── Spinner ────────────────────────────────────────────────── */
        @keyframes spin { to { transform: rotate(360deg); } }

        .btn-spinner {
            width: 14px; height: 14px; display: inline-block; flex-shrink: 0;
            border: 2px solid rgba(11,11,12,0.25);
            border-top-color: #0B0B0C;
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
        }

        /* ── Error alert ────────────────────────────────────────────── */
        .alert-error {
            display: flex; align-items: flex-start; gap: 0.55rem;
            padding: 0.72rem 0.9rem; margin-bottom: 1.2rem;
            border-radius: 8px;
            background: rgba(229,72,77,0.08);
            border: 1px solid rgba(229,72,77,0.32);
            color: #F98080;
            font-size: 0.78rem; line-height: 1.5;
        }

        /* ── Footer ─────────────────────────────────────────────────── */
        .page-footer {
            border-top: 1px solid rgba(122,74,18,0.28);
            background-color: var(--void);
            padding: 0.62rem 1.5rem;
            text-align: center;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.67rem;
            color: rgba(122,74,18,0.65);
        }
    </style>
</head>
<body>

<div class="page-shell bg-pcb">
    <main class="page-center">
        <div class="login-shell">
            <div class="login-card">

                {{-- ── Left decorative panel ───────────────────── --}}
                <div class="panel-left">
                    {{-- Change 2 & 3: orb and scan-line removed --}}
                    <div class="panel-left-bg"></div>

                    <div class="panel-logo">
                        <img src="{{ asset('assets/eb2becaa-00dc-4db2-822d-a5fa787a3d54.jpeg') }}" alt="iRepair Logo">
                    </div>

                    <div class="panel-brand">iRepair<br>Gadget Service<br>Center</div>

                    <div class="panel-rule"></div>

                    {{-- Change 1: fake stats removed — replaced with real product copy --}}
                    <p style="position:relative;z-index:1;font-size:0.72rem;color:rgba(237,230,214,0.45);text-align:center;line-height:1.6;font-family:'Inter',sans-serif;max-width:200px;">
                        Your repair queue, job orders,<br>and inventory — all in one place.
                    </p>

                    <div class="panel-rule"></div>

                    <div class="panel-badge">
                        <i class="fa-solid fa-shield-halved"></i>
                        Staff Terminal Portal
                    </div>
                </div>

                {{-- ── Right form panel ────────────────────────── --}}
                <div class="panel-right">

                    {{-- Mobile-only header --}}
                    <div class="mobile-header">
                        <div class="mobile-logo">
                            <img src="{{ asset('assets/eb2becaa-00dc-4db2-822d-a5fa787a3d54.jpeg') }}" alt="iRepair Logo">
                        </div>
                        <div>
                            <div style="font-family:'Oswald',sans-serif;font-size:0.95rem;font-weight:700;text-transform:uppercase;letter-spacing:0.07em;color:#F5A623;">iRepair Gadget Service Center</div>
                            <div style="font-size:0.67rem;color:rgba(237,230,214,0.40);margin-top:2px;font-family:'JetBrains Mono',monospace;">Staff Terminal Portal</div>
                        </div>
                    </div>

                    {{-- Heading --}}
                    <h1 class="form-title">Welcome <span>back.</span></h1>
                    <p class="form-sub">Access your repair queue, job orders, and inventory.</p>

                    {{-- Error --}}
                    @if($errors->any())
                        <div class="alert-error" role="alert">
                            <i class="fa-solid fa-circle-xmark" style="margin-top:2px;flex-shrink:0;"></i>
                            <span>{{ $errors->first() }}</span>
                        </div>
                    @endif

                    {{-- Form --}}
                    <form id="login-form" action="{{ route('login') }}" method="POST">
                        @csrf

                        {{-- Email --}}
                        <div class="field">
                            <label class="field-label" for="email">Email Address</label>
                            <div class="input-row {{ $errors->has('email') ? 'has-error' : '' }}">
                                <i class="fa-solid fa-at fi"></i>
                                <input type="email" id="email" name="email"
                                    value="{{ old('email') }}" required
                                    autocomplete="email" placeholder="staff@irepair.com">
                            </div>
                        </div>

                        {{-- Password --}}
                        <div class="field">
                            <label class="field-label" for="password">Password</label>
                            <div class="input-row {{ $errors->has('password') ? 'has-error' : '' }}">
                                <i class="fa-solid fa-lock fi"></i>
                                <input type="password" id="password" name="password"
                                    required autocomplete="current-password" placeholder="••••••••">
                                <button type="button" id="pw-toggle" class="pw-toggle" aria-label="Show password" title="Show / hide password">
                                    <i id="pw-icon" class="fa-solid fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        {{-- Remember + link --}}
                        <div class="aux-row">
                            <label class="remember">
                                <input type="checkbox" name="remember">
                                <span>Remember session</span>
                            </label>
                            <a href="{{ route('status.index') }}" class="link-aux">Public Ticket Lookup</a>
                        </div>

                        {{-- Submit --}}
                        <button type="submit" id="login-btn" class="btn-submit">
                            <i id="login-icon" class="fa-solid fa-right-to-bracket" style="font-size:0.8rem;"></i>
                            <span id="login-label">Sign In to Terminal</span>
                        </button>
                    </form>

                </div>{{-- /panel-right --}}

            </div>{{-- /login-card --}}
        </div>{{-- /login-shell --}}
    </main>

    <footer class="page-footer">
        &copy; {{ date('Y') }} iRepair Gadget Service Center &mdash; Management System
    </footer>
</div>

<script>
(function () {
    /* Password show/hide */
    const pwInput = document.getElementById('password');
    const pwBtn   = document.getElementById('pw-toggle');
    const pwIcon  = document.getElementById('pw-icon');

    if (pwBtn && pwInput) {
        pwBtn.addEventListener('click', function () {
            const hidden = pwInput.type === 'password';
            pwInput.type   = hidden ? 'text' : 'password';
            pwIcon.className = hidden ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
            pwBtn.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
        });
    }

    /* Submit loading state */
    const form  = document.getElementById('login-form');
    const btn   = document.getElementById('login-btn');
    const label = document.getElementById('login-label');

    if (form && btn) {
        form.addEventListener('submit', function () {
            btn.disabled = true;
            document.getElementById('login-icon').outerHTML =
                '<span id="login-icon" class="btn-spinner"></span>';
            label.textContent = 'Signing in\u2026';
        });
    }
})();
</script>
</body>
</html>
