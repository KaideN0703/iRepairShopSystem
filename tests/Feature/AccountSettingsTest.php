<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
