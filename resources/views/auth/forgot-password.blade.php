<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('color-scheme');
                document.querySelector('meta[name="color-scheme"]').content = (saved === 'light' || saved === 'dark') ? saved : 'light dark';
            } catch (e) {}
        })();
    </script>
    <title>Forgot Password - iRepair Service Center</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
    @include('partials.skeleton-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body.auth-body {
            margin: 0;
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            background: var(--auth-page);
            color: var(--auth-text);
            font-family: var(--font-auth);
            transition: background-color 150ms ease, color 150ms ease;
        }
        .brand-mark {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            border: 2px solid #F5A623;
            overflow: hidden;
            background: #0B0B0C;
            box-shadow: 0 6px 18px -6px rgba(245, 166, 35, 0.45);
            flex-shrink: 0;
        }
        .brand-mark img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            transform: scale(1.06);
        }
        .auth-card {
            width: 100%;
            max-width: 430px;
            background: var(--auth-card);
            border: 1px solid var(--auth-border);
            border-radius: 14px;
            padding: 32px 24px;
        }
        @media (min-width: 640px) {
            .auth-card {
                padding: 36px 36px;
            }
        }
        .auth-input {
            width: 100%;
            height: 46px;
            padding: 0 14px;
            font: inherit;
            font-size: max(1rem, 15px);
            background: var(--auth-input-bg);
            color: var(--auth-text);
            border: 1px solid var(--auth-input-border);
            border-radius: 10px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .auth-input--icon { padding-left: 42px; }
        .auth-input::placeholder { color: var(--auth-placeholder); }
        .auth-input:focus {
            border-color: var(--auth-accent-hover);
            box-shadow: 0 0 0 3px var(--auth-ring);
            outline: none;
        }
        .auth-input[aria-invalid="true"] { border-color: var(--auth-field-error); }
        .auth-btn {
            width: 100%;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            background: var(--auth-accent);
            color: #111;
            border: 0;
            border-radius: 8px;
            font: inherit;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
        .auth-btn:hover { background: var(--auth-accent-hover); }
        .auth-btn:disabled { opacity: 0.75; cursor: default; }
        .auth-alert {
            padding: 10px 12px;
            font-size: 14px;
            line-height: 20px;
            color: var(--auth-error);
            background: var(--auth-error-bg);
            border: 1px solid var(--auth-error-border);
            border-radius: 8px;
        }
        .auth-success {
            padding: 11px 13px;
            font-size: 14px;
            line-height: 20px;
            color: #14532D;
            background: #ECFDF3;
            border: 1px solid #A7F3D0;
            border-radius: 8px;
        }
        @media (prefers-color-scheme: dark) {
            :root:not(:has(> head > meta[name="color-scheme"][content="light"])) .auth-success {
                color: #86EFAC;
                background: #0F291E;
                border-color: #166534;
            }
        }
        :root:has(> head > meta[name="color-scheme"][content="dark"]) .auth-success {
            color: #86EFAC;
            background: #0F291E;
            border-color: #166534;
        }
        .spinner {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 2px solid rgba(17, 17, 17, 0.3);
            border-top-color: #111;
            animation: spin 0.7s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) {
            .spinner { animation: none; }
            .auth-body { transition: none; }
        }
    </style>
</head>
<body class="auth-body">
@include('partials.skeleton-auth')

<main class="auth-live-content flex-1 w-full flex items-center justify-center px-4 py-10">
    <div class="auth-card">
        <div class="flex items-center gap-3 mb-7">
            <div class="brand-mark">
                <img src="{{ asset('assets/logo.jpg') }}" alt="iRepair Gadget Service Center">
            </div>
            <div>
                <span class="block text-base font-bold tracking-tight leading-none">iRepair</span>
                <span class="block text-xs font-medium mt-1" style="color: var(--auth-muted);">Gadget Service Center</span>
            </div>
        </div>

        <h1 class="m-0 text-2xl sm:text-[26px] leading-tight font-bold tracking-tight">Forgot your password?</h1>
        <p class="mt-2 mb-6 text-sm leading-6" style="color: var(--auth-muted);">
            Enter your registered email address and we'll send you a link to reset your password.
        </p>

        @if(session('status'))
            <div class="auth-success mb-5" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if(session('auth_error'))
            <div class="auth-alert mb-5" role="alert">
                {{ session('auth_error') }}
            </div>
        @endif

        <form id="forgot-form" data-skeleton-bar-only action="{{ route('password.email') }}" method="POST" novalidate>
            @csrf
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-1.5">
                    <label for="email" class="text-[13px] font-medium">Email address</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5" style="color: var(--auth-muted);" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        </span>
                        <input id="email"
                               class="auth-input auth-input--icon"
                               type="email"
                               name="email"
                               value="{{ old('email') }}"
                               autocomplete="email"
                               spellcheck="false"
                               autocorrect="off"
                               autocapitalize="none"
                               enterkeyhint="send"
                               placeholder="Enter your staff email address"
                               required
                               autofocus
                               @if($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                    </div>
                    <p id="email-error" class="m-0 text-[13px] leading-[18px]" style="color: var(--auth-error);" role="alert" @unless($errors->has('email')) hidden @endunless>
                        {{ $errors->first('email') }}
                    </p>
                </div>

                <button type="submit" id="submit-btn" class="auth-btn mt-1">
                    <span id="spinner" class="spinner" hidden aria-hidden="true"></span>
                    <span id="btn-label">Send Reset Link</span>
                </button>
            </div>
        </form>

        <div class="mt-6 pt-5 border-t text-center" style="border-color: var(--auth-border);">
            <a href="{{ route('login') }}" class="inline-flex items-center justify-center gap-1.5 min-h-[40px] text-sm font-medium hover:underline no-underline" style="color: var(--auth-link);">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                <span>Back to Login</span>
            </a>
        </div>
    </div>
</main>

<script>
(function () {
    var meta = document.querySelector('meta[name="color-scheme"]');
    window.addEventListener('storage', function (e) {
        if (e.key === 'color-scheme' && meta) {
            meta.content = (e.newValue === 'light' || e.newValue === 'dark') ? e.newValue : 'light dark';
        }
    });

    var form = document.getElementById('forgot-form');
    var email = document.getElementById('email');
    var emailErr = document.getElementById('email-error');
    var submitBtn = document.getElementById('submit-btn');
    var spinner = document.getElementById('spinner');
    var label = document.getElementById('btn-label');

    function setError(message) {
        if (message) {
            emailErr.textContent = message;
            emailErr.hidden = false;
            email.setAttribute('aria-invalid', 'true');
            email.setAttribute('aria-describedby', 'email-error');
        } else {
            emailErr.hidden = true;
            email.removeAttribute('aria-invalid');
            email.removeAttribute('aria-describedby');
        }
    }

    function setLoading(on) {
        submitBtn.disabled = on;
        spinner.hidden = !on;
        label.textContent = on ? 'Sending reset link...' : 'Send Reset Link';
    }

    email.addEventListener('input', function () { setError(''); });

    form.addEventListener('submit', function (e) {
        var val = email.value.trim();
        var msg = '';
        if (!val) {
            msg = 'Enter your email address.';
        } else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(val)) {
            msg = 'Enter a valid email address.';
        }

        setError(msg);
        if (msg) {
            e.preventDefault();
            email.focus();
            return;
        }
        setLoading(true);
    });

    window.addEventListener('pageshow', function () { setLoading(false); });
})();
</script>
</body>
</html>
