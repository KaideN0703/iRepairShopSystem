@extends('layouts.staff')
@section('title', 'Account settings')
@section('crumb', 'Account settings')

@section('content')
<main class="flex-1 min-w-0 px-4 sm:px-8 pt-6 sm:pt-7 pb-12 flex flex-col gap-6 max-w-4xl">
    <x-page-header title="Account settings" />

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
            <x-field label="Current password" name="current_password" type="password" bag="password" autocomplete="current-password" required />
            <x-field label="New password" name="password" type="password" bag="password" autocomplete="new-password" minlength="8" required />
            <x-field label="Confirm new password" name="password_confirmation" type="password" bag="password" autocomplete="new-password" minlength="8" required />
            <div>
                <x-button variant="primary" type="submit">Update password</x-button>
            </div>
        </form>
    </section>
</main>
@endsection
