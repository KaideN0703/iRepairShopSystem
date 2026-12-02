<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('color-scheme');
                document.querySelector('meta[name="color-scheme"]').content = saved === 'dark' ? 'dark' : 'light';
            } catch (e) {}
        })();
    </script>
    <title>Track your inquiry — iRepair Gadget Service Center</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700&family=Hanken+Grotesk:wght@400;500;600&display=swap">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- avoid-ai-design-ignore: SD9: Intentional iRepair Bench Paper ground (#F4F2ED) matching app.css shop tokens --}}
<body class="m-0 theme-aware font-sans text-[15px] leading-[1.5]">
<div class="min-h-screen flex flex-col">
    @include('portal.partials.header', ['active' => 'inquiry'])
    @include('partials.toast')

    <main id="portal-main" class="w-full max-w-[920px] mx-auto px-4 sm:px-5 pt-7 pb-16 flex-1">
        <div class="w-full max-w-[540px] mx-auto flex flex-col gap-5 mt-2 sm:mt-6">
            <section class="panel p-6 sm:p-8 flex flex-col gap-5" aria-labelledby="inquiry-track-heading">
                @if(! $otpSent)
                    <div>
                        <h1 id="inquiry-track-heading" class="hd text-2xl sm:text-[28px] leading-[1.15] m-0">Track your inquiry</h1>
                        <p class="hint mt-1.5 mb-0 text-sm">
                            Enter your inquiry reference number and email to receive a 6-digit verification code.
                        </p>
                    </div>

                    <form action="{{ route('inquiry.track.otp') }}" method="POST" class="flex flex-col gap-4" aria-labelledby="inquiry-track-heading">
                        @csrf
                        <div class="fld">
                            <label for="inq-ref">Reference number</label>
                            <input id="inq-ref"
                                   class="input-box h-12 text-[15px]"
                                   type="text"
                                   name="reference_number"
                                   value="{{ old('reference_number', $prefillRef) }}"
                                   placeholder="For example: INQ-2026-0001"
                                   autocorrect="off"
                                   autocapitalize="characters"
                                   spellcheck="false"
                                   enterkeyhint="next"
                                   @error('reference_number') aria-invalid="true" aria-describedby="inq-ref-err" @enderror
                                   required>
                            @error('reference_number')
                                <p id="inq-ref-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="fld">
                            <label for="inq-email">Email address</label>
                            <input id="inq-email"
                                   class="input-box h-12 text-[15px]"
                                   type="email"
                                   name="email"
                                   value="{{ old('email', $prefillEmail) }}"
                                   placeholder="name@example.com"
                                   autocomplete="email"
                                   autocorrect="off"
                                   autocapitalize="none"
                                   spellcheck="false"
                                   enterkeyhint="send"
                                   @error('email') aria-invalid="true" aria-describedby="inq-email-err" @enderror
                                   required>
                            @error('email')
                                <p id="inq-email-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-p h-12 text-[15px] mt-1">Send verification code</button>
                    </form>
                @else
                    <div>
                        <h1 id="inquiry-track-heading" class="hd text-2xl sm:text-[28px] leading-[1.15] m-0">Enter 6-digit code</h1>
                        <p class="hint mt-1.5 mb-0 text-sm">
                            If a matching inquiry exists, we sent a verification code to your email.
                        </p>
                    </div>

                    <form action="{{ route('inquiry.track.verify') }}" method="POST" class="flex flex-col gap-4" aria-labelledby="inquiry-track-heading">
                        @csrf
                        <input type="hidden" name="reference_number" value="{{ old('reference_number', $prefillRef) }}">
                        <input type="hidden" name="email" value="{{ old('email', $prefillEmail) }}">

                        <div class="fld">
                            <label for="inq-otp">6-digit verification code</label>
                            <input id="inq-otp"
                                   class="input-box h-12 text-center tracking-[0.25em] font-semibold text-lg tabular-nums"
                                   type="text"
                                   name="otp"
                                   inputmode="numeric"
                                   pattern="\d{6}"
                                   maxlength="6"
                                   autocomplete="one-time-code"
                                   enterkeyhint="go"
                                   placeholder="000000"
                                   @error('otp') aria-invalid="true" aria-describedby="inq-otp-err" @enderror
                                   required
                                   autofocus>
                            @error('otp')
                                <p id="inq-otp-err" class="m-0 text-xs text-[var(--status-danger-fg)] font-semibold" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit" class="btn btn-p h-12 text-[15px]">Verify &amp; open conversation</button>
                    </form>

                    <form action="{{ route('inquiry.track.otp') }}" method="POST" class="pt-4 border-t border-[var(--border-row)] flex items-center justify-between gap-3">
                        @csrf
                        <input type="hidden" name="reference_number" value="{{ $prefillRef }}">
                        <input type="hidden" name="email" value="{{ $prefillEmail }}">
                        <span class="hint text-xs">Didn't receive the code?</span>
                        <button type="submit" class="btn btn-q text-xs">Resend code</button>
                    </form>
                @endif
            </section>

            <div class="flex flex-wrap items-center justify-between gap-3 text-sm px-1">
                <span class="hint">Need to ask about a device?</span>
                <a href="{{ route('home') }}#inquiry" class="font-semibold text-[var(--link-amber)] hover:underline">Send a new inquiry</a>
            </div>
        </div>
    </main>
</div>
</body>
</html>
