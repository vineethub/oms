<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function store(Request $request)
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

        if ($customer->organization_id !== $organizationId) {
            abort(404);
        }

        return DB::transaction(function () use (
            $request,
            $validated,
            $organizationId,
            $customer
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

            return response()->json([
                'success' => true,
                'message' => 'Order created successfully.',
                'data' => $order->load(['customer', 'items']),
            ], 201);
        });
    }
}
