<?php

namespace Tests\Feature;

use App\Models\InventoryTransaction;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventoryReportTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
    protected Organization $otherOrganization;

    protected User $admin;
    protected User $staff;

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

        $this->product = $this->createProduct(
            'Product One',
            'PROD-001',
            3
        );

        $this->secondProduct = $this->createProduct(
            'Product Two',
            'PROD-002',
            20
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

    private function createProduct(
        string $name,
        string $sku,
        int $stock
    ): Product {
        $product = new Product();
        $product->organization_id = $this->organization->id;
        $product->name = $name;
        $product->sku = $sku;
        $product->price = 100;
        $product->stock_quantity = $stock;
        $product->status = 'active';
        $product->save();

        return $product;
    }

    private function createTransaction(
        Product $product,
        string $type,
        int $quantity,
        string $createdAt = '2026-12-05 10:00:00',
        ?Organization $organization = null
    ): InventoryTransaction {
        $transaction = new InventoryTransaction();

        $transaction->organization_id = (
            $organization ?? $this->organization
        )->id;

        $transaction->product_id = $product->id;
        $transaction->user_id = $this->admin->id;
        $transaction->type = $type;
        $transaction->quantity = $quantity;
        $transaction->previous_quantity = 10;
        $transaction->new_quantity = $type === 'addition'
            ? 10 + $quantity
            : 10 - $quantity;

        $transaction->reason = 'Test stock movement';
        $transaction->created_at = $createdAt;
        $transaction->updated_at = $createdAt;
        $transaction->save();

        return $transaction;
    }

    public function test_admin_can_view_inventory_report(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory');

        $response->assertOk()
            ->assertJsonPath('data.stock_summary.total_products', 2)
            ->assertJsonPath('data.stock_summary.low_stock_products', 1);
    }

    public function test_inventory_report_shows_current_stock_levels(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory');

        $response->assertOk()
            ->assertJsonPath('data.products.data.0.name', 'Product One')
            ->assertJsonPath('data.products.data.0.stock_quantity', 3)
            ->assertJsonPath('data.products.data.1.name', 'Product Two')
            ->assertJsonPath('data.products.data.1.stock_quantity', 20);
    }

    public function test_inventory_report_can_filter_low_stock_products(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory?low_stock=1');

        $response->assertOk()
            ->assertJsonPath('data.filters.low_stock', true)
            ->assertJsonPath('data.products.total', 1)
            ->assertJsonPath('data.products.data.0.name', 'Product One');
    }

    public function test_inventory_report_calculates_stock_movements(): void
    {
        $this->createTransaction($this->product, 'addition', 10);
        $this->createTransaction($this->product, 'addition', 5);
        $this->createTransaction($this->product, 'subtraction', 3);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory');

        $response->assertOk()
            ->assertJsonPath('data.movement_summary.total_transactions', 3)
            ->assertJsonPath('data.movement_summary.total_additions', 15)
            ->assertJsonPath('data.movement_summary.total_subtractions', 3);
    }

    public function test_inventory_report_groups_transactions_by_type(): void
    {
        $this->createTransaction($this->product, 'addition', 10);
        $this->createTransaction($this->product, 'addition', 5);
        $this->createTransaction($this->product, 'subtraction', 3);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory');

        $response->assertOk()
            ->assertJsonPath('data.transactions_by_type.0.type', 'addition')
            ->assertJsonPath('data.transactions_by_type.0.total_transactions', 2)
            ->assertJsonPath('data.transactions_by_type.0.total_quantity', 15)
            ->assertJsonPath('data.transactions_by_type.1.type', 'subtraction')
            ->assertJsonPath('data.transactions_by_type.1.total_transactions', 1)
            ->assertJsonPath('data.transactions_by_type.1.total_quantity', 3);
    }

    public function test_inventory_report_respects_date_filters(): void
    {
        $this->createTransaction(
            $this->product,
            'addition',
            10,
            '2026-12-01 10:00:00'
        );

        $this->createTransaction(
            $this->product,
            'addition',
            5,
            '2026-12-05 10:00:00'
        );

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory?from_date=2026-12-04&to_date=2026-12-06');

        $response->assertOk()
            ->assertJsonPath('data.movement_summary.total_transactions', 1)
            ->assertJsonPath('data.movement_summary.total_additions', 5);
    }

    public function test_inventory_report_only_shows_own_organization_data(): void
    {
        $otherProduct = new Product();
        $otherProduct->organization_id = $this->otherOrganization->id;
        $otherProduct->name = 'Other Organization Product';
        $otherProduct->sku = 'OTHER-001';
        $otherProduct->price = 100;
        $otherProduct->stock_quantity = 50;
        $otherProduct->status = 'active';
        $otherProduct->save();

        $this->createTransaction(
            $this->product,
            'addition',
            10
        );

        $this->createTransaction(
            $otherProduct,
            'addition',
            50,
            '2026-12-05 10:00:00',
            $this->otherOrganization
        );

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory');

        $response->assertOk()
            ->assertJsonPath('data.stock_summary.total_products', 2)
            ->assertJsonPath('data.movement_summary.total_transactions', 1)
            ->assertJsonPath('data.movement_summary.total_additions', 10);
    }

    public function test_staff_cannot_view_inventory_report(): void
    {
        $response = $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/reports/inventory');

        $response->assertForbidden();
    }

    public function test_inventory_report_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/reports/inventory?from_date=2026-12-06&to_date=2026-12-01');

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['to_date']);
    }
}
