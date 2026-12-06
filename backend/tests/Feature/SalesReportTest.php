<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SalesReportTest extends TestCase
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

    private function createCompletedOrder(
        Organization $organization,
        string $orderDate,
        float $subtotal = 1000,
        float $discount = 0
    ): Order {
        $order = new Order();
    
        $order->organization_id = $organization->id;
        $order->customer_id = $this->customer->id;
        $order->created_by = $this->admin->id;
        $order->order_date = $orderDate;
        $order->status = 'completed';
        $order->priority = 'normal';
        $order->subtotal = $subtotal;
        $order->discount = $discount;
        $order->tax_rate = 10;
        $order->tax = ($subtotal - $discount) * 0.10;
        $order->total = ($subtotal - $discount) + $order->tax;
        $order->version = 1;
    
        $order->save();
    
        return $order;
    }

    public function test_admin_can_view_sales_report(): void
    {
        $this->createCompletedOrder(
            $this->organization,
            '2026-12-05',
            1000
        );

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/sales');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.summary.total_subtotal', 1000)
            ->assertJsonPath('data.summary.total_tax', 100)
            ->assertJsonPath('data.summary.total_revenue', 1100)
            ->assertJsonPath('data.summary.average_order_value', 1100);
    }

    public function test_sales_report_only_counts_completed_orders(): void
    {
        $this->createCompletedOrder(
            $this->organization,
            '2026-12-05',
            1000
        );

        $pendingOrder = $this->createCompletedOrder(
            $this->organization,
            '2026-12-05',
            2000
        );

        $pendingOrder->update(['status' => 'pending']);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/sales');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.summary.total_revenue', 1100);
    }

    public function test_sales_report_respects_date_filters(): void
    {
        $this->createCompletedOrder(
            $this->organization,
            '2026-12-01',
            1000
        );

        $this->createCompletedOrder(
            $this->organization,
            '2026-12-05',
            2000
        );

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/sales?from_date=2026-12-04&to_date=2026-12-06');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.summary.total_revenue', 2200);
    }

    public function test_sales_report_only_shows_own_organization_data(): void
    {
        $this->createCompletedOrder(
            $this->organization,
            '2026-12-05',
            1000
        );

        $this->createCompletedOrder(
            $this->otherOrganization,
            '2026-12-05',
            5000
        );

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/sales');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_orders', 1)
            ->assertJsonPath('data.summary.total_revenue', 1100);
    }

    public function test_staff_cannot_view_sales_report(): void
    {
        $response = $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/reports/sales');

        $response->assertForbidden();
    }

    public function test_sales_report_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/sales?from_date=2026-12-06&to_date=2026-12-01');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['to_date']);
    }
}
