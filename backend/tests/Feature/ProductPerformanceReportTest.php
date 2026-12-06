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
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductPerformanceReportTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
    protected Organization $otherOrganization;

    protected User $admin;
    protected User $staff;

    protected Customer $customer;

    protected Product $product;
    protected Product $secondProduct;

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

        $this->product = $this->createProduct(
            'Product One',
            'PROD-001'
        );

        $this->secondProduct = $this->createProduct(
            'Product Two',
            'PROD-002'
        );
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

    private function createProduct(string $name, string $sku): Product
    {
        $product = new Product();
        $product->organization_id = $this->organization->id;
        $product->name = $name;
        $product->sku = $sku;
        $product->price = 100;
        $product->stock_quantity = 100;
        $product->status = 'active';
        $product->save();

        return $product;
    }

    private function createCompletedOrder(
        string $orderDate = '2026-12-05',
        string $status = 'completed',
        ?Organization $organization = null
    ): Order {
        $order = new Order();

        $order->organization_id = ($organization ?? $this->organization)->id;
        $order->customer_id = $this->customer->id;
        $order->created_by = $this->admin->id;
        $order->order_date = $orderDate;
        $order->status = $status;
        $order->priority = 'normal';
        $order->subtotal = 1000;
        $order->discount = 0;
        $order->tax_rate = 10;
        $order->tax = 100;
        $order->total = 1100;
        $order->version = 1;
        $order->save();

        return $order;
    }

    private function addOrderItem(
        Order $order,
        Product $product,
        int $quantity,
        float $unitPrice = 100
    ): void {
        $item = new OrderItem();
        $item->order_id = $order->id;
        $item->product_id = $product->id;
        $item->product_name = $product->name;
        $item->product_sku = $product->sku;
        $item->quantity = $quantity;
        $item->unit_price = $unitPrice;
        $item->line_total = $quantity * $unitPrice;
        $item->save();
    }

    public function test_admin_can_view_product_performance_report(): void
    {
        $order = $this->createCompletedOrder();

        $this->addOrderItem($order, $this->product, 5);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.product_name', 'Product One')
            ->assertJsonPath('data.products.data.0.total_quantity_sold', 5)
            ->assertJsonPath('data.products.data.0.total_revenue', 500);
    }

    public function test_product_report_calculates_total_quantity_and_revenue(): void
    {
        $firstOrder = $this->createCompletedOrder();
        $secondOrder = $this->createCompletedOrder();

        $this->addOrderItem($firstOrder, $this->product, 5);
        $this->addOrderItem($secondOrder, $this->product, 3);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.total_quantity_sold', 8)
            ->assertJsonPath('data.products.data.0.total_revenue', 800)
            ->assertJsonPath('data.products.data.0.total_orders', 2);
    }

    public function test_product_report_only_counts_completed_orders(): void
    {
        $completedOrder = $this->createCompletedOrder(
            '2026-12-05',
            'completed'
        );

        $pendingOrder = $this->createCompletedOrder(
            '2026-12-05',
            'pending'
        );

        $this->addOrderItem($completedOrder, $this->product, 5);
        $this->addOrderItem($pendingOrder, $this->product, 10);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.total_quantity_sold', 5)
            ->assertJsonPath('data.products.data.0.total_revenue', 500);
    }

    public function test_product_report_orders_best_selling_products_first(): void
    {
        $order = $this->createCompletedOrder();

        $this->addOrderItem($order, $this->product, 3);
        $this->addOrderItem($order, $this->secondProduct, 8);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.product_name', 'Product Two')
            ->assertJsonPath('data.products.data.0.total_quantity_sold', 8)
            ->assertJsonPath('data.products.data.1.product_name', 'Product One')
            ->assertJsonPath('data.products.data.1.total_quantity_sold', 3);
    }

    public function test_product_report_respects_date_filters(): void
    {
        $oldOrder = $this->createCompletedOrder('2026-12-01');
        $newOrder = $this->createCompletedOrder('2026-12-05');

        $this->addOrderItem($oldOrder, $this->product, 10);
        $this->addOrderItem($newOrder, $this->product, 5);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance?from_date=2026-12-04&to_date=2026-12-06');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.total_quantity_sold', 5)
            ->assertJsonPath('data.products.data.0.total_revenue', 500);
    }

    public function test_product_report_only_shows_own_organization_data(): void
    {
        $ownOrder = $this->createCompletedOrder();

        $otherOrder = $this->createCompletedOrder(
            '2026-12-05',
            'completed',
            $this->otherOrganization
        );

        $this->addOrderItem($ownOrder, $this->product, 5);
        $this->addOrderItem($otherOrder, $this->product, 20);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.total_quantity_sold', 5)
            ->assertJsonPath('data.products.data.0.total_revenue', 500);
    }

    public function test_staff_cannot_view_product_performance_report(): void
    {
        $response = $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/reports/product-performance');

        $response->assertForbidden();
    }

    public function test_product_report_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/product-performance?from_date=2026-12-06&to_date=2026-12-01');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['to_date']);
    }
}
