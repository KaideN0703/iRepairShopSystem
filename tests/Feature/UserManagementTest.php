<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\AuditLog;

class UserManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        $this->artisan('db:seed');
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_admin_can_delete_user_account_and_audit_log_is_created()
    {
        $admin = User::where('email', 'admin@irepair.com')->first();
        $targetUser = User::where('email', 'tech1@irepair.com')->first();

        $this->startSession();
        $response = $this->actingAs($admin)->delete(route('users.destroy', $targetUser), [
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'Users',
            'user_id' => $admin->id,
        ]);
    }

    public function test_user_cannot_delete_own_account()
    {
        $admin = User::where('email', 'admin@irepair.com')->first();

        $this->startSession();
        $response = $this->actingAs($admin)->delete(route('users.destroy', $admin), [
            '_token' => csrf_token(),
        ]);

        $response->assertRedirect(route('users.index'));
        $response->assertSessionHas('error', 'You cannot delete your own account.');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_manager_cannot_delete_admin_account()
    {
        $manager = User::where('email', 'manager@irepair.com')->first();
        $admin = User::where('email', 'admin@irepair.com')->first();

        $this->startSession();
        $response = $this->actingAs($manager)->delete(route('users.destroy', $admin), [
            '_token' => csrf_token(),
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_unauthorized_staff_cannot_delete_users()
    {
        $tech = User::where('email', 'tech1@irepair.com')->first();
        $targetUser = User::where('email', 'cashier@irepair.com')->first();

        $this->startSession();
        $response = $this->actingAs($tech)->delete(route('users.destroy', $targetUser), [
            '_token' => csrf_token(),
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseHas('users', ['id' => $targetUser->id]);
    }
}
