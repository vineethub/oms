<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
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

        $this->admin = $this->makeUser('admin@acme.test', 'Admin');
        $this->staff = $this->makeUser('staff@acme.test', 'Staff');
    }

    private function makeUser(string $email, string $role): User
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

    public function test_admin_can_create_product(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/products', [
                'name' => 'Mechanical Keyboard',
                'sku' => 'KB-100',
                'price' => 4500,
                'stock_quantity' => 20,
                'status' => 'active',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.sku', 'KB-100')
            ->assertJsonPath('data.stock_quantity', 20);
    }

    public function test_admin_can_search_and_filter_low_stock_products(): void
    {
        Product::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'USB-C Hub',
            'sku' => 'HUB-01',
            'stock_quantity' => 3,
            'status' => 'active',
        ]);

        Product::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'USB-C Cable',
            'sku' => 'CBL-01',
            'stock_quantity' => 50,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/products?search=HUB&low_stock=1');

        $response->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.sku', 'HUB-01')
            ->assertJsonPath('data.data.0.is_low_stock', true);
    }

    public function test_updating_product_creates_audit_log(): void
    {
        $product = Product::factory()->create([
            'organization_id' => $this->organization->id,
            'price' => 1000,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/organization/products/{$product->id}", [
                'price' => 1250,
            ])
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'organization_id' => $this->organization->id,
            'subject_type' => Product::class,
            'subject_id' => $product->id,
            'action' => 'product_updated',
        ]);
    }

    public function test_staff_cannot_create_product(): void
    {
        $this->actingAs($this->staff, 'sanctum')
            ->postJson('/api/organization/products', [
                'name' => 'Blocked',
                'sku' => 'BLK-01',
                'price' => 100,
            ])
            ->assertForbidden();
    }
}

