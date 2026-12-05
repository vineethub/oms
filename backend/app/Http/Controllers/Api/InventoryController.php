<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\InventoryTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function adjustStock(Request $request, Product $product)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['addition', 'subtraction'])],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return DB::transaction(function () use ($request, $product, $validated) {

            // Lock the product row to prevent concurrent stock updates.
            $product = Product::whereKey($product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $previousQuantity = $product->stock_quantity;

            if ($validated['type'] === 'addition') {
                $newQuantity = $previousQuantity + $validated['quantity'];
            } else {
                if ($validated['quantity'] > $previousQuantity) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Insufficient stock available.',
                    ], 409);
                }

                $newQuantity = $previousQuantity - $validated['quantity'];
            }

            $product->stock_quantity = $newQuantity;
            $product->save();

            $transaction = InventoryTransaction::create([
                'organization_id' => $request->user()->organization_id,
                'product_id' => $product->id,
                'user_id' => $request->user()->id,
                'type' => $validated['type'],
                'quantity' => $validated['quantity'],
                'previous_quantity' => $previousQuantity,
                'new_quantity' => $newQuantity,
                'reason' => $validated['reason'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Stock adjusted successfully.',
                'data' => [
                    'product' => $product,
                    'transaction' => $transaction,
                ],
            ]);
        });
    }

    public function history(Request $request, Product $product)
    {
        $transactions = InventoryTransaction::with('user:id,name')
            ->where('organization_id', $request->user()->organization_id)
            ->where('product_id', $product->id)
            ->latest()
            ->paginate(10);

        return response()->json([
            'success' => true,
            'message' => 'Inventory history retrieved successfully.',
            'data' => $transactions,
        ]);
    }
}
