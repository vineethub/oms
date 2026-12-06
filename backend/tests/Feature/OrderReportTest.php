<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OrderReportTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
    protected Organization $otherOrganization;

    protected User $admin;
    protected User $staff;

    protected Customer $customer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->organization = Organization::create([
            'name' => 'Test Organization',
            'slug' => 'test-organization',
            'status' => 'active',
        ]);

        $this->otherOrganization = Organization::create([
            'name' => 'Other Organization',
            'slug' => 'other-organization',
            'status' => 'active',
        ]);

        $this->admin = $this->createUser(
            'admin@example.test',
            'Admin'
        );

        $this->staff = $this->createUser(
            'staff@example.test',
            'Staff'
        );

        $this->customer = new Customer();
        $this->customer->organization_id = $this->organization->id;
        $this->customer->name = 'Test Customer';
        $this->customer->email = 'customer@example.test';
        $this->customer->status = 'active';
        $this->customer->save();

        $this->product = new Product();
        $this->product->organization_id = $this->organization->id;
        $this->product->name = 'Test Product';
        $this->product->sku = 'TEST-001';
        $this->product->price = 100;
        $this->product->stock_quantity = 100;
        $this->product->status = 'active';
        $this->product->save();
    }

    private function createUser(string $email, string $role): User
    {
        $user = new User();
        $user->name = $role;
        $user->email = $email;
        $user->password = Hash::make('password');
        $user->organization_id = $this->organization->id;
        $user->is_active = true;
        $user->is_platform_admin = false;
        $user->save();

        $user->assignRole($role);

        return $user;
    }

    private function createOrder(
        string $status = 'pending',
        string $priority = 'normal',
        ?string $orderDate = null,
        ?Organization $organization = null
    ): Order {
        $order = new Order();

        $order->organization_id = ($organization ?? $this->organization)->id;
        $order->customer_id = $this->customer->id;
        $order->created_by = $this->admin->id;
        $order->order_date = $orderDate ?? now()->toDateString();
        $order->status = $status;
        $order->priority = $priority;
        $order->subtotal = 1000;
        $order->discount = 0;
        $order->tax_rate = 10;
        $order->tax = 100;
        $order->total = 1100;
        $order->version = 1;

        $order->save();

        return $order;
    }

    public function test_admin_can_view_order_report(): void
    {
        $this->createOrder('pending', 'normal');
        $this->createOrder('completed', 'high');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/orders');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 2);
    }

    public function test_order_report_groups_orders_by_status(): void
    {
        $this->createOrder('pending');
        $this->createOrder('pending');
        $this->createOrder('completed');
        $this->createOrder('cancelled');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/orders');

        $response->assertOk()
            ->assertJsonPath('data.orders_by_status.0.status', 'cancelled')
            ->assertJsonPath('data.orders_by_status.0.total', 1)
            ->assertJsonPath('data.orders_by_status.1.status', 'completed')
            ->assertJsonPath('data.orders_by_status.1.total', 1)
            ->assertJsonPath('data.orders_by_status.2.status', 'pending')
            ->assertJsonPath('data.orders_by_status.2.total', 2);
    }

    public function test_order_report_groups_orders_by_priority(): void
    {
        $this->createOrder('pending', 'normal');
        $this->createOrder('pending', 'high');
        $this->createOrder('completed', 'high');
        $this->createOrder('pending', 'low');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/orders');

        $response->assertOk()
            ->assertJsonPath('data.orders_by_priority.0.priority', 'high')
            ->assertJsonPath('data.orders_by_priority.0.total', 2)
            ->assertJsonPath('data.orders_by_priority.1.priority', 'low')
            ->assertJsonPath('data.orders_by_priority.1.total', 1)
            ->assertJsonPath('data.orders_by_priority.2.priority', 'normal')
            ->assertJsonPath('data.orders_by_priority.2.total', 1);
    }

    public function test_order_report_respects_date_filters(): void
    {
        $this->createOrder('pending', 'normal', '2026-12-01');
        $this->createOrder('completed', 'high', '2026-12-05');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/orders?from_date=2026-12-04&to_date=2026-12-06');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.orders_by_status.0.status', 'completed')
            ->assertJsonPath('data.orders_by_status.0.total', 1);
    }

    public function test_order_report_only_shows_own_organization_data(): void
    {
        $this->createOrder('pending', 'normal');
        $this->createOrder(
            'completed',
            'high',
            '2026-12-05',
            $this->otherOrganization
        );

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/orders');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.orders_by_status.0.status', 'pending')
            ->assertJsonPath('data.orders_by_status.0.total', 1);
    }

    public function test_staff_cannot_view_order_report(): void
    {
        $response = $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/reports/orders');

        $response->assertForbidden();
    }

    public function test_order_report_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/orders?from_date=2026-12-06&to_date=2026-12-01');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['to_date']);
    }
}
