@extends('layouts.staff')
@section('title', 'Account settings')
@section('crumb', 'Account settings')

@section('content')
@php
    $passwordErrors = $errors->getBag('password');
@endphp
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-12 flex flex-col gap-6 max-w-4xl">
    <header>
        <h1 class="hd text-[28px] sm:text-[32px] leading-[1.12]">Account settings</h1>
    </header>

    <section class="panel p-5 sm:p-6 flex flex-col gap-4" aria-labelledby="account-profile-title">
        <div>
            <h2 id="account-profile-title" class="hd h2">Your profile</h2>
            <p class="hint text-sm m-0 mt-1">
                @if($account->hasModuleAccess('Users and roles'))
                    Change names, emails and roles under <a href="{{ route('users.index') }}" class="lk">Users and roles</a>.
                @else
                    Ask an administrator if your name, email or role needs to change.
                @endif
            </p>
        </div>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 m-0 text-sm">
            <div><dt class="hint text-xs">Name</dt><dd class="m-0 font-medium">{{ $account->name }}</dd></div>
            <div><dt class="hint text-xs">Email</dt><dd class="m-0 font-medium break-all">{{ $account->email }}</dd></div>
            <div><dt class="hint text-xs">Role</dt><dd class="m-0 font-medium">{{ $account->role }}</dd></div>
            @if($account->contact_number)
                <div><dt class="hint text-xs">Contact number</dt><dd class="m-0 font-medium">{{ $account->contact_number }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="panel p-5 sm:p-6 flex flex-col gap-4" aria-labelledby="account-password-title">
        <div>
            <h2 id="account-password-title" class="hd h2">Change password</h2>
            <p class="hint text-sm m-0 mt-1">Use at least 8 characters with uppercase, lowercase, and a number. You stay signed in on this device.</p>
        </div>
        <form action="{{ route('account.password.update') }}" method="POST" class="grid gap-4 max-w-md" data-lock-submit>
            @csrf
            @method('PUT')
            <div class="fld">
                <label for="current_password">Current password</label>
                <input class="input-box" id="current_password" name="current_password" type="password" autocomplete="current-password" required
                       @if($passwordErrors->has('current_password')) aria-invalid="true" aria-describedby="current_password-error" @endif>
                @if($passwordErrors->has('current_password'))
                    <p id="current_password-error" class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $passwordErrors->first('current_password') }}</p>
                @endif
            </div>
            <div class="fld">
                <label for="password">New password</label>
                <input class="input-box" id="password" name="password" type="password" autocomplete="new-password" minlength="8" required
                       @if($passwordErrors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                @if($passwordErrors->has('password'))
                    <p id="password-error" class="m-0 text-xs text-[var(--status-danger-fg)]">{{ $passwordErrors->first('password') }}</p>
                @endif
            </div>
            <div class="fld">
                <label for="password_confirmation">Confirm new password</label>
                <input class="input-box" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
            </div>
            <div>
                <button type="submit" class="btn btn-p">Update password</button>
            </div>
        </form>
    </section>
</main>
@endsection
