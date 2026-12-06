<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderNote;
use App\Models\OrderStatusHistory;
use App\Models\ActivityLog;
use App\Models\InventoryTransaction;

class OmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $organizations = [
                [
                    'name' => 'Acme Technologies',
                    'slug' => 'acme-technologies',
                    'email' => 'contact@acme.test',
                    'phone' => '9876543210',
                ],
                [
                    'name' => 'Global Retail Solutions',
                    'slug' => 'global-retail',
                    'email' => 'contact@globalretail.test',
                    'phone' => '9876543211',
                ],
            ];
    
            foreach ($organizations as $organizationData) {
                $organization = Organization::updateOrCreate(
                    ['slug' => $organizationData['slug']],
                    [
                        ...$organizationData,
                        'status' => 'active',
                    ]
                );
    
                $this->createUsers($organization);
                $this->createCustomersAndProducts($organization);
                $this->createOrders($organization);
                $this->createPlatformAdmin();
            }
        });
    }

    private function createUsers(Organization $organization): void
    {
        $users = [
            [
                'name' => 'Admin User',
                'email' => 'admin@' . $organization->slug . '.test',
                'role' => 'Admin',
            ],
            [
                'name' => 'Manager User',
                'email' => 'manager@' . $organization->slug . '.test',
                'role' => 'Manager',
            ],
            [
                'name' => 'Staff User',
                'email' => 'staff@' . $organization->slug . '.test',
                'role' => 'Staff',
            ],
        ];

        foreach ($users as $userData) {
            $user = User::firstOrNew([
                'email' => $userData['email'],
            ]);

            $user->forceFill([
                'organization_id' => $organization->id,
                'name' => $userData['name'],
                'password' => 'Password@123',
                'is_active' => true,
                'is_platform_admin' => false,
                'email_verified_at' => now(),
            ]);

            $user->save();

            $user->syncRoles([$userData['role']]);
        }
    }

    private function createCustomersAndProducts(Organization $organization): void
    {
        // Create 100 customers for this organization.
        Customer::factory()
            ->count(100)
            ->make()
            ->each(function (Customer $customer) use ($organization) {
                $customer->forceFill([
                    'organization_id' => $organization->id,
                ])->save();
            });

        // Create 50 products for this organization.
        Product::factory()
            ->count(50)
            ->make()
            ->each(function (Product $product) use ($organization) {
                $product->forceFill([
                    'organization_id' => $organization->id,
                    'stock_quantity' => 1000,
                ])->save();
            });
    }

    private function createOrders(Organization $organization): void
    {
        $customers = Customer::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->get();

        $products = Product::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->get();

        $users = User::where('organization_id', $organization->id)
            ->get()
            ->keyBy(fn (User $user) => $user->getRoleNames()->first());

        $admin = $users['Admin'];
        $manager = $users['Manager'];
        $staff = $users['Staff'];

        $statuses = [
            'draft',
            'pending',
            'confirmed',
            'processing',
            'ready',
            'completed',
            'cancelled',
        ];

        for ($i = 0; $i < 500; $i++) {
            $customer = $customers->random();
            $creator = fake()->randomElement([$admin, $manager]);

            $status = fake()->randomElement($statuses);
            $priority = fake()->randomElement(['low', 'normal', 'high', 'urgent']);

            $selectedProducts = $products->random(
                min(fake()->numberBetween(1, 4), $products->count())
            );

            $order = new Order();

            $order->forceFill([
                'organization_id' => $organization->id,
                'customer_id' => $customer->id,
                'created_by' => $creator->id,
                'assigned_to' => in_array($status, ['draft', 'completed', 'cancelled'])
                    ? null
                    : $staff->id,
                'order_date' => fake()->dateTimeBetween('-6 months', 'now'),
                'status' => $status,
                'priority' => $priority,
                'version' => 1,
            ]);

            $order->save();

            $subtotal = 0;

            foreach ($selectedProducts as $product) {
                $quantity = fake()->numberBetween(1, 3);
                $unitPrice = (float) $product->price;
                $lineTotal = round($unitPrice * $quantity, 2);

                $subtotal += $lineTotal;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ]);
            }

            $subtotal = round($subtotal, 2);
            $discount = round(fake()->randomFloat(2, 0, min(500, $subtotal)), 2);
            $taxRate = 10;
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2);

            $order->forceFill([
                'order_number' => 'ORD-' . str_pad($order->id, 6, '0', STR_PAD_LEFT),
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax_rate' => $taxRate,
                'tax' => $tax,
                'total' => round($subtotal - $discount + $tax, 2),
            ])->save();

            // Record order creation.
            ActivityLog::create([
                'organization_id' => $organization->id,
                'user_id' => $creator->id,
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'action' => 'created',
                'description' => "Order {$order->order_number} was created.",
                'properties' => [
                    'order_number' => $order->order_number,
                    'status' => 'draft',
                    'total' => $order->total,
                ],
            ]);

            // Generate a realistic status history.
            $history = match ($status) {
                'draft' => [],
                'pending' => ['draft', 'pending'],
                'confirmed' => ['draft', 'pending', 'confirmed'],
                'processing' => ['draft', 'pending', 'confirmed', 'processing'],
                'ready' => ['draft', 'pending', 'confirmed', 'processing', 'ready'],
                'completed' => ['draft', 'pending', 'confirmed', 'processing', 'ready', 'completed'],
                'cancelled' => fake()->randomElement([
                    ['draft', 'cancelled'],
                    ['draft', 'pending', 'cancelled'],
                    ['draft', 'pending', 'confirmed', 'cancelled'],
                ]),
            };

            // Record inventory movements for this order.
            $shouldDeductStock = in_array(
                $status,
                ['confirmed', 'processing', 'ready', 'completed']
            );

            $shouldRestoreStock = $status === 'cancelled'
                && in_array('confirmed', $history);

            if ($shouldDeductStock || $shouldRestoreStock) {
                $orderItems = OrderItem::where('order_id', $order->id)->get();

                foreach ($orderItems as $item) {
                    $product = Product::withoutGlobalScopes()
                        ->findOrFail($item->product_id);

                    // Deduct stock when the order is confirmed.
                    if ($shouldDeductStock || $shouldRestoreStock) {
                        $previousQuantity = $product->stock_quantity;
                        $newQuantity = $previousQuantity - $item->quantity;

                        if ($newQuantity < 0) {
                            throw new \RuntimeException(
                                "Insufficient demo stock for product {$product->name}."
                            );
                        }

                        $product->stock_quantity = $newQuantity;
                        $product->save();

                        InventoryTransaction::create([
                            'organization_id' => $organization->id,
                            'product_id' => $product->id,
                            'user_id' => $creator->id,
                            'type' => 'subtraction',
                            'quantity' => $item->quantity,
                            'previous_quantity' => $previousQuantity,
                            'new_quantity' => $newQuantity,
                            'reason' => 'Stock deducted for order ' . $order->order_number,
                        ]);
                    }

                    // Restore stock if a previously confirmed order was cancelled.
                    if ($shouldRestoreStock) {
                        $previousQuantity = $product->stock_quantity;
                        $newQuantity = $previousQuantity + $item->quantity;

                        $product->stock_quantity = $newQuantity;
                        $product->save();

                        InventoryTransaction::create([
                            'organization_id' => $organization->id,
                            'product_id' => $product->id,
                            'user_id' => $creator->id,
                            'type' => 'addition',
                            'quantity' => $item->quantity,
                            'previous_quantity' => $previousQuantity,
                            'new_quantity' => $newQuantity,
                            'reason' => 'Stock restored for cancelled order ' . $order->order_number,
                        ]);
                        
                    }
                }
                // Set timestamp only for orders whose stock remains deducted.
                if ($shouldDeductStock && !$shouldRestoreStock) {
                    $order->stock_deducted_at = now();
                    $order->save();
                }

            }

            OrderStatusHistory::create([
                'organization_id' => $organization->id,
                'order_id' => $order->id,
                'user_id' => $creator->id,
                'previous_status' => null,
                'new_status' => 'draft',
                'remarks' => 'Order created.',
            ]);

            for ($step = 1; $step < count($history); $step++) {
                $oldStatus = $history[$step - 1];
                $newStatus = $history[$step];

                OrderStatusHistory::create([
                    'organization_id' => $organization->id,
                    'order_id' => $order->id,
                    'user_id' => $creator->id,
                    'previous_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'remarks' => "Transitioned from {$oldStatus} to {$newStatus}.",
                ]);

                ActivityLog::create([
                    'organization_id' => $organization->id,
                    'user_id' => $creator->id,
                    'subject_type' => Order::class,
                    'subject_id' => $order->id,
                    'action' => 'status_changed',
                    'description' => "Order {$order->order_number} status changed from {$oldStatus} to {$newStatus}.",
                    'properties' => [
                        'old_status' => $oldStatus,
                        'new_status' => $newStatus,
                    ],
                ]);
            }
            $notes = [
                'Customer requested priority handling.',
                'Order details verified by the operations team.',
                'Product availability checked.',
                'Customer contacted regarding delivery.',
                'Packaging instructions shared with the warehouse.',
                'Order reviewed by the manager.',
            ];

            OrderNote::create([
                'organization_id' => $organization->id,
                'order_id' => $order->id,
                'user_id' => $creator->id,
                'note' => fake()->randomElement($notes),
            ]);
        }
    }

    private function createPlatformAdmin(): void
    {
        $user = User::firstOrNew([
            'email' => 'platform@oms.test',
        ]);

        $user->forceFill([
            'name' => 'Platform Admin',
            'email' => 'platform@oms.test',
            'password' => 'Password@123',
            'organization_id' => null,
            'is_active' => true,
            'is_platform_admin' => true,
            'email_verified_at' => now(),
        ]);

        $user->save();
    }

    
}
