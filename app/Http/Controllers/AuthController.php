<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Services\EmailService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    private const RESET_LINK_SENT_MESSAGE = 'If an account exists with this email address, a password reset link will be sent.';

    private const RESET_SUCCESS_MESSAGE = 'Your password has been successfully reset. You can now sign in with your new password.';

    private const RESET_INVALID_TOKEN_MESSAGE = 'This password reset link is invalid or has expired. Please request a new one.';

    public function __construct(
        private EmailService $emailService,
        private AuditService $auditService,
    ) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a valid email address.',
            'password.required' => 'Enter your password.',
        ]);

        $remember = $request->boolean('remember');
        $throttleKey = 'staff-login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->with('auth_error', 'Too many failed sign-in attempts. Try again in '.RateLimiter::availableIn($throttleKey).' seconds.');
        }

        if (Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password'], 'is_active' => true], $remember)) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($throttleKey, 60);

        return back()
            ->withInput($request->only('email', 'remember'))
            ->with('auth_error', 'Incorrect email or password. Try again, or ask your administrator to reset it.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function forgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a valid email address.',
        ]);

        $normalizedEmail = Str::lower(trim($validated['email']));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if ($user === null) {
            return redirect()
                ->route('password.request')
                ->with('status', self::RESET_LINK_SENT_MESSAGE);
        }

        if (! $user->is_active) {
            $this->auditService->log(
                category: 'user',
                actionText: "Blocked password reset request for deactivated account {$user->name}.",
                user: $user,
            );

            return redirect()
                ->route('password.request')
                ->with('status', self::RESET_LINK_SENT_MESSAGE);
        }

        $broker = Password::broker();
        if ($broker->getRepository()->recentlyCreatedToken($user)) {
            return redirect()
                ->route('password.request')
                ->with('status', self::RESET_LINK_SENT_MESSAGE);
        }

        $token = $broker->createToken($user);
        $sent = $this->emailService->sendPasswordResetLink($user, $token);

        if (! $sent) {
            $broker->deleteToken($user);

            return back()
                ->withInput($request->only('email'))
                ->with('auth_error', 'We could not send the password reset email right now. Please try again shortly or contact your administrator.');
        }

        $this->auditService->log(
            category: 'user',
            actionText: "Password reset link sent to {$user->name} ({$user->role}).",
            user: $user,
        );

        return redirect()
            ->route('password.request')
            ->with('status', self::RESET_LINK_SENT_MESSAGE);
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => trim((string) $request->query('email', '')),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::defaults(), 'confirmed'],
        ], [
            'email.required' => 'Enter your email address.',
            'email.email' => 'Enter a valid email address.',
            'password.required' => 'Enter a new password.',
            'password.confirmed' => 'The password confirmation does not match.',
        ]);

        $normalizedEmail = Str::lower(trim($validated['email']));
        $candidate = User::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();

        if ($candidate !== null && ! $candidate->is_active) {
            Password::broker()->deleteToken($candidate);

            $this->auditService->log(
                category: 'user',
                actionText: "Blocked password reset attempt for deactivated account {$candidate->name}.",
                user: $candidate,
            );

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => self::RESET_INVALID_TOKEN_MESSAGE]);
        }

        $status = Password::broker()->reset(
            [
                'email' => $candidate?->email ?? $normalizedEmail,
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            static function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $sessionsTable = (string) config('session.table', 'sessions');
                if (Schema::hasTable($sessionsTable)) {
                    DB::table($sessionsTable)
                        ->where('user_id', $user->getAuthIdentifier())
                        ->delete();
                }

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            if ($candidate !== null) {
                RateLimiter::clear('staff-login:'.Str::lower($candidate->email).'|'.$request->ip());

                $this->auditService->log(
                    category: 'user',
                    actionText: "{$candidate->name} reset their password via email recovery link.",
                    user: $candidate,
                );
            }

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('status', self::RESET_SUCCESS_MESSAGE);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => self::RESET_INVALID_TOKEN_MESSAGE]);
    }
}
