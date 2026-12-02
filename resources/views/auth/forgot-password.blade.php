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
    <title>Password Reset - iRepair Service Center</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600&display=swap">
    @include('partials.skeleton-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex flex-col items-center justify-center px-4" style="background: var(--auth-page); color: var(--auth-text); font-family: var(--font-auth);">
    @include('partials.skeleton-auth')
    <main class="auth-live-content flex-1 w-full flex items-center justify-center">
        <div class="w-full max-w-[400px] p-8 rounded-xl border" style="background: var(--auth-card); border-color: var(--auth-border);">
            <h1 class="text-xl font-semibold m-0 text-center">Reset staff password</h1>
            <p class="mt-3 mb-6 text-sm leading-6 text-center" style="color: var(--auth-muted);">
                For shop security, staff account passwords are managed directly by your Shop Administrator or Shop Manager under <strong>Users and roles</strong>.
            </p>
            <a href="{{ route('login') }}" class="w-full min-h-[44px] flex items-center justify-center rounded-lg font-semibold text-sm no-underline focus-visible:outline-3 focus-visible:outline-[#C77700] focus-visible:outline-offset-2" style="background: var(--auth-accent); color: #111;">
                Back to sign in
            </a>
        </div>
    </main>
</body>
</html>
