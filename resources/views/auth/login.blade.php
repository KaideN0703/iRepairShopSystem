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
    <title>Sign in - iRepair Service Center</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&display=swap">
    @include('partials.skeleton-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body.auth-body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            background: var(--auth-page);
            color: var(--auth-text);
            font-family: var(--font-auth);
            transition: background-color 150ms ease, color 150ms ease;
        }
        .auth-split-shell {
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            background: var(--auth-card);
        }
        @media (min-width: 960px) {
            .auth-split-shell {
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            }
        }
        .auth-form-pane {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 36px 24px;
            background: var(--auth-card);
        }
        @media (min-width: 640px) {
            .auth-form-pane {
                padding: 48px 56px;
            }
        }
        .auth-showcase-pane {
            display: none;
            position: relative;
            background: #0B0B0B;
            background-image:
                radial-gradient(circle at 86% 10%, rgba(245, 166, 35, 0.24), transparent 52%),
                radial-gradient(circle at 12% 92%, rgba(245, 166, 35, 0.08), transparent 45%);
            color: #FFFFFF;
            padding: 72px 0 0 64px;
            overflow: hidden;
            border-left: 1px solid rgba(245, 166, 35, 0.22);
        }
        @media (min-width: 960px) {
            .auth-showcase-pane {
                display: flex;
                flex-direction: column;
                justify-content: space-between;
                gap: 44px;
            }
        }
        .brand-mark {
            width: 52px;
            height: 52px;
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
@include('partials.toast')

<main class="auth-live-content flex-1 flex items-stretch p-0">
    <div class="auth-split-shell">
        <div class="auth-form-pane">
            <div class="w-full max-w-[400px] mx-auto">
                <div class="flex items-center gap-3.5 mb-8">
                    <div class="brand-mark">
                        <img src="{{ asset('assets/logo.jpg') }}" alt="iRepair Gadget Service Center">
                    </div>
                    <div>
                        <span class="block text-lg font-bold tracking-tight leading-none">iRepair</span>
                        <span class="block text-xs font-medium mt-1" style="color: var(--auth-muted);">Gadget Service Center</span>
                    </div>
                </div>

                <h1 class="m-0 text-[32px] sm:text-[34px] leading-[1.12] font-bold tracking-tight">
                    Welcome back<br>
                    to <span style="color: var(--auth-link);">iRepair</span>
                </h1>
                <p class="mt-2.5 mb-8 text-sm leading-5" style="color: var(--auth-muted);">Sign in to your staff account below</p>

                @if(session('status'))
                    <div class="auth-success mb-5" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                <form id="login-form" data-skeleton-bar-only action="{{ route('login.submit') }}" method="POST" novalidate>
                @csrf
                <div class="flex flex-col gap-4">
                    <div class="flex flex-col gap-1.5">
                        <label for="email" class="text-[13px] font-medium">Email</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5" style="color: var(--auth-muted);" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                            </span>
                            <input id="email" class="auth-input auth-input--icon" type="email" name="email" value="{{ old('email') }}" autocomplete="username" spellcheck="false" autocorrect="off" autocapitalize="none" enterkeyhint="next" required autofocus
                                   placeholder="lea@irepair.com" @if($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif>
                        </div>
                        <p id="email-error" class="m-0 text-[13px] leading-[18px]" style="color: var(--auth-error);" role="alert" @unless($errors->has('email')) hidden @endunless>
                            {{ $errors->first('email') }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="password" class="text-[13px] font-medium">Password</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5" style="color: var(--auth-muted);" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 1 1 8 0v4"/></svg>
                            </span>
                            <input id="password" class="auth-input auth-input--icon auth-input--pw" type="password" name="password" autocomplete="current-password" enterkeyhint="done" placeholder="Password" required
                                   @if($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                            <button type="button" id="pw-toggle" class="absolute inset-y-0 right-0 min-w-[44px] px-3 inline-flex items-center justify-center bg-transparent border-0 rounded-md cursor-pointer" style="color: var(--auth-muted);" aria-label="Show password" aria-pressed="false">
                                <svg id="pw-eye-open" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg id="pw-eye-off" class="hidden" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.9 4.2A9.1 9.1 0 0 1 12 4c6.4 0 10 8 10 8a18.5 18.5 0 0 1-2.2 3.2"/><path d="M6.6 6.6A18.2 18.2 0 0 0 2 12s3.6 8 10 8a9.7 9.7 0 0 0 4.4-1"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="m2 2 20 20"/></svg>
                            </button>
                        </div>
                        <p id="password-error" class="m-0 text-[13px] leading-[18px]" style="color: var(--auth-error);" role="alert" @unless($errors->has('password')) hidden @endunless>
                            {{ $errors->first('password') }}
                        </p>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2 min-h-[40px] text-[13px] cursor-pointer">
                            <input type="checkbox" name="remember" value="1" class="w-4 h-4 m-0 accent-[#D98B06]" @checked(old('remember'))>
                            Remember me
                        </label>
                        <a class="text-[13px] font-medium min-h-[40px] inline-flex items-center hover:underline" style="color: var(--auth-link);" href="{{ route('password.request') }}">Forgot password?</a>
                    </div>

                    <div id="form-error" class="auth-alert" role="alert" @unless(session('auth_error')) hidden @endunless>
                        {{ session('auth_error') ?? 'Incorrect email or password. Try again, or ask your administrator to reset it.' }}
                    </div>

                    <button type="submit" id="submit-btn" class="auth-btn mt-1">
                        <span id="spinner" class="spinner" hidden aria-hidden="true"></span>
                        <span id="btn-label">Sign in</span>
                    </button>
                </div>

                </form>
            </div>
        </div>

        <aside class="auth-showcase-pane" aria-hidden="true">
            <div class="pr-12">
                <h2 class="m-0 text-[36px] xl:text-[42px] leading-[1.12] font-bold tracking-tight text-white">
                    Service bench &amp;<br>
                    ticket control
                </h2>
                <p class="mt-4 mb-0 text-[15px] leading-[1.55] text-[#D9D4C7] max-w-[420px]">
                    Manage customer intake, technician diagnostics, parts inventory, and live repair tracking in one workspace.
                </p>
            </div>

            {{-- Real RepairDesk dashboard preview anchored bottom-right --}}
            <div class="rounded-tl-xl border-t border-l border-white/15 bg-white shadow-2xl overflow-hidden select-none">
                <div class="flex items-center gap-2 px-3.5 py-2.5 bg-[#F4F2ED] border-b border-[#E3DFD5]">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#FF5F57]"></span>
                    <span class="w-2.5 h-2.5 rounded-full bg-[#FEBC2E]"></span>
                    <span class="w-2.5 h-2.5 rounded-full bg-[#28C840]"></span>
                    <span class="ml-2 flex-1 rounded-md bg-white border border-[#E3DFD5] px-2.5 py-0.5 text-[11px] text-[#5F5B54] truncate">
                        irepair.local/dashboard
                    </span>
                </div>
                <img src="{{ asset('assets/dashboard-preview.png') }}"
                     alt=""
                     class="block w-[112%] max-w-none h-auto object-cover object-left-top">
            </div>
        </aside>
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

    var pw = document.getElementById('password');
    var pwBtn = document.getElementById('pw-toggle');
    var pwEyeOpen = document.getElementById('pw-eye-open');
    var pwEyeOff = document.getElementById('pw-eye-off');
    pwBtn.addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        pwEyeOpen.classList.toggle('hidden', show);
        pwEyeOff.classList.toggle('hidden', !show);
        pwBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
        pwBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });

    var form = document.getElementById('login-form');
    var email = document.getElementById('email');
    var emailErr = document.getElementById('email-error');
    var passErr = document.getElementById('password-error');
    var formErr = document.getElementById('form-error');
    var submitBtn = document.getElementById('submit-btn');
    var spinner = document.getElementById('spinner');
    var label = document.getElementById('btn-label');

    function setError(input, box, message) {
        if (message) {
            box.textContent = message;
            box.hidden = false;
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', box.id);
        } else {
            box.hidden = true;
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
    }

    function setLoading(on) {
        submitBtn.disabled = on;
        spinner.hidden = !on;
        label.textContent = on ? 'Signing in...' : 'Sign in';
    }

    email.addEventListener('input', function () { setError(email, emailErr, ''); });
    pw.addEventListener('input', function () { setError(pw, passErr, ''); });

    form.addEventListener('submit', function (e) {
        var emailValue = email.value.trim();
        var emailMsg = '';
        if (!emailValue) emailMsg = 'Enter your email address.';
        else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(emailValue)) emailMsg = 'Enter a valid email address.';
        var passMsg = pw.value ? '' : 'Enter your password.';

        setError(email, emailErr, emailMsg);
        setError(pw, passErr, passMsg);
        formErr.hidden = true;

        if (emailMsg || passMsg) {
            e.preventDefault();
            (emailMsg ? email : pw).focus();
            return;
        }
        setLoading(true);
    });

    window.addEventListener('pageshow', function () { setLoading(false); });
})();
</script>
</body>
</html>
