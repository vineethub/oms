<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PlatformOrganizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $platformAdmin;
    protected User $organizationAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->platformAdmin = new User();
        $this->platformAdmin->name = 'Platform Admin';
        $this->platformAdmin->email = 'platform@example.com';
        $this->platformAdmin->password = bcrypt('password');
        $this->platformAdmin->organization_id = null;
        $this->platformAdmin->is_platform_admin = true;
        $this->platformAdmin->is_active = true;
        $this->platformAdmin->save();

        $organization = Organization::create([
            'name' => 'Test Organization',
            'slug' => 'test-organization',
            'email' => 'test@example.com',
            'status' => 'active',
        ]);

        $this->organizationAdmin = new User();
        $this->organizationAdmin->name = 'Organization Admin';
        $this->organizationAdmin->email = 'admin@example.com';
        $this->organizationAdmin->password = bcrypt('password');
        $this->organizationAdmin->organization_id = $organization->id;
        $this->organizationAdmin->is_platform_admin = false;
        $this->organizationAdmin->is_active = true;
        $this->organizationAdmin->save();

        $this->organizationAdmin->assignRole('Admin');
    }

    public function test_platform_admin_can_view_all_organizations(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->getJson('/api/platform/organizations');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_organization_admin_cannot_access_platform_organizations(): void
    {
        $response = $this->actingAs($this->organizationAdmin, 'sanctum')
            ->getJson('/api/platform/organizations');

        $response->assertForbidden();
    }

    public function test_inactive_platform_admin_cannot_access_platform_organizations(): void
    {
        $this->platformAdmin->is_active = false;
        $this->platformAdmin->save();

        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->getJson('/api/platform/organizations');

        $response->assertForbidden();
    }

    public function test_platform_admin_can_create_organization(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->postJson('/api/platform/organizations', [
                'name' => 'New Organization',
                'slug' => 'new-organization',
                'email' => 'new@example.com',
                'phone' => '9876543210',
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'New Organization')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('organizations', [
            'slug' => 'new-organization',
            'status' => 'active',
        ]);
    }

    public function test_platform_admin_cannot_create_organization_with_duplicate_slug(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->postJson('/api/platform/organizations', [
                'name' => 'Another Organization',
                'slug' => 'test-organization',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);
    }

    public function test_platform_admin_can_view_organization_details(): void
    {
        $organization = Organization::where(
            'slug',
            'test-organization'
        )->firstOrFail();

        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->getJson('/api/platform/organizations/' . $organization->id);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Test Organization')
            ->assertJsonPath('data.slug', 'test-organization')
            ->assertJsonPath('data.users_count', 1);
    }

    public function test_platform_admin_can_update_organization(): void
    {
        $organization = Organization::where(
            'slug',
            'test-organization'
        )->firstOrFail();

        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->putJson('/api/platform/organizations/' . $organization->id, [
                'name' => 'Updated Organization',
                'email' => 'updated@example.com',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Updated Organization')
            ->assertJsonPath('data.email', 'updated@example.com');

        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'name' => 'Updated Organization',
        ]);
    }

    public function test_platform_admin_can_deactivate_organization(): void
    {
        $organization = $this->organizationAdmin->organization;

        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->patchJson('/api/platform/organizations/' . $organization->id . '/status', [
                'status' => 'inactive',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'status' => 'inactive',
        ]);
    }

    public function test_users_cannot_access_organization_routes_when_organization_is_inactive(): void
    {
        $organization = $this->organizationAdmin->organization;

        $organization->status = 'inactive';
        $organization->save();

        $response = $this->actingAs($this->organizationAdmin, 'sanctum')
            ->getJson('/api/organization/profile');

        $response->assertForbidden();
    }

    public function test_platform_admin_can_reactivate_organization(): void
    {
        $organization = $this->organizationAdmin->organization;

        $organization->status = 'inactive';
        $organization->save();

        $response = $this->actingAs($this->platformAdmin, 'sanctum')
            ->patchJson('/api/platform/organizations/' . $organization->id . '/status', [
                'status' => 'active',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('organizations', [
            'id' => $organization->id,
            'status' => 'active',
        ]);
    }
}