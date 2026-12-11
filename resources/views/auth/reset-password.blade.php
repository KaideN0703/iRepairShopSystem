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
    <title>Reset Password - iRepair Service Center</title>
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
            max-width: 440px;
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
        .auth-input--pw { padding-right: 48px; }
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
        .pw-rules {
            margin: 6px 0 0;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 4px;
            font-size: 12.5px;
            line-height: 18px;
            color: var(--auth-muted);
        }
        .pw-rule {
            display: flex;
            align-items: center;
            gap: 7px;
        }
        .pw-rule-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--auth-input-border);
            flex-shrink: 0;
        }
        .pw-rule.is-met {
            color: #15803D;
        }
        .pw-rule.is-met .pw-rule-dot {
            background: #15803D;
        }
        @media (prefers-color-scheme: dark) {
            :root:not(:has(> head > meta[name="color-scheme"][content="light"])) .pw-rule.is-met {
                color: #86EFAC;
            }
            :root:not(:has(> head > meta[name="color-scheme"][content="light"])) .pw-rule.is-met .pw-rule-dot {
                background: #86EFAC;
            }
        }
        :root:has(> head > meta[name="color-scheme"][content="dark"]) .pw-rule.is-met {
            color: #86EFAC;
        }
        :root:has(> head > meta[name="color-scheme"][content="dark"]) .pw-rule.is-met .pw-rule-dot {
            background: #86EFAC;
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

        <h1 class="m-0 text-2xl sm:text-[26px] leading-tight font-bold tracking-tight">Reset your password</h1>
        <p class="mt-2 mb-6 text-sm leading-6" style="color: var(--auth-muted);">
            Choose a strong new password for your staff account.
        </p>

        @if($errors->has('email') || $errors->has('token'))
            <div class="auth-alert mb-5" role="alert">
                {{ $errors->first('email') ?: $errors->first('token') }}
            </div>
        @endif

        <form id="reset-form" data-skeleton-bar-only action="{{ route('password.update') }}" method="POST" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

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
                               value="{{ old('email', $email) }}"
                               autocomplete="username"
                               spellcheck="false"
                               autocorrect="off"
                               autocapitalize="none"
                               placeholder="Enter your staff email address"
                               required
                               @if($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                    </div>
                    <p id="email-error" class="m-0 text-[13px] leading-[18px]" style="color: var(--auth-error);" role="alert" hidden></p>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password" class="text-[13px] font-medium">New password</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5" style="color: var(--auth-muted);" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                        </span>
                        <input id="password"
                               class="auth-input auth-input--icon auth-input--pw"
                               type="password"
                               name="password"
                               autocomplete="new-password"
                               minlength="8"
                               placeholder="Enter a new password"
                               required
                               autofocus
                               aria-describedby="pw-requirements @if($errors->has('password')) password-error @endif"
                               @if($errors->has('password')) aria-invalid="true" @endif>
                        <button type="button"
                                class="pw-toggle absolute inset-y-0 right-0 min-w-[44px] px-3 inline-flex items-center justify-center bg-transparent border-0 rounded-md cursor-pointer"
                                style="color: var(--auth-muted);"
                                data-target="password"
                                aria-label="Show new password"
                                aria-pressed="false">
                            <svg class="pw-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="pw-eye-off hidden" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.9 4.2A9.1 9.1 0 0 1 12 4c6.4 0 10 8 10 8a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.2 18.2 0 0 0 2 12s3.6 8 10 8a9.7 9.7 0 0 0 4.4-1"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="m2 2 20 20"/></svg>
                        </button>
                    </div>
                    <ul id="pw-requirements" class="pw-rules" aria-label="Password requirements">
                        <li class="pw-rule" data-rule="length"><span class="pw-rule-dot" aria-hidden="true"></span><span>At least 8 characters</span></li>
                        <li class="pw-rule" data-rule="case"><span class="pw-rule-dot" aria-hidden="true"></span><span>At least one uppercase and one lowercase letter</span></li>
                        <li class="pw-rule" data-rule="number"><span class="pw-rule-dot" aria-hidden="true"></span><span>At least one number</span></li>
                    </ul>
                    <p id="password-error" class="m-0 text-[13px] leading-[18px]" style="color: var(--auth-error);" role="alert" @unless($errors->has('password')) hidden @endunless>
                        {{ $errors->first('password') }}
                    </p>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="password_confirmation" class="text-[13px] font-medium">Confirm password</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5" style="color: var(--auth-muted);" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                        </span>
                        <input id="password_confirmation"
                               class="auth-input auth-input--icon auth-input--pw"
                               type="password"
                               name="password_confirmation"
                               autocomplete="new-password"
                               minlength="8"
                               placeholder="Re-enter your new password"
                               required>
                        <button type="button"
                                class="pw-toggle absolute inset-y-0 right-0 min-w-[44px] px-3 inline-flex items-center justify-center bg-transparent border-0 rounded-md cursor-pointer"
                                style="color: var(--auth-muted);"
                                data-target="password_confirmation"
                                aria-label="Show confirm password"
                                aria-pressed="false">
                            <svg class="pw-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="pw-eye-off hidden" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.9 4.2A9.1 9.1 0 0 1 12 4c6.4 0 10 8 10 8a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.2 18.2 0 0 0 2 12s3.6 8 10 8a9.7 9.7 0 0 0 4.4-1"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="m2 2 20 20"/></svg>
                        </button>
                    </div>
                    <p id="confirm-error" class="m-0 text-[13px] leading-[18px]" style="color: var(--auth-error);" role="alert" hidden></p>
                </div>

                <button type="submit" id="submit-btn" class="auth-btn mt-1">
                    <span id="spinner" class="spinner" hidden aria-hidden="true"></span>
                    <span id="btn-label">Reset Password</span>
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

    document.querySelectorAll('.pw-toggle').forEach(function (btn) {
        var input = document.getElementById(btn.getAttribute('data-target'));
        var eyeOpen = btn.querySelector('.pw-eye-open');
        var eyeOff = btn.querySelector('.pw-eye-off');
        if (!input) return;

        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            eyeOpen.classList.toggle('hidden', show);
            eyeOff.classList.toggle('hidden', !show);
            btn.setAttribute('aria-pressed', show ? 'true' : 'false');
            var fieldName = input.id === 'password' ? 'new password' : 'confirm password';
            btn.setAttribute('aria-label', (show ? 'Hide ' : 'Show ') + fieldName);
        });
    });

    var form = document.getElementById('reset-form');
    var email = document.getElementById('email');
    var pw = document.getElementById('password');
    var confirmPw = document.getElementById('password_confirmation');
    var emailErr = document.getElementById('email-error');
    var pwErr = document.getElementById('password-error');
    var confirmErr = document.getElementById('confirm-error');
    var submitBtn = document.getElementById('submit-btn');
    var spinner = document.getElementById('spinner');
    var label = document.getElementById('btn-label');

    var ruleLength = document.querySelector('[data-rule="length"]');
    var ruleCase = document.querySelector('[data-rule="case"]');
    var ruleNumber = document.querySelector('[data-rule="number"]');

    function updateRules() {
        var val = pw.value || '';
        if (ruleLength) ruleLength.classList.toggle('is-met', val.length >= 8);
        if (ruleCase) ruleCase.classList.toggle('is-met', /[a-z]/.test(val) && /[A-Z]/.test(val));
        if (ruleNumber) ruleNumber.classList.toggle('is-met', /\d/.test(val));
    }

    function setError(input, box, message) {
        if (message) {
            box.textContent = message;
            box.hidden = false;
            input.setAttribute('aria-invalid', 'true');
        } else {
            box.hidden = true;
            input.removeAttribute('aria-invalid');
        }
    }

    function setLoading(on) {
        submitBtn.disabled = on;
        spinner.hidden = !on;
        label.textContent = on ? 'Resetting password...' : 'Reset Password';
    }

    email.addEventListener('input', function () { setError(email, emailErr, ''); });
    pw.addEventListener('input', function () {
        updateRules();
        setError(pw, pwErr, '');
    });
    confirmPw.addEventListener('input', function () { setError(confirmPw, confirmErr, ''); });

    form.addEventListener('submit', function (e) {
        var emailVal = email.value.trim();
        var pwVal = pw.value || '';
        var confirmVal = confirmPw.value || '';

        var emailMsg = '';
        if (!emailVal) emailMsg = 'Enter your email address.';
        else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(emailVal)) emailMsg = 'Enter a valid email address.';

        var pwMsg = '';
        if (!pwVal) {
            pwMsg = 'Enter a new password.';
        } else if (pwVal.length < 8 || !/[a-z]/.test(pwVal) || !/[A-Z]/.test(pwVal) || !/\d/.test(pwVal)) {
            pwMsg = 'Password must be at least 8 characters and include uppercase, lowercase, and a number.';
        }

        var confirmMsg = '';
        if (confirmVal !== pwVal) {
            confirmMsg = 'The password confirmation does not match.';
        }

        setError(email, emailErr, emailMsg);
        setError(pw, pwErr, pwMsg);
        setError(confirmPw, confirmErr, confirmMsg);

        if (emailMsg || pwMsg || confirmMsg) {
            e.preventDefault();
            (emailMsg ? email : (pwMsg ? pw : confirmPw)).focus();
            return;
        }

        setLoading(true);
    });

    window.addEventListener('pageshow', function () {
        setLoading(false);
        updateRules();
    });
})();
</script>
</body>
</html>
