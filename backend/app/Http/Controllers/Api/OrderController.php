<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Models\InventoryTransaction;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use App\Models\OrderNote;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => [
                'nullable',
                'in:draft,pending,confirmed,processing,ready,completed,cancelled',
            ],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'order_date' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    
        $query = Order::with([
            'customer:id,name,email,phone',
            'creator:id,name',
            'assignee:id,name',
            'items',
        ]);
    
        // Search by order number
        if (!empty($validated['search'])) {
            $search = $validated['search'];
        
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($customerQuery) use ($search) {
                        $customerQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }
    
        // Filter by status
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
    
        // Filter by priority
        if (!empty($validated['priority'])) {
            $query->where('priority', $validated['priority']);
        }
    
        // Filter by exact order date
        if (!empty($validated['order_date'])) {
            $query->whereDate('order_date', $validated['order_date']);
        }
    
        $orders = $query
            ->latest()
            ->paginate($validated['per_page'] ?? 10)
            ->withQueryString();
    
        return response()->json([
            'success' => true,
            'message' => 'Orders retrieved successfully.',
            'data' => $orders,
        ]);
    }
    public function store(Request $request, ActivityLogService $activityLogService)
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'order_date' => ['required', 'date'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'discount' => ['sometimes', 'numeric', 'min:0'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $organizationId = $request->user()->organization_id;

        // Verify customer belongs to the authenticated organization.
        $customer = Customer::findOrFail($validated['customer_id']);

        if ((int) $customer->organization_id !== (int) $organizationId) {
            abort(404);
        }

        return DB::transaction(function () use (
            $request,
            $validated,
            $organizationId,
            $customer,
            $activityLogService
        ) {
            $subtotal = 0;
            $orderItems = [];

            foreach ($validated['items'] as $item) {
                $product = Product::whereKey($item['product_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $quantity = $item['quantity'];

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

            $discount = $validated['discount'] ?? 0;

            if ($discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount' => ['Discount cannot exceed the subtotal.'],
                ]);
            }

            $taxRate = 10;
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2);

            $total = round($subtotal - $discount + $tax, 2);  

            $order = new Order();

            $order->organization_id = $organizationId;
            $order->customer_id = $customer->id;
            $order->created_by = $request->user()->id;
            $order->order_date = $validated['order_date'];
            $order->status = 'pending';
            $order->priority = $validated['priority'] ?? 'normal';
            $order->subtotal = $subtotal;
            $order->discount = $discount;
            $order->tax_rate = $taxRate;
            $order->tax = $tax;
            $order->total = $total;

            $order->save();

            $order->order_number = 'ORD-' . str_pad(
                $order->id,
                6,
                '0',
                STR_PAD_LEFT
            );

            $order->save();

            $order->items()->createMany($orderItems);

            $activityLogService->log(
                $order,
                'created',
                'Order ' . $order->order_number . ' was created.',
                [
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'total' => $order->total,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Order created successfully.',
                'data' => $order->load(['customer', 'items']),
            ], 201);
        });
    }

    public function show(Order $order)
    {
        return response()->json([
            'success' => true,
            'message' => 'Order retrieved successfully.',
            'data' => $order->load([
                'customer:id,name,email,phone',
                'creator:id,name',
                'assignee:id,name',
                'items',
            ]),
        ]);
    }


    public function update(Request $request, Order $order, ActivityLogService $activityLogService)
    {
        $validated = $request->validate([
            'customer_id' => ['sometimes', 'required', 'integer', 'exists:customers,id'],
            'order_date' => ['sometimes', 'required', 'date'],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'discount' => ['sometimes', 'numeric', 'min:0'],
            'version' => ['required', 'integer', 'min:1'],

            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.product_id' => ['required_with:items', 'integer', 'distinct'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
        ]);

        return DB::transaction(function () use ($request, $order, $validated, $activityLogService) {

            $order = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Check version to prevent stale updates.
            if ($order->version !== (int) $validated['version']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order has been modified. Please refresh and try again.',
                ], 409);
            }

            $editable = in_array($order->status, ['draft', 'pending']);

            // Customer, date, discount and items are editable only in draft/pending.
            $restrictedFields = ['customer_id', 'order_date', 'discount', 'items'];

            foreach ($restrictedFields as $field) {
                if (array_key_exists($field, $validated) && !$editable) {
                    return response()->json([
                        'success' => false,
                        'message' => "The {$field} field cannot be changed after order confirmation.",
                    ], 422);
                }
            }

            // Validate customer belongs to this organization.
            if (isset($validated['customer_id'])) {
                $customer = Customer::findOrFail($validated['customer_id']);
                $order->customer_id = $customer->id;
            }

            if (isset($validated['order_date'])) {
                $order->order_date = $validated['order_date'];
            }

            if (isset($validated['priority'])) {
                if (in_array($order->status, ['completed', 'cancelled'])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Priority cannot be changed for a completed or cancelled order.',
                    ], 422);
                }

                $order->priority = $validated['priority'];
            }

            if (array_key_exists('discount', $validated) || isset($validated['items'])) {

                $subtotal = 0;
                $orderItems = [];

                if (isset($validated['items'])) {
                    foreach ($validated['items'] as $item) {
                        $product = Product::whereKey($item['product_id'])
                            ->lockForUpdate()
                            ->firstOrFail();

                        $unitPrice = (float) $product->price;
                        $lineTotal = round($unitPrice * $item['quantity'], 2);
                        $subtotal = round($subtotal + $lineTotal, 2);

                        $orderItems[] = [
                            'product_id' => $product->id,
                            'product_name' => $product->name,
                            'product_sku' => $product->sku,
                            'quantity' => $item['quantity'],
                            'unit_price' => $unitPrice,
                            'line_total' => $lineTotal,
                        ];
                    }

                    $order->items()->delete();
                    $order->items()->createMany($orderItems);
                } else {
                    $subtotal = (float) $order->subtotal;
                }

                $discount = $validated['discount'] ?? (float) $order->discount;

                if ($discount > $subtotal) {
                    throw ValidationException::withMessages([
                        'discount' => ['Discount cannot exceed the subtotal.'],
                    ]);
                }

                $tax = round(($subtotal - $discount) * (float) $order->tax_rate / 100, 2);

                $order->subtotal = $subtotal;
                $order->discount = $discount;
                $order->tax = $tax;
                $order->total = round($subtotal - $discount + $tax, 2);
            }

            $order->version++;
            $order->save();

            $activityLogService->log(
                $order,
                'updated',
                'Order ' . $order->order_number . ' was updated.',
                [
                    'updated_fields' => array_keys(
                        array_intersect_key(
                            $validated,
                            array_flip([
                                'customer_id',
                                'order_date',
                                'priority',
                                'discount',
                                'items',
                            ])
                        )
                    ),
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Order updated successfully.',
                'data' => $order->fresh()->load([
                    'customer:id,name,email,phone',
                    'creator:id,name',
                    'assignee:id,name',
                    'items',
                ]),
            ]);
        });
    }


    public function updateStatus(Request $request, Order $order, ActivityLogService $activityLogService)
    {
        $validated = $request->validate([
            'status' => [
                'required',
                'in:draft,pending,confirmed,processing,ready,completed,cancelled',
            ],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        return DB::transaction(function () use ($request, $order, $validated, $activityLogService) {

            $order = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $user = $request->user();
            $newStatus = $validated['status'];

            $oldStatus = $order->status;

            // Check optimistic locking.
            if ($order->version !== (int) $validated['version']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order has been modified. Please refresh and try again.',
                ], 409);
            }

            // Allowed status transitions.
            $transitions = [
                'draft' => ['pending', 'cancelled'],
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['processing', 'cancelled'],
                'processing' => ['ready'],
                'ready' => ['completed'],
                'completed' => [],
                'cancelled' => [],
            ];

            if (!in_array($newStatus, $transitions[$order->status] ?? [])) {
                return response()->json([
                    'success' => false,
                    'message' => "Cannot change order status from {$order->status} to {$newStatus}.",
                ], 422);
            }

            // Role-based status authorization.
            $isAdminOrManager = $user->hasAnyRole(['Admin', 'Manager']);
            $isStaff = $user->hasRole('Staff') && !$isAdminOrManager;

            if ($isStaff) {

                if (!in_array($newStatus, ['processing', 'ready'])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Staff can only move assigned orders to Processing or Ready.',
                    ], 403);
                }

                if ((int) $order->assigned_to !== (int) $user->id) {
                    return response()->json([
                        'success' => false,
                        'message' => 'You can only update orders assigned to you.',
                    ], 403);
                }

            } elseif (!$isAdminOrManager) {

                return response()->json([
                    'success' => false,
                    'message' => 'You are not authorized to change order status.',
                ], 403);
            }

            $order->load('items');

            // Deduct stock when confirming an order.
            if ($newStatus === 'confirmed') {

                $products = [];

                // Lock and validate all products before changing any stock.
                foreach ($order->items as $item) {
                    $product = Product::whereKey($item->product_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($product->status !== 'active') {
                        return response()->json([
                            'success' => false,
                            'message' => "Product {$product->name} is inactive.",
                        ], 422);
                    }

                    if ($product->stock_quantity < $item->quantity) {
                        return response()->json([
                            'success' => false,
                            'message' => "Insufficient stock for product {$product->name}.",
                        ], 409);
                    }

                    $products[] = [
                        'product' => $product,
                        'item' => $item,
                    ];
                }

                // All products passed validation. Now deduct stock.
                foreach ($products as $entry) {
                    $product = $entry['product'];
                    $item = $entry['item'];

                    $previousQuantity = $product->stock_quantity;
                    $newQuantity = $previousQuantity - $item->quantity;

                    $product->stock_quantity = $newQuantity;
                    $product->save();

                    InventoryTransaction::create([
                        'organization_id' => $order->organization_id,
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                        'type' => 'subtraction',
                        'quantity' => $item->quantity,
                        'previous_quantity' => $previousQuantity,
                        'new_quantity' => $newQuantity,
                        'reason' => 'Stock deducted for order ' . $order->order_number,
                    ]);
                }

                $order->stock_deducted_at = now();
            }

            // Restore stock when cancelling an order.
            if ($newStatus === 'cancelled' && $order->stock_deducted_at !== null) {

                foreach ($order->items as $item) {
                    $product = Product::withTrashed()
                        ->whereKey($item->product_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $previousQuantity = $product->stock_quantity;
                    $newQuantity = $previousQuantity + $item->quantity;

                    $product->stock_quantity = $newQuantity;
                    $product->save();

                    InventoryTransaction::create([
                        'organization_id' => $order->organization_id,
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                        'type' => 'addition',
                        'quantity' => $item->quantity,
                        'previous_quantity' => $previousQuantity,
                        'new_quantity' => $newQuantity,
                        'reason' => 'Stock restored for cancelled order ' . $order->order_number,
                    ]);
                }
            }

            $order->status = $newStatus;
            $order->version++;
            $order->save();

            $activityLogService->log(
                $order,
                'status_changed',
                'Order ' . $order->order_number . ' status changed from ' . $oldStatus . ' to ' . $newStatus . '.',
                [
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                ]
            );

            return response()->json([
                'success' => true,
                'message' => 'Order status updated successfully.',
                'data' => $order->fresh()->load([
                    'customer:id,name,email,phone',
                    'creator:id,name',
                    'assignee:id,name',
                    'items',
                ]),
            ]);
        });
    }

    public function assign(Request $request, Order $order, ActivityLogService $activityLogService)
     {
        // Only Admin and Manager can assign orders.
        if (!$request->user()->hasAnyRole(['Admin', 'Manager'])) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to assign orders.',
            ], 403);
        }
    
        $validated = $request->validate([
            'assigned_to' => ['required', 'integer'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
    
        return DB::transaction(function () use (
            $request,
            $order,
            $validated,
            $activityLogService
        ) {
            $order = Order::whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();
    
            // Check order version.
            if ($order->version !== (int) $validated['version']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Order has been modified. Please refresh and try again.',
                ], 409);
            }
    
            // Do not assign terminal orders.
            if (in_array($order->status, ['completed', 'cancelled'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot assign a completed or cancelled order.',
                ], 422);
            }
    
            // Find an active employee from the same organization.
            $employee = \App\Models\User::where('id', $validated['assigned_to'])
                ->where('organization_id', $request->user()->organization_id)
                ->where('is_active', true)
                ->where('is_platform_admin', false)
                ->first();
    
            if (!$employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid employee or employee is inactive.',
                ], 422);
            }
    
            $order->assigned_to = $employee->id;
            $order->version++;
            $order->save();
    
            $activityLogService->log(
                $order,
                'assigned',
                'Order ' . $order->order_number . ' was assigned to ' . $employee->name . '.',
                [
                    'assigned_to' => $employee->id,
                    'assigned_to_name' => $employee->name,
                ]
            );
    
            return response()->json([
                'success' => true,
                'message' => 'Order assigned successfully.',
                'data' => $order->fresh()->load([
                    'customer:id,name,email,phone',
                    'creator:id,name',
                    'assignee:id,name',
                    'items',
                ]),
            ]);
        });
    }

    
    public function destroy(
        Order $order,
        ActivityLogService $activityLogService
    ): JsonResponse {
        if (!in_array($order->status, ['draft', 'cancelled'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Only draft or cancelled orders can be deleted.',
            ], 422);
        }

        DB::transaction(function () use ($order, $activityLogService) {
            $activityLogService->log(
                $order,
                'deleted',
                "Order {$order->order_number} was deleted."
            );

            $order->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Order deleted successfully.',
        ]);
    }

    public function notes(Request $request, Order $order)
{
    $user = $request->user();

    // Staff can only view notes for orders assigned to them.
    $isStaffOnly = $user->hasRole('Staff')
        && !$user->hasAnyRole(['Admin', 'Manager']);

    if ($isStaffOnly && (int) $order->assigned_to !== (int) $user->id) {
        abort(404);
    }

    $notes = OrderNote::with('user:id,name')
        ->where('order_id', $order->id)
        ->latest()
        ->paginate(20);

    return response()->json([
        'success' => true,
        'message' => 'Order notes retrieved successfully.',
        'data' => $notes,
    ]);
}

    public function addNote(
        Request $request,
        Order $order,
        ActivityLogService $activityLogService
    ) {
        $user = $request->user();

        // Staff can only add notes to orders assigned to them.
        $isStaffOnly = $user->hasRole('Staff')
            && !$user->hasAnyRole(['Admin', 'Manager']);

        if ($isStaffOnly && (int) $order->assigned_to !== (int) $user->id) {
            abort(404);
        }

        $validated = $request->validate([
            'note' => ['required', 'string', 'min:1', 'max:5000'],
        ]);

        return DB::transaction(function () use (
            $order,
            $user,
            $validated,
            $activityLogService
        ) {
            $note = OrderNote::create([
                'organization_id' => $order->organization_id,
                'order_id' => $order->id,
                'user_id' => $user->id,
                'note' => trim($validated['note']),
            ]);

            $activityLogService->log(
                $order,
                'note_added',
                $user->name . ' added a note to order ' . $order->order_number . '.',
                ['note_id' => $note->id]
            );

            return response()->json([
                'success' => true,
                'message' => 'Note added successfully.',
                'data' => $note->load('user:id,name'),
            ], 201);
        });
    }



}
