<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
    protected Organization $otherOrganization;

    protected User $admin;
    protected User $manager;
    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->organization = Organization::firstOrCreate(
            ['slug' => 'test-organization'],
            ['name' => 'Test Organization', 'status' => 'active']
        );

        $this->otherOrganization = Organization::create([
            'name' => 'Other Organization',
            'slug' => 'other-organization',
            'status' => 'active',
        ]);

        $this->admin = $this->createUser('admin@test.com', 'Admin');
        $this->manager = $this->createUser('manager@test.com', 'Manager');
        $this->staff = $this->createUser('staff@test.com', 'Staff');
    }

    private function createUser(string $email, string $role): User
    {
        $user = new User();

        $user->name = $role . ' User';
        $user->email = $email;
        $user->password = Hash::make('password');
        $user->organization_id = $this->organization->id;
        $user->is_active = true;
        $user->is_platform_admin = false;

        $user->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_can_view_users_in_own_organization(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/users');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data.data');
    }

    public function test_admin_cannot_view_users_from_another_organization(): void
    {
        $otherAdmin = new User();

        $otherAdmin->name = 'Other Admin';
        $otherAdmin->email = 'other-admin@test.com';
        $otherAdmin->password = Hash::make('password');
        $otherAdmin->organization_id = $this->otherOrganization->id;
        $otherAdmin->is_active = true;
        $otherAdmin->is_platform_admin = false;

        $otherAdmin->save();
        $otherAdmin->assignRole('Admin');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/users');

        $response->assertOk()
            ->assertJsonMissing([
                'email' => 'other-admin@test.com',
            ])
            ->assertJsonCount(3, 'data.data');
    }

    public function test_admin_can_create_a_staff_user(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/users', [
                'name' => 'New Staff',
                'email' => 'newstaff@test.com',
                'password' => 'password123',
                'role' => 'Staff',
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'New Staff')
            ->assertJsonPath('data.email', 'newstaff@test.com');

        $this->assertDatabaseHas('users', [
            'email' => 'newstaff@test.com',
            'organization_id' => $this->organization->id,
            'is_platform_admin' => false,
        ]);

        $this->assertDatabaseMissing('users', [
            'email' => 'newstaff@test.com',
            'organization_id' => $this->otherOrganization->id,
        ]);
    }

    public function test_manager_can_create_a_staff_user(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/organization/users', [
                'name' => 'Manager Created Staff',
                'email' => 'managerstaff@test.com',
                'password' => 'password123',
                'role' => 'Staff',
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'managerstaff@test.com');

        $this->assertDatabaseHas('users', [
            'email' => 'managerstaff@test.com',
            'organization_id' => $this->organization->id,
        ]);
    }


    public function test_manager_cannot_create_an_admin_user(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->postJson('/api/organization/users', [
                'name' => 'Unauthorized Admin',
                'email' => 'unauthorized-admin@test.com',
                'password' => 'password123',
                'role' => 'Admin',
            ]);

        $response->assertForbidden();

        $this->assertDatabaseMissing('users', [
            'email' => 'unauthorized-admin@test.com',
        ]);
    }

    public function test_manager_cannot_update_an_admin_user(): void
    {
        $response = $this->actingAs($this->manager, 'sanctum')
            ->putJson("/api/organization/users/{$this->admin->id}", [
                'name' => 'Hacked Admin',
            ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $this->admin->id,
            'name' => $this->admin->name,
        ]);
    }


    public function test_inactive_user_cannot_access_organization_routes(): void
    {
        $this->staff->is_active = false;
        $this->staff->save();

        $response = $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/users');

        $response->assertForbidden()
            ->assertJson([
                'message' => 'Your account is inactive. Please contact your organization administrator.',
            ]);
    }
}
