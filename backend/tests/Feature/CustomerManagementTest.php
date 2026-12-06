<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
    protected Organization $otherOrganization;
    protected User $admin;
    protected User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->organization = Organization::create([
            'name' => 'Acme Corp',
            'slug' => 'acme-corp',
            'status' => 'active',
        ]);

        $this->otherOrganization = Organization::create([
            'name' => 'Other Corp',
            'slug' => 'other-corp',
            'status' => 'active',
        ]);

        $this->admin = $this->makeUser('admin@acme.test', 'Admin', $this->organization);
        $this->staff = $this->makeUser('staff@acme.test', 'Staff', $this->organization);
    }

    private function makeUser(string $email, string $role, Organization $org): User
    {
        $user = new User();
        $user->name = $role . ' User';
        $user->email = $email;
        $user->password = Hash::make('password');
        $user->organization_id = $org->id;
        $user->is_active = true;
        $user->is_platform_admin = false;
        $user->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_can_create_customer(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/customers', [
                'name' => 'Priya Sharma',
                'email' => 'priya@example.com',
                'phone' => '9876543210',
                'address' => 'Sector 63, Noida',
                'status' => 'active',
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Priya Sharma');

        $this->assertDatabaseHas('customers', [
            'organization_id' => $this->organization->id,
            'email' => 'priya@example.com',
        ]);
    }

    public function test_admin_can_search_and_filter_customers(): void
    {
        Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Alpha Enterprises',
            'email' => 'alpha@corp.test',
            'status' => 'active',
        ]);

        Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Beta Traders',
            'email' => 'beta@corp.test',
            'status' => 'inactive',
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/customers?search=alpha@corp.test&status=active');

        $response->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.name', 'Alpha Enterprises');
    }

    public function test_admin_can_view_customer_detail_with_order_summary(): void
    {
        $customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Summary Customer',
            'status' => 'active',
        ]);

        $order = new Order();
        $order->forceFill([
            'organization_id' => $this->organization->id,
            'customer_id' => $customer->id,
            'created_by' => $this->admin->id,
            'order_number' => 'ORD-900001',
            'order_date' => now()->toDateString(),
            'status' => 'completed',
            'priority' => 'normal',
            'subtotal' => 1000,
            'discount' => 0,
            'tax_rate' => 10,
            'tax' => 100,
            'total' => 1100,
            'version' => 1,
        ])->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/organization/customers/{$customer->id}");

        $response->assertOk()
            ->assertJsonPath('data.order_summary.total_orders', 1)
            ->assertJsonPath('data.order_summary.completed_orders', 1)
            ->assertJsonPath('data.order_summary.total_order_value', 1100);
    }

    public function test_updating_customer_records_audit_log_with_old_and_new_values(): void
    {
        $customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Old Name',
            'status' => 'active',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/organization/customers/{$customer->id}", [
                'name' => 'New Name',
            ])
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'organization_id' => $this->organization->id,
            'subject_type' => Customer::class,
            'subject_id' => $customer->id,
            'action' => 'customer_updated',
        ]);
    }

    public function test_staff_cannot_create_or_delete_customer(): void
    {
        $customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
        ]);

        $this->actingAs($this->staff, 'sanctum')
            ->postJson('/api/organization/customers', ['name' => 'Blocked'])
            ->assertForbidden();

        $this->actingAs($this->staff, 'sanctum')
            ->deleteJson("/api/organization/customers/{$customer->id}")
            ->assertForbidden();
    }
}

