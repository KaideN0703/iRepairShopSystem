<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\EmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_SENT_MESSAGE = 'If an account exists with this email address, a password reset link will be sent.';

    private const RESET_SUCCESS_MESSAGE = 'Your password has been successfully reset. You can now sign in with your new password.';

    public function test_login_forgot_and_reset_pages_render_expected_ui_elements(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Forgot password?')
            ->assertSee(route('password.request'), false);

        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Forgot your password?')
            ->assertSee("Enter your registered email address and we'll send you a link to reset your password.", false)
            ->assertSee('Send Reset Link')
            ->assertSee('Back to Login')
            ->assertSee('auth-skeleton-layer', false);

        $this->get(route('password.reset', ['token' => 'sample-token', 'email' => 'staff@irepair.com']))
            ->assertOk()
            ->assertSee('Reset your password')
            ->assertSee('New password')
            ->assertSee('Confirm password')
            ->assertSee('Reset Password')
            ->assertSee('At least 8 characters')
            ->assertSee('Show new password')
            ->assertSee('auth-skeleton-layer', false);
    }

    public function test_successful_password_reset_works_for_every_authorized_staff_role_and_preserves_role(): void
    {
        foreach (User::ROLES as $index => $role) {
            Mail::fake();

            $oldPassword = 'OldPassword123';
            $newPassword = 'NewSecurePass456';
            $email = 'staff-role-'.$index.'@irepair.com';

            $user = User::factory()->create([
                'name' => "Test {$role}",
                'email' => $email,
                'role' => $role,
                'password' => Hash::make($oldPassword),
                'remember_token' => Str::random(60),
                'is_active' => true,
            ]);

            $oldRememberToken = $user->remember_token;

            // 1. Request reset link (use unique IP per role to stay within per-IP throttle)
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($index + 10)])
                ->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))
                ->assertSessionHas('status', self::GENERIC_SENT_MESSAGE);

            $capturedToken = null;
            Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user, &$capturedToken): bool {
                if (! $mail->hasTo($user->email)) {
                    return false;
                }

                $mail->assertHasSubject('Reset your RepairLink password');
                $mail->assertSeeInHtml('Reset your password');
                $mail->assertSeeInHtml('30 minutes (single use)');
                $mail->assertSeeInHtml('irepair-logo.jpg');
                $mail->assertSeeInHtml('This is an automated message from iRepairLink.');
                $mail->assertDontSeeInHtml('Regards,');
                $mail->assertDontSeeInHtml('PST');
                $mail->assertSeeInText('30 minutes');
                $mail->assertSeeInText('This is an automated message from iRepairLink.');

                $path = parse_url($mail->resetUrl, PHP_URL_PATH) ?: '';
                $capturedToken = basename($path);

                return true;
            });

            $this->assertNotEmpty($capturedToken);

            // 2. Submit new password using captured token
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.($index + 10)])
                ->post(route('password.update'), [
                    'token' => $capturedToken,
                    'email' => $email,
                    'password' => $newPassword,
                    'password_confirmation' => $newPassword,
                ])
                ->assertRedirect(route('login'))
                ->assertSessionHas('status', self::RESET_SUCCESS_MESSAGE);

            $user->refresh();
            $this->assertSame($role, $user->role);
            $this->assertTrue($user->is_active);
            $this->assertTrue(Hash::check($newPassword, $user->password));
            $this->assertFalse(Hash::check($oldPassword, $user->password));
            $this->assertNotSame($oldRememberToken, $user->remember_token);

            // 3. Old password rejected on login
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.'.($index + 10)])
                ->post(route('login.submit'), [
                    'email' => $email,
                    'password' => $oldPassword,
                ])
                ->assertSessionHas('auth_error');
            $this->assertGuest();

            // 4. New password accepted on login
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.'.($index + 10)])
                ->post(route('login.submit'), [
                    'email' => $email,
                    'password' => $newPassword,
                ])
                ->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);

            // Logout before testing next role
            $this->post(route('logout'));

            // 5. Audit logs recorded without exposing sensitive password or token
            $this->assertTrue(
                AuditLog::query()
                    ->where('category', 'user')
                    ->where('action_text', "Password reset link sent to {$user->name} ({$user->role}).")
                    ->exists()
            );
            $this->assertTrue(
                AuditLog::query()
                    ->where('category', 'user')
                    ->where('action_text', "{$user->name} reset their password via email recovery link.")
                    ->exists()
            );
            $this->assertFalse(
                AuditLog::query()
                    ->where('action_text', 'like', "%{$capturedToken}%")
                    ->orWhere('action_text', 'like', "%{$newPassword}%")
                    ->exists()
            );
        }
    }

    public function test_unregistered_email_returns_generic_message_without_sending_email(): void
    {
        Mail::fake();

        $this->post(route('password.email'), [
            'email' => 'nobody@irepair.com',
        ])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::GENERIC_SENT_MESSAGE);

        Mail::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_invalid_email_format_fails_validation(): void
    {
        Mail::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), [
                'email' => 'not-an-email',
            ])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }

    public function test_expired_reset_token_is_rejected_after_30_minutes(): void
    {
        $this->assertSame(30, config('auth.passwords.users.expire'));

        $user = User::factory()->create([
            'email' => 'expired@irepair.com',
            'password' => Hash::make('OldSecret123'),
            'is_active' => true,
        ]);

        $token = Password::broker()->createToken($user);

        // Travel 31 minutes forward (past 30-minute expiration)
        Carbon::setTestNow(now()->addMinutes(31));

        try {
            $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
                ->post(route('password.update'), [
                    'token' => $token,
                    'email' => $user->email,
                    'password' => 'NewSecret456',
                    'password_confirmation' => 'NewSecret456',
                ])
                ->assertSessionHasErrors('email');

            $this->assertTrue(Hash::check('OldSecret123', $user->fresh()->password));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_invalid_and_previously_used_tokens_are_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'singleuse@irepair.com',
            'password' => Hash::make('OldSecret123'),
            'is_active' => true,
        ]);

        $validToken = Password::broker()->createToken($user);

        // Invalid token rejected
        $this->post(route('password.update'), [
            'token' => 'invalid-token-value',
            'email' => $user->email,
            'password' => 'NewSecret456',
            'password_confirmation' => 'NewSecret456',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldSecret123', $user->fresh()->password));

        // First use succeeds
        $this->post(route('password.update'), [
            'token' => $validToken,
            'email' => $user->email,
            'password' => 'NewSecret456',
            'password_confirmation' => 'NewSecret456',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewSecret456', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        // Reusing the same token fails (single-use)
        $this->post(route('password.update'), [
            'token' => $validToken,
            'email' => $user->email,
            'password' => 'AnotherPass789',
            'password_confirmation' => 'AnotherPass789',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('NewSecret456', $user->fresh()->password));
    }

    public function test_password_confirmation_mismatch_and_weak_passwords_are_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'strength@irepair.com',
            'password' => Hash::make('OldSecret123'),
            'is_active' => true,
        ]);

        $token = Password::broker()->createToken($user);

        // Confirmation mismatch
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'StrongPass123',
            'password_confirmation' => 'DifferentPass123',
        ])->assertSessionHasErrors('password');

        // Weak passwords: too short, no uppercase, no lowercase, no number
        foreach (['Ab12345', 'alllowercase123', 'ALLUPPERCASE123', 'NoNumbersHere'] as $weak) {
            $this->post(route('password.update'), [
                'token' => $token,
                'email' => $user->email,
                'password' => $weak,
                'password_confirmation' => $weak,
            ])->assertSessionHasErrors('password');
        }

        $this->assertTrue(Hash::check('OldSecret123', $user->fresh()->password));
    }

    public function test_multiple_reset_requests_are_throttled_by_broker_and_rate_limiter(): void
    {
        Mail::fake();

        $user = User::factory()->create([
            'email' => 'throttle@irepair.com',
            'is_active' => true,
        ]);

        // First request sends 1 email
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.1'])
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::GENERIC_SENT_MESSAGE);

        // Immediate second request returns same generic message (no enumeration) but broker throttle prevents duplicate email
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.1'])
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::GENERIC_SENT_MESSAGE);

        Mail::assertSentCount(1);

        // Exceeding route rate limit (5/min per IP) returns HTTP 429
        for ($i = 0; $i < 3; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.1'])
                ->post(route('password.email'), ['email' => "other{$i}@irepair.com"])
                ->assertRedirect(route('password.request'));
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.1'])
            ->post(route('password.email'), ['email' => 'sixth@irepair.com'])
            ->assertStatus(429);
    }

    public function test_disabled_or_deactivated_account_cannot_request_or_complete_password_reset(): void
    {
        Mail::fake();

        $disabled = User::factory()->create([
            'name' => 'Suspended Tech',
            'email' => 'disabled@irepair.com',
            'password' => Hash::make('OldSecret123'),
            'is_active' => false,
        ]);

        // 1. Requesting reset for disabled account sends no email, returns generic message
        $this->post(route('password.email'), ['email' => $disabled->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', self::GENERIC_SENT_MESSAGE);

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $disabled->email]);
        $this->assertTrue(
            AuditLog::query()
                ->where('action_text', 'Blocked password reset request for deactivated account Suspended Tech.')
                ->exists()
        );

        // 2. If account had a token issued before being deactivated, completing reset is blocked
        $token = Password::broker()->createToken($disabled);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $disabled->email,
            'password' => 'NewSecret456',
            'password_confirmation' => 'NewSecret456',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldSecret123', $disabled->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $disabled->email]);
        $this->assertTrue(
            AuditLog::query()
                ->where('action_text', 'Blocked password reset attempt for deactivated account Suspended Tech.')
                ->exists()
        );
    }

    public function test_email_delivery_failure_is_handled_gracefully_and_clears_unused_token(): void
    {
        $user = User::factory()->create([
            'email' => 'mailfail@irepair.com',
            'is_active' => true,
        ]);

        $mockEmailService = $this->mock(EmailService::class);
        $mockEmailService->shouldReceive('sendPasswordResetLink')
            ->once()
            ->andReturn(false);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('auth_error');

        // Unused token is cleared so user can retry immediately once SMTP is fixed
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_password_reset_invalidates_existing_sessions_and_remember_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'sessions@irepair.com',
            'password' => Hash::make('OldSecret123'),
            'remember_token' => 'old-remember-token-value',
            'is_active' => true,
        ]);

        $otherUser = User::factory()->create([
            'email' => 'other-staff@irepair.com',
            'is_active' => true,
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'sess_user_device_1',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Desktop Chrome',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'sess_user_device_2',
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Mobile Safari',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'sess_other_user',
                'user_id' => $otherUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Firefox',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->timestamp,
            ],
        ]);

        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecurePass789',
            'password_confirmation' => 'NewSecurePass789',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseMissing('sessions', ['id' => 'sess_user_device_1']);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess_user_device_2']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess_other_user']);
        $this->assertNotSame('old-remember-token-value', $user->fresh()->remember_token);
    }
}
