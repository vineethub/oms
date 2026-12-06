<?php

namespace Tests\Feature;

use App\Events\OrderAssigned;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class NotificationAndOrderEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected Organization $organization;
    protected User $admin;
    protected User $staff;
    protected User $otherStaff;
    protected Customer $customer;
    protected Product $product;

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
        $this->otherStaff = $this->makeUser('staff2@acme.test', 'Staff');

        $this->customer = Customer::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Rohan Verma',
            'email' => 'rohan@client.test',
            'status' => 'active',
        ]);

        $this->product = Product::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Enterprise Router',
            'sku' => 'RTR-900',
            'price' => 2000,
            'stock_quantity' => 6,
            'status' => 'active',
        ]);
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

    public function test_assigning_order_dispatches_event_and_creates_notification_and_can_be_marked_read(): void
    {
        $createRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 1],
                ],
            ])
            ->assertCreated();

        $orderId = $createRes->json('data.id');

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/assign", [
                'assigned_to' => $this->staff->id,
                'version' => 1,
            ])
            ->assertOk();

        $notifList = $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $notificationId = $notifList->json('data.notifications.data.0.id');

        $this->actingAs($this->staff, 'sanctum')
            ->patchJson("/api/organization/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/notifications?filter=unread')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_order_assigned_event_is_dispatched(): void
    {
        Event::fake([OrderAssigned::class]);

        $createRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'assigned_to' => $this->staff->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 1],
                ],
            ])
            ->assertCreated();

        Event::assertDispatched(OrderAssigned::class);
    }

    public function test_status_change_records_status_history_with_remarks_and_triggers_low_stock_alert(): void
    {
        $createRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'assigned_to' => $this->staff->id,
                'items' => [
                    ['product_id' => $this->product->id, 'quantity' => 3], // leaves stock=3 <= 5
                ],
            ])
            ->assertCreated();

        $orderId = $createRes->json('data.id');

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson("/api/organization/orders/{$orderId}/status", [
                'status' => 'confirmed',
                'version' => 1,
                'remarks' => 'Customer paid advance.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status_histories.0.new_status', 'confirmed')
            ->assertJsonPath('data.status_histories.0.remarks', 'Customer paid advance.');

        // Admin should receive low stock notification because stock dropped to 3.
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $this->admin->id,
        ]);
    }

    public function test_staff_only_views_assigned_orders_in_listing_and_detail(): void
    {
        $assignedRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'assigned_to' => $this->staff->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            ])
            ->assertCreated();

        $unassignedRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'assigned_to' => $this->otherStaff->id,
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            ])
            ->assertCreated();

        $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $assignedRes->json('data.id'));

        $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/organization/orders/' . $unassignedRes->json('data.id'))
            ->assertForbidden();
    }

    public function test_orders_support_email_product_search_date_range_and_sorting(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->subDays(2)->toDateString(),
                'priority' => 'high',
                'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?search=RTR-900&sort_by=total&sort_dir=desc')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/orders?search=rohan@client.test&date_from=' . now()->subDays(3)->toDateString() . '&date_to=' . now()->toDateString())
            ->assertOk()
            ->assertJsonCount(1, 'data.data');
    }

    public function test_dashboard_returns_average_order_value_and_revenue_trend(): void
    {
        $orderRes = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/organization/orders', [
                'customer_id' => $this->customer->id,
                'order_date' => now()->toDateString(),
                'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            ])
            ->assertCreated();

        $orderId = $orderRes->json('data.id');
        foreach ([['confirmed', 1], ['processing', 2], ['ready', 3], ['completed', 4]] as [$st, $v]) {
            $this->actingAs($this->admin, 'sanctum')
                ->patchJson("/api/organization/orders/{$orderId}/status", [
                    'status' => $st,
                    'version' => $v,
                ])
                ->assertOk();
        }

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/organization/dashboard?period=day')
            ->assertOk()
            ->assertJsonPath('data.revenue.total', 2200)
            ->assertJsonPath('data.revenue.average_order_value', 2200)
            ->assertJsonPath('data.revenue_trend.period', 'day')
            ->assertJsonCount(14, 'data.revenue_trend.points');
    }
}

