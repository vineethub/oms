<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Models\Order;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Spatie\Permission\Models\Role;

class OrderManagementTest extends TestCase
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
        $this->staff = $this->createUser('staff@test.com', 'Staff');

        $this->customer = new Customer();
        $this->customer->organization_id = $this->organization->id;
        $this->customer->name = 'Test Customer';
        $this->customer->email = 'customer@test.com';
        $this->customer->phone = '9876543210';
        $this->customer->status = 'active';
        $this->customer->save();

        $this->product = new Product();
        $this->product->organization_id = $this->organization->id;
        $this->product->name = 'Test Laptop';
        $this->product->sku = 'LAPTOP-001';
        $this->product->description = 'Test product';
        $this->product->price = 50000;
        $this->product->stock_quantity = 10;
        $this->product->status = 'active';
        $this->product->save();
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

    private function createOrder(): Order
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertCreated();

        return Order::withoutGlobalScopes()
            ->findOrFail($response->json('data.id'));
    }

    public function test_admin_can_create_an_order(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'high',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 2,
                    ],
                ],
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.subtotal', '100000.00')
            ->assertJsonPath('data.tax', '10000.00')
            ->assertJsonPath('data.total', '110000.00');

        $this->assertDatabaseHas('orders', [
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('order_items', [
            'product_id' => $this->product->id,
            'quantity' => 2,
        ]);

        // Stock must not be deducted while creating an order.
        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 10,
        ]);
    }

    public function test_admin_cannot_create_order_for_another_organization_customer(): void
    {
        $otherCustomer = new Customer();
        $otherCustomer->organization_id = $this->otherOrganization->id;
        $otherCustomer->name = 'Other Customer';
        $otherCustomer->email = 'other@test.com';
        $otherCustomer->status = 'active';
        $otherCustomer->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $otherCustomer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertNotFound();
    }

    public function test_order_cannot_be_confirmed_when_stock_is_insufficient(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 11,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ]);

        $response->assertStatus(409);

        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 10,
        ]);
    }

    public function test_confirming_order_deducts_product_stock(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 2,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 8,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'confirmed',
        ]);
    }

    public function test_cancelling_confirmed_order_restores_product_stock(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 2,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        // Confirm the order: stock should decrease from 10 to 8.
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 8,
        ]);

        // Cancel the confirmed order: stock should return to 10.
        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'cancelled',
                'version' => 2,
            ]);

        $response->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'cancelled',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 10,
        ]);
    }

    public function test_cancelling_order_twice_does_not_restore_stock_twice(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 2,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'cancelled',
                'version' => 2,
            ])
            ->assertOk();

        // Attempt to cancel the already cancelled order.
        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'cancelled',
                'version' => 3,
            ]);

        $response->assertStatus(422);

        // Stock must remain 10, not increase to 12.
        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 10,
        ]);
    }

    public function test_pending_order_cannot_be_completed_directly(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'completed',
                'version' => 1,
            ]);

        $response->assertStatus(422);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 10,
        ]);
    }

    public function test_admin_can_assign_order_to_staff_member(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/assign", [
                'assigned_to' => $this->staff->id,
                'version' => 1,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'assigned_to' => $this->staff->id,
        ]);
    }

    public function test_admin_cannot_assign_order_to_staff_from_another_organization(): void
    {
        $otherStaff = new User();
        $otherStaff->name = 'Other Staff';
        $otherStaff->email = 'otherstaff@test.com';
        $otherStaff->password = Hash::make('password');
        $otherStaff->organization_id = $this->otherOrganization->id;
        $otherStaff->is_active = true;
        $otherStaff->is_platform_admin = false;
        $otherStaff->save();
        $otherStaff->assignRole('Staff');

        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/assign", [
                'assigned_to' => $otherStaff->id,
                'version' => 1,
            ]);

        $response->assertStatus(422);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'assigned_to' => null,
        ]);
    }

    public function test_staff_cannot_confirm_an_order(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        $response = $this->actingAs($this->staff, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'stock_quantity' => 10,
        ]);
    }

    public function test_staff_can_process_an_order_assigned_to_them(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        // Admin confirms the order.
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ])
            ->assertOk();

        // Admin assigns the order to Staff.
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/assign", [
                'assigned_to' => $this->staff->id,
                'version' => 2,
            ])
            ->assertOk();

        // Assigned Staff starts processing.
        $response = $this->actingAs($this->staff, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'processing',
                'version' => 3,
            ]);

        $response->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'processing',
            'assigned_to' => $this->staff->id,
        ]);
    }

    public function test_staff_cannot_process_order_assigned_to_another_staff_member(): void
    {
        $anotherStaff = new User();
        $anotherStaff->name = 'Another Staff';
        $anotherStaff->email = 'anotherstaff@test.com';
        $anotherStaff->password = Hash::make('password');
        $anotherStaff->organization_id = $this->organization->id;
        $anotherStaff->is_active = true;
        $anotherStaff->is_platform_admin = false;
        $anotherStaff->save();
        $anotherStaff->assignRole('Staff');

        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        // Admin confirms the order.
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ])
            ->assertOk();

        // Admin assigns the order to another Staff member.
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/assign", [
                'assigned_to' => $anotherStaff->id,
                'version' => 2,
            ])
            ->assertOk();

        // Different Staff member tries to process it.
        $response = $this->actingAs($this->staff, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'processing',
                'version' => 3,
            ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'confirmed',
            'assigned_to' => $anotherStaff->id,
        ]);
    }

    public function test_confirmed_order_items_cannot_be_updated(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        // Confirm the order.
        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
            ])
            ->assertOk();

        // Try to change the order items.
        $response = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/organization/orders/{$orderId}", [
                'version' => 2,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 3,
                    ],
                ],
            ]);

        $response->assertStatus(422);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $orderId,
            'product_id' => $this->product->id,
            'quantity' => 1,
        ]);
    }

    public function test_order_update_rejects_stale_version(): void
    {
        $orderResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $orderResponse->assertCreated();

        $orderId = $orderResponse->json('data.id');

        // First update: version changes from 1 to 2.
        $firstResponse = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/organization/orders/{$orderId}", [
                'version' => 1,
                'priority' => 'high',
            ]);

        $firstResponse->assertOk();

        // Second update uses the old version 1.
        $secondResponse = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/organization/orders/{$orderId}", [
                'version' => 1,
                'priority' => 'low',
            ]);

        $secondResponse->assertStatus(409);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'priority' => 'high',
            'version' => 2,
        ]);
    }

    public function test_creating_order_generates_activity_log(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertCreated();

        $orderId = $response->json('data.id');

        $this->assertDatabaseHas('activity_logs', [
            'organization_id' => $this->organization->id,
            'user_id' => $this->admin->id,
            'subject_type' => \App\Models\Order::class,
            'subject_id' => $orderId,
            'action' => 'created',
        ]);
    }

    public function test_admin_can_view_orders_from_own_organization(): void
    {
        // Create an order in the current organization.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        // Create another organization's customer and product.
        $otherCustomer = new Customer();
        $otherCustomer->organization_id = $this->otherOrganization->id;
        $otherCustomer->name = 'Other Customer';
        $otherCustomer->status = 'active';
        $otherCustomer->save();

        $otherProduct = new Product();
        $otherProduct->organization_id = $this->otherOrganization->id;
        $otherProduct->name = 'Other Laptop';
        $otherProduct->sku = 'OTHER-001';
        $otherProduct->price = 50000;
        $otherProduct->stock_quantity = 10;
        $otherProduct->status = 'active';
        $otherProduct->save();

        // Create an order for the other organization directly.
        $otherOrder = new Order();

        $otherOrder->organization_id = $this->otherOrganization->id;
        $otherOrder->customer_id = $otherCustomer->id;
        $otherOrder->created_by = $this->admin->id;
        $otherOrder->order_date = now()->toDateString();
        $otherOrder->status = 'pending';
        $otherOrder->priority = 'normal';
        $otherOrder->subtotal = 50000;
        $otherOrder->discount = 0;
        $otherOrder->tax_rate = 10;
        $otherOrder->tax = 5000;
        $otherOrder->total = 55000;
        $otherOrder->version = 1;

        $otherOrder->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data');

        $this->assertNotEquals(
            $otherOrder->id,
            $response->json('data.data.0.id')
        );
    }

    public function test_admin_can_filter_orders_by_status(): void
    {
        // Create a pending order.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        // Filter orders by pending status.
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?status=pending');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data');

        $this->assertEquals(
            'pending',
            $response->json('data.data.0.status')
        );
    }

    public function test_admin_can_filter_orders_by_priority(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'urgent',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?priority=urgent');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data');

        $this->assertEquals(
            'urgent',
            $response->json('data.data.0.priority')
        );
    }

    public function test_admin_can_filter_orders_by_date(): void
    {
        $orderDate = '2026-12-05';

        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => $orderDate,
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?order_date=' . $orderDate);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data');

         $this->assertEquals(
             $orderDate,
             substr($response->json('data.data.0.order_date'), 0, 10)
          );
    }

    public function test_admin_can_search_orders_by_order_number(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $orderNumber = $createResponse->json('data.order_number');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?search=' . $orderNumber);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data');

        $this->assertEquals(
            $orderNumber,
            $response->json('data.data.0.order_number')
        );
    }

    public function test_admin_can_search_orders_by_customer_name(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?search=' . urlencode($this->customer->name));

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.customer.name', $this->customer->name);
    }
    public function test_admin_can_paginate_orders(): void
    {
        // Create 3 orders.
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($this->admin, 'sanctum')
                ->postJson('/api/organization/orders', [
                    'customer_id' => $this->customer->id,
                    'order_date' => now()->toDateString(),
                    'priority' => 'normal',
                    'discount' => 0,
                    'items' => [
                        [
                            'product_id' => $this->product->id,
                            'quantity' => 1,
                        ],
                    ],
                ])
                ->assertCreated();
        }

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?per_page=2');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.per_page', 2)
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.current_page', 1);
    }

    public function test_admin_can_view_order_activity_history(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $orderId = $createResponse->json('data.id');

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/organization/orders/{$orderId}/activities");

            $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.action', 'created');
    }

    public function test_admin_cannot_view_other_organization_order_activities(): void
    {
        // Create an order in another organization.
        $otherCustomer = new Customer();
        $otherCustomer->organization_id = $this->otherOrganization->id;
        $otherCustomer->name = 'Other Customer';
        $otherCustomer->status = 'active';
        $otherCustomer->save();

        $otherOrder = new Order();
        $otherOrder->organization_id = $this->otherOrganization->id;
        $otherOrder->customer_id = $otherCustomer->id;
        $otherOrder->created_by = $this->admin->id;
        $otherOrder->order_date = now()->toDateString();
        $otherOrder->status = 'pending';
        $otherOrder->priority = 'normal';
        $otherOrder->subtotal = 50000;
        $otherOrder->discount = 0;
        $otherOrder->tax_rate = 10;
        $otherOrder->tax = 5000;
        $otherOrder->total = 55000;
        $otherOrder->version = 1;
        $otherOrder->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/organization/orders/{$otherOrder->id}/activities");

        $response->assertNotFound();
    }

    public function test_admin_cannot_view_other_organization_order_details(): void
    {
        $otherCustomer = new Customer();
        $otherCustomer->organization_id = $this->otherOrganization->id;
        $otherCustomer->name = 'Other Customer';
        $otherCustomer->status = 'active';
        $otherCustomer->save();

        $otherOrder = new Order();
        $otherOrder->organization_id = $this->otherOrganization->id;
        $otherOrder->customer_id = $otherCustomer->id;
        $otherOrder->created_by = $this->admin->id;
        $otherOrder->order_date = now()->toDateString();
        $otherOrder->status = 'pending';
        $otherOrder->priority = 'normal';
        $otherOrder->subtotal = 50000;
        $otherOrder->discount = 0;
        $otherOrder->tax_rate = 10;
        $otherOrder->tax = 5000;
        $otherOrder->total = 55000;
        $otherOrder->version = 1;
        $otherOrder->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/organization/orders/{$otherOrder->id}");

        $response->assertNotFound();
    }

    public function test_admin_can_update_pending_order(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $orderId = $createResponse->json('data.id');
        $version = Order::findOrFail($orderId)->version;

        $response = $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/organization/orders/{$orderId}", [
                'priority' => 'high',
                'version' => $version,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.priority', 'high');
    }

    public function test_staff_cannot_update_order(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertCreated();

        $orderId = $createResponse->json('data.id');

        $version = Order::findOrFail($orderId)->version;

        $response = $this->actingAs($this->staff, 'sanctum')
            ->putJson("/api/organization/orders/{$orderId}", [
                'priority' => 'high',
                'version' => $version,
            ]);

        $response->assertForbidden();
    }

    public function test_order_creation_rejects_invalid_priority(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'super_urgent',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['priority']);
    }

    public function test_order_creation_rejects_discount_greater_than_subtotal(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 60000,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['discount']);
    }

    public function test_order_creation_rejects_zero_quantity(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 0,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity']);
    }

    public function test_order_creation_rejects_duplicate_products(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 2,
                    ],
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 3,
                    ],
                ],
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.product_id']);
    }
    
    public function test_order_creation_rejects_customer_from_another_organization(): void
    {
        $otherCustomer = new Customer();
        $otherCustomer->organization_id = $this->otherOrganization->id;
        $otherCustomer->name = 'Other Organization Customer';
        $otherCustomer->email = 'other@example.com';
        $otherCustomer->phone = '9999999999';
        $otherCustomer->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $otherCustomer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $response->assertNotFound();
    }
    
    public function test_staff_cannot_assign_orders(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $createResponse->assertCreated();

        $orderId = $createResponse->json('data.id');

        $response = $this->actingAs($this->staff, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/assign", [
                'assigned_to' => $this->staff->id,
            ]);

        $response->assertForbidden();
    }

    public function test_staff_cannot_update_order_priority(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $createResponse->assertCreated();

        $orderId = $createResponse->json('data.id');
        $version = Order::findOrFail($orderId)->version;

        $response = $this->actingAs($this->staff, 'sanctum')
            ->putJson("/api/organization/orders/{$orderId}", [
                'priority' => 'urgent',
                'version' => $version,
            ]);

        $response->assertForbidden();
    }

    public function test_completed_order_cannot_be_cancelled(): void
    {
        // Create an order
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $createResponse->assertCreated();

        $orderId = $createResponse->json('data.id');

        // Move order through valid statuses
        $order = Order::findOrFail($orderId);

        foreach (['confirmed', 'processing', 'ready', 'completed'] as $status) {
            $response = $this->actingAs($this->admin, 'sanctum')
                ->patchJson("/api/organization/orders/{$orderId}/status", [
                    'status' => $status,
                    'version' => $order->version,
                ]);

            $response->assertOk();

            $order->refresh();
        }

        // Try cancelling completed order
        $response = $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'cancelled',
                'version' => $order->version,
            ]);

        $response->assertUnprocessable();
    }

    public function test_custom_role_cannot_confirm_orders(): void
    {
        $role = Role::create([
            'name' => 'Supervisor',
            'guard_name' => 'web',
        ]);

        $role->givePermissionTo('update-order-status');

        $supervisor = new User();
        $supervisor->name = 'Supervisor User';
        $supervisor->email = 'supervisor@example.com';
        $supervisor->password = Hash::make('password');
        $supervisor->organization_id = $this->organization->id;
        $supervisor->is_active = true;
        $supervisor->is_platform_admin = false;
        $supervisor->save();

        $supervisor->assignRole($role);

        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'priority' => 'normal',
                'discount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'quantity' => 1,
                    ],
                ],
            ]);

        $createResponse->assertCreated();

        $orderId = $createResponse->json('data.id');
        $version = Order::findOrFail($orderId)->version;

        $response = $this->actingAs($supervisor, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => $version,
            ]);

        $response->assertForbidden();
    }


    public function test_admin_can_delete_draft_order(): void
    {
        $order = $this->createOrder();

        $order->status = 'draft';
        $order->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson('/api/organization/orders/' . $order->id);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('orders', [
            'id' => $order->id,
        ]);
    }

    public function test_admin_can_delete_cancelled_order(): void
    {
        $order = $this->createOrder();

        $order->status = 'cancelled';
        $order->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson('/api/organization/orders/' . $order->id);

        $response->assertOk();

        $this->assertSoftDeleted('orders', [
            'id' => $order->id,
        ]);
    }

        public function test_admin_cannot_delete_pending_order(): void
        {
            $order = $this->createOrder();

            $response = $this->actingAs($this->admin, 'sanctum')
                ->deleteJson('/api/organization/orders/' . $order->id);

            $response->assertUnprocessable()
                ->assertJsonPath('success', false);

            $this->assertDatabaseHas('orders', [
                'id' => $order->id,
                'deleted_at' => null,
            ]);
        }

    public function test_deleting_order_creates_activity_log(): void
    {
        $order = $this->createOrder();

        $order->status = 'draft';
        $order->save();

        $response = $this->actingAs($this->admin, 'sanctum')
            ->deleteJson('/api/organization/orders/' . $order->id);

        $response->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => Order::class,
            'subject_id' => $order->id,
            'action' => 'deleted',
        ]);
    }

}
