<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_staff_member_changes_their_own_password(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $cashier->update(['password' => Hash::make('OldCounter123')]);

        $this->actingAs($cashier)
            ->get(route('account.show'))
            ->assertOk()
            ->assertSee('Change password');

        $this->actingAs($cashier)
            ->put(route('account.password.update'), [
                'current_password' => 'OldCounter123',
                'password' => 'NewCounter456',
                'password_confirmation' => 'NewCounter456',
            ])
            ->assertRedirect(route('account.show'))
            ->assertSessionHas('status_message', 'Your password was updated.');

        $this->assertTrue(Hash::check('NewCounter456', $cashier->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action_text' => "{$cashier->name} changed their own password."]);
    }

    public function test_administrator_password_change_signs_the_staff_member_out_everywhere(): void
    {
        [$admin, $cashier] = $this->signedInCashierAndAdmin();

        $this->actingAs($admin)
            ->put(route('users.update', $cashier), $this->userFormFor($cashier, ['password' => 'ResetByAdmin123']))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('sessions', ['user_id' => $cashier->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $admin->id]);
        $this->assertNotSame('cashier-remember-token', $cashier->fresh()->remember_token);
    }

    public function test_administrator_deactivation_signs_the_staff_member_out_everywhere(): void
    {
        [$admin, $cashier] = $this->signedInCashierAndAdmin();

        $this->actingAs($admin)
            ->put(route('users.update', $cashier), $this->userFormFor($cashier, ['is_active' => '0']))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('sessions', ['user_id' => $cashier->id]);
        $this->assertNotSame('cashier-remember-token', $cashier->fresh()->remember_token);
    }

    public function test_profile_edit_by_administrator_keeps_the_staff_member_signed_in(): void
    {
        [$admin, $cashier] = $this->signedInCashierAndAdmin();

        $this->actingAs($admin)
            ->put(route('users.update', $cashier), $this->userFormFor($cashier, ['contact_number' => '0917 000 1111']))
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('sessions', ['user_id' => $cashier->id]);
        $this->assertSame('cashier-remember-token', $cashier->fresh()->remember_token);
    }

    public function test_wrong_current_password_leaves_the_password_unchanged(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $cashier->update(['password' => Hash::make('OldCounter123')]);

        $this->actingAs($cashier)
            ->from(route('account.show'))
            ->put(route('account.password.update'), [
                'current_password' => 'not-my-password',
                'password' => 'NewCounter456',
                'password_confirmation' => 'NewCounter456',
            ])
            ->assertRedirect(route('account.show'))
            ->assertSessionHasErrorsIn('password', ['current_password' => 'Your current password is incorrect.']);

        $this->assertTrue(Hash::check('OldCounter123', $cashier->fresh()->password));
    }

    public function test_new_password_must_be_confirmed(): void
    {
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $cashier->update(['password' => Hash::make('OldCounter123')]);

        $this->actingAs($cashier)
            ->put(route('account.password.update'), [
                'current_password' => 'OldCounter123',
                'password' => 'NewCounter456',
                'password_confirmation' => 'Different789',
            ])
            ->assertSessionHasErrorsIn('password', ['password' => 'The password field confirmation does not match.']);

        $this->assertTrue(Hash::check('OldCounter123', $cashier->fresh()->password));
    }

    public function test_guests_are_sent_to_sign_in(): void
    {
        $this->get(route('account.show'))->assertRedirect(route('login'));
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function signedInCashierAndAdmin(): array
    {
        $admin = User::query()->where('email', 'admin@irepair.com')->firstOrFail();
        $cashier = User::query()->where('email', 'cashier@irepair.com')->firstOrFail();
        $cashier->forceFill(['remember_token' => 'cashier-remember-token'])->save();

        foreach ([$admin, $cashier] as $user) {
            DB::table('sessions')->insert([
                'id' => 'session-'.$user->id,
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Counter PC',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => now()->timestamp,
            ]);
        }

        return [$admin, $cashier];
    }

    /**
     * @param  array<string, string>  $changes
     * @return array<string, string>
     */
    private function userFormFor(User $user, array $changes): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'is_active' => '1',
            ...$changes,
        ];
    }
}
