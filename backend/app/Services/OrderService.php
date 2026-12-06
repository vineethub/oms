<?php

namespace App\Services;

use App\Events\LowStockDetected;
use App\Events\OrderAssigned;
use App\Events\OrderStatusChanged;
use App\Exceptions\DomainRuleException;
use App\Models\Customer;
use App\Models\InventoryTransaction;
use App\Models\Order;
use App\Models\OrderNote;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public const LOW_STOCK_THRESHOLD = 5;

    public const STATUS_TRANSITIONS = [
        'draft' => ['pending', 'cancelled'],
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'cancelled'],
        'processing' => ['ready'],
        'ready' => ['completed'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    public function listOrders(User $user, array $filters): LengthAwarePaginator
    {
        $query = Order::with([
            'customer:id,name,email,phone',
            'creator:id,name',
            'assignee:id,name',
            'items',
        ]);

        // Staff users only see orders assigned to them.
        if ($user->isStaffOnly()) {
            $query->where('assigned_to', $user->id);
        }

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);

            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('items', function ($itemQuery) use ($search) {
                        $itemQuery->where('product_name', 'like', "%{$search}%")
                            ->orWhere('product_sku', 'like', "%{$search}%");
                    })
                    ->orWhereHas('assignee', function ($assigneeQuery) use ($search) {
                        $assigneeQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['priority'])) {
            $query->where('priority', $filters['priority']);
        }

        if (!empty($filters['customer_id'])) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        if (!empty($filters['assigned_to'])) {
            $query->where('assigned_to', (int) $filters['assigned_to']);
        }

        if (!empty($filters['order_date'])) {
            $query->whereDate('order_date', $filters['order_date']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('order_date', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('order_date', '<=', $filters['date_to']);
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDir = strtolower($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($sortBy) {
            'customer' => $query->orderBy(
                Customer::select('name')
                    ->whereColumn('customers.id', 'orders.customer_id')
                    ->limit(1),
                $sortDir
            ),
            'order_date', 'total', 'status', 'priority', 'created_at' => $query->orderBy($sortBy, $sortDir),
            default => $query->latest(),
        };

        if ($sortBy !== 'created_at') {
            $query->orderByDesc('id');
        }

        return $query
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();
    }

    public function createOrder(User $user, array $validated): Order
    {
        $organizationId = $user->organization_id;

        $customer = Customer::findOrFail($validated['customer_id']);
        if ((int) $customer->organization_id !== (int) $organizationId) {
            abort(404);
        }

        $assignee = null;
        if (!empty($validated['assigned_to'])) {
            $assignee = $this->resolveActiveEmployee((int) $validated['assigned_to'], $organizationId);
        }

        $initialStatus = $validated['status'] ?? 'pending';

        return DB::transaction(function () use (
            $user,
            $validated,
            $organizationId,
            $customer,
            $assignee,
            $initialStatus
        ) {
            [$subtotal, $orderItems] = $this->buildOrderItems($validated['items']);

            $discount = (float) ($validated['discount'] ?? 0);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount' => ['Discount cannot exceed the subtotal.'],
                ]);
            }

            $taxRate = 10.0;
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2);
            $total = round($subtotal - $discount + $tax, 2);

            $order = new Order();
            $order->organization_id = $organizationId;
            $order->customer_id = $customer->id;
            $order->created_by = $user->id;
            $order->assigned_to = $assignee?->id;
            $order->order_date = $validated['order_date'];
            $order->status = $initialStatus;
            $order->priority = $validated['priority'] ?? 'normal';
            $order->subtotal = $subtotal;
            $order->discount = $discount;
            $order->tax_rate = $taxRate;
            $order->tax = $tax;
            $order->total = $total;
            $order->version = 1;
            $order->save();

            $order->order_number = 'ORD-' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT);
            $order->save();

            $order->items()->createMany($orderItems);

            OrderStatusHistory::create([
                'organization_id' => $organizationId,
                'order_id' => $order->id,
                'user_id' => $user->id,
                'previous_status' => null,
                'new_status' => $initialStatus,
                'remarks' => 'Order created.',
            ]);

            if (!empty($validated['note']) && trim((string) $validated['note']) !== '') {
                OrderNote::create([
                    'organization_id' => $organizationId,
                    'order_id' => $order->id,
                    'user_id' => $user->id,
                    'note' => trim((string) $validated['note']),
                ]);
            }

            $this->activityLogService->log(
                $order,
                'created',
                "Order {$order->order_number} was created.",
                [
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'total' => $order->total,
                    'assigned_to' => $assignee?->name,
                ],
                $user
            );

            if ($assignee) {
                DB::afterCommit(fn () => event(new OrderAssigned($order, $assignee, $user)));
            }

            return $order->load([
                'customer:id,name,email,phone,address',
                'creator:id,name',
                'assignee:id,name',
                'items',
                'statusHistories.user:id,name',
            ]);
        });
    }

    public function getOrderDetails(Order $order): Order
    {
        return $order->load([
            'customer:id,name,email,phone,address',
            'creator:id,name',
            'assignee:id,name',
            'items',
            'statusHistories' => fn ($q) => $q->with('user:id,name')->latest('created_at')->orderByDesc('id'),
        ]);
    }

    public function updateOrder(User $user, Order $order, array $validated): Order
    {
        return DB::transaction(function () use ($user, $order, $validated) {
            $order = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $order->version !== (int) $validated['version']) {
                throw new DomainRuleException(
                    'Order has been modified. Please refresh and try again.',
                    409
                );
            }

            $editable = in_array($order->status, ['draft', 'pending'], true);
            $restrictedFields = ['customer_id', 'order_date', 'discount', 'items'];

            foreach ($restrictedFields as $field) {
                if (array_key_exists($field, $validated) && !$editable) {
                    throw new DomainRuleException(
                        "The {$field} field cannot be changed after order confirmation.",
                        422
                    );
                }
            }

            $changes = [];

            if (isset($validated['customer_id'])) {
                $customer = Customer::findOrFail($validated['customer_id']);
                if ((int) $order->customer_id !== (int) $customer->id) {
                    $changes['customer_id'] = ['old' => $order->customer_id, 'new' => $customer->id];
                    $order->customer_id = $customer->id;
                }
            }

            if (isset($validated['order_date'])) {
                $oldDate = $order->order_date?->toDateString();
                if ($oldDate !== $validated['order_date']) {
                    $changes['order_date'] = ['old' => $oldDate, 'new' => $validated['order_date']];
                }
                $order->order_date = $validated['order_date'];
            }

            if (isset($validated['priority'])) {
                if (in_array($order->status, ['completed', 'cancelled'], true)) {
                    throw new DomainRuleException(
                        'Priority cannot be changed for a completed or cancelled order.',
                        422
                    );
                }
                if ($order->priority !== $validated['priority']) {
                    $changes['priority'] = ['old' => $order->priority, 'new' => $validated['priority']];
                }
                $order->priority = $validated['priority'];
            }

            if (array_key_exists('discount', $validated) || isset($validated['items'])) {
                $oldTotal = $order->total;

                if (isset($validated['items'])) {
                    [$subtotal, $orderItems] = $this->buildOrderItems($validated['items']);
                    $order->items()->delete();
                    $order->items()->createMany($orderItems);
                    $changes['items'] = ['updated' => true];
                } else {
                    $subtotal = (float) $order->subtotal;
                }

                $discount = (float) ($validated['discount'] ?? $order->discount);
                if ($discount > $subtotal) {
                    throw ValidationException::withMessages([
                        'discount' => ['Discount cannot exceed the subtotal.'],
                    ]);
                }

                $tax = round(($subtotal - $discount) * (float) $order->tax_rate / 100, 2);
                $newTotal = round($subtotal - $discount + $tax, 2);

                if ((float) $order->discount !== $discount) {
                    $changes['discount'] = ['old' => (float) $order->discount, 'new' => $discount];
                }
                if ((float) $oldTotal !== $newTotal) {
                    $changes['total'] = ['old' => (float) $oldTotal, 'new' => $newTotal];
                }

                $order->subtotal = $subtotal;
                $order->discount = $discount;
                $order->tax = $tax;
                $order->total = $newTotal;
            }

            $order->version++;
            $order->save();

            $this->activityLogService->log(
                $order,
                'updated',
                "Order {$order->order_number} was updated.",
                [
                    'updated_fields' => array_keys(
                        array_intersect_key(
                            $validated,
                            array_flip(['customer_id', 'order_date', 'priority', 'discount', 'items'])
                        )
                    ),
                    'changes' => $changes,
                ],
                $user
            );

            return $this->getOrderDetails($order->fresh());
        });
    }

    public function updateStatus(
        User $user,
        Order $order,
        string $newStatus,
        int $version,
        ?string $remarks = null
    ): Order {
        return DB::transaction(function () use ($user, $order, $newStatus, $version, $remarks) {
            $order = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $order->version !== $version) {
                throw new DomainRuleException(
                    'Order has been modified. Please refresh and try again.',
                    409
                );
            }

            $oldStatus = $order->status;

            if (!in_array($newStatus, self::STATUS_TRANSITIONS[$oldStatus] ?? [], true)) {
                throw new DomainRuleException(
                    "Cannot change order status from {$oldStatus} to {$newStatus}.",
                    422
                );
            }

            // Enforce role-specific transition authorization after confirming transition validity.
            $isAdminOrManager = $user->hasAnyRole(['Admin', 'Manager']);
            $isStaff = $user->hasRole('Staff') && !$isAdminOrManager;

            if ($isStaff) {
                if (!in_array($newStatus, ['processing', 'ready'], true)) {
                    throw new DomainRuleException(
                        'Staff can only move assigned orders to Processing or Ready.',
                        403
                    );
                }

                if ((int) $order->assigned_to !== (int) $user->id) {
                    throw new DomainRuleException(
                        'You can only update orders assigned to you.',
                        403
                    );
                }
            } elseif (!$isAdminOrManager) {
                throw new DomainRuleException(
                    'You are not authorized to change order status.',
                    403
                );
            }

            $order->load('items');
            $lowStockProducts = [];

            if ($newStatus === 'confirmed') {
                $lowStockProducts = $this->deductStockForOrder($order, $user);
                $order->stock_deducted_at = now();
            }

            if ($newStatus === 'cancelled' && $order->stock_deducted_at !== null) {
                $this->restoreStockForOrder($order, $user);
            }

            $order->status = $newStatus;
            $order->version++;
            $order->save();

            OrderStatusHistory::create([
                'organization_id' => $order->organization_id,
                'order_id' => $order->id,
                'user_id' => $user->id,
                'previous_status' => $oldStatus,
                'new_status' => $newStatus,
                'remarks' => $remarks ? trim($remarks) : null,
            ]);

            $this->activityLogService->log(
                $order,
                'status_changed',
                "Order {$order->order_number} status changed from {$oldStatus} to {$newStatus}.",
                array_filter([
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'remarks' => $remarks ? trim($remarks) : null,
                ], fn ($value) => $value !== null),
                $user
            );

            DB::afterCommit(function () use ($order, $oldStatus, $newStatus, $user, $remarks, $lowStockProducts) {
                event(new OrderStatusChanged($order, $oldStatus, $newStatus, $user, $remarks));

                foreach ($lowStockProducts as $product) {
                    event(new LowStockDetected($product, (int) $product->stock_quantity));
                }
            });

            return $this->getOrderDetails($order->fresh());
        });
    }

    public function assignOrder(
        User $user,
        Order $order,
        int $assignedTo,
        int $version
    ): Order {
        if (!$user->hasAnyRole(['Admin', 'Manager'])) {
            throw new DomainRuleException(
                'You are not authorized to assign orders.',
                403
            );
        }

        return DB::transaction(function () use ($user, $order, $assignedTo, $version) {
            $order = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $order->version !== $version) {
                throw new DomainRuleException(
                    'Order has been modified. Please refresh and try again.',
                    409
                );
            }

            if (in_array($order->status, ['completed', 'cancelled'], true)) {
                throw new DomainRuleException(
                    'Cannot assign a completed or cancelled order.',
                    422
                );
            }

            $employee = $this->resolveActiveEmployee($assignedTo, $user->organization_id);
            $previousAssigneeId = $order->assigned_to;
            $previousAssigneeName = $previousAssigneeId
                ? User::whereKey($previousAssigneeId)->value('name')
                : null;

            $order->assigned_to = $employee->id;
            $order->version++;
            $order->save();

            $this->activityLogService->log(
                $order,
                'assigned',
                "Order {$order->order_number} was assigned to {$employee->name}.",
                [
                    'previous_assigned_to' => $previousAssigneeId,
                    'previous_assigned_to_name' => $previousAssigneeName,
                    'assigned_to' => $employee->id,
                    'assigned_to_name' => $employee->name,
                ],
                $user
            );

            DB::afterCommit(fn () => event(new OrderAssigned($order, $employee, $user)));

            return $this->getOrderDetails($order->fresh());
        });
    }

    public function deleteOrder(User $user, Order $order): void
    {
        if (!in_array($order->status, ['draft', 'cancelled'], true)) {
            throw new DomainRuleException(
                'Only draft or cancelled orders can be deleted.',
                422
            );
        }

        DB::transaction(function () use ($user, $order) {
            $this->activityLogService->log(
                $order,
                'deleted',
                "Order {$order->order_number} was deleted.",
                ['order_number' => $order->order_number],
                $user
            );

            $order->delete();
        });
    }

    public function addNote(User $user, Order $order, string $noteText): OrderNote
    {
        return DB::transaction(function () use ($user, $order, $noteText) {
            $note = OrderNote::create([
                'organization_id' => $order->organization_id,
                'order_id' => $order->id,
                'user_id' => $user->id,
                'note' => trim($noteText),
            ]);

            $this->activityLogService->log(
                $order,
                'note_added',
                "{$user->name} added a note to order {$order->order_number}.",
                ['note_id' => $note->id],
                $user
            );

            return $note->load('user:id,name');
        });
    }

    /**
     * @return array{0: float, 1: array<int, array<string, mixed>>}
     */
    private function buildOrderItems(array $items): array
    {
        $subtotal = 0.0;
        $orderItems = [];

        foreach ($items as $item) {
            $product = Product::whereKey($item['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $quantity = (int) $item['quantity'];
            $unitPrice = (float) $product->price;
            $lineTotal = round($unitPrice * $quantity, 2);
            $subtotal = round($subtotal + $lineTotal, 2);

            $orderItems[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_sku' => $product->sku,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
            ];
        }

        return [$subtotal, $orderItems];
    }

    private function resolveActiveEmployee(int $employeeId, int $organizationId): User
    {
        $employee = User::where('id', $employeeId)
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where('is_platform_admin', false)
            ->first();

        if (!$employee) {
            throw new DomainRuleException(
                'Invalid employee or employee is inactive.',
                422
            );
        }

        return $employee;
    }

    /**
     * @return array<int, Product> Products that crossed into low-stock territory.
     */
    private function deductStockForOrder(Order $order, User $actor): array
    {
        $products = [];

        foreach ($order->items as $item) {
            $product = Product::whereKey($item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($product->status !== 'active') {
                throw new DomainRuleException("Product {$product->name} is inactive.", 422);
            }

            if ($product->stock_quantity < $item->quantity) {
                throw new DomainRuleException("Insufficient stock for product {$product->name}.", 409);
            }

            $products[] = [
                'product' => $product,
                'item' => $item,
            ];
        }

        $lowStockProducts = [];

        foreach ($products as $entry) {
            $product = $entry['product'];
            $item = $entry['item'];

            $previousQuantity = (int) $product->stock_quantity;
            $newQuantity = $previousQuantity - (int) $item->quantity;

            $product->stock_quantity = $newQuantity;
            $product->save();

            InventoryTransaction::create([
                'organization_id' => $order->organization_id,
                'product_id' => $product->id,
                'user_id' => $actor->id,
                'type' => 'subtraction',
                'quantity' => $item->quantity,
                'previous_quantity' => $previousQuantity,
                'new_quantity' => $newQuantity,
                'reason' => 'Stock deducted for order ' . $order->order_number,
            ]);

            if ($newQuantity <= self::LOW_STOCK_THRESHOLD) {
                $lowStockProducts[] = $product;
            }
        }

        return $lowStockProducts;
    }

    private function restoreStockForOrder(Order $order, User $actor): void
    {
        foreach ($order->items as $item) {
            $product = Product::withTrashed()
                ->whereKey($item->product_id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousQuantity = (int) $product->stock_quantity;
            $newQuantity = $previousQuantity + (int) $item->quantity;

            $product->stock_quantity = $newQuantity;
            $product->save();

            InventoryTransaction::create([
                'organization_id' => $order->organization_id,
                'product_id' => $product->id,
                'user_id' => $actor->id,
                'type' => 'addition',
                'quantity' => $item->quantity,
                'previous_quantity' => $previousQuantity,
                'new_quantity' => $newQuantity,
                'reason' => 'Stock restored for cancelled order ' . $order->order_number,
            ]);
        }
    }
}
