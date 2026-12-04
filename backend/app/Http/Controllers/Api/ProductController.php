<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Display all products belonging to the authenticated organization.
     */
    public function index()
    {
        $products = Product::latest()->paginate(10);

        return response()->json([
            'success' => true,
            'message' => 'Products retrieved successfully.',
            'data' => $products,
        ]);
    }

    /**
     * Create a new product.
     */
    public function store(Request $request)
    {
        $organizationId = $request->user()->organization_id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],

            'sku' => [
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'sku')
                    ->where(fn ($query) => $query->where(
                        'organization_id',
                        $organizationId
                    )),
            ],

            'description' => ['nullable', 'string'],

            'price' => ['required', 'numeric', 'min:0'],

            'status' => [
                'sometimes',
                Rule::in(['active', 'inactive']),
            ],
        ]);

        $product = new Product($validated);

        $product->organization_id = $organizationId;

        $product->save();

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully.',
            'data' => $product,
        ], 201);
    }
    public function show(Product $product)
    {
        return response()->json([
            'success' => true,
            'message' => 'Product retrieved successfully.',
            'data' => $product,
        ]);
    }

    
    public function update(Request $request, Product $product)
    {
        $organizationId = $request->user()->organization_id;

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],

            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('products', 'sku')
                    ->where(fn ($query) => $query->where(
                        'organization_id',
                        $organizationId
                    ))
                    ->ignore($product->id),
            ],

            'description' => ['nullable', 'string'],

            'price' => ['sometimes', 'required', 'numeric', 'min:0'],

            'status' => [
                'sometimes',
                Rule::in(['active', 'inactive']),
            ],
        ]);

        $product->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully.',
            'data' => $product->fresh(),
        ]);
    }
    
    public function destroy(Product $product)
    {
        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully.',
        ]);
    }
}
