<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\IndexProductRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $query = Product::query();

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['low_stock'])) {
            $query->where('stock_quantity', '<=', 5);
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDir = strtolower($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $products = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();

        return ApiResponse::paginated(
            $products,
            ProductResource::class,
            'Products retrieved successfully.'
        );
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $product = DB::transaction(function () use ($request, $validated) {
            $product = new Product($validated);
            $product->organization_id = $request->user()->organization_id;
            if (array_key_exists('stock_quantity', $validated)) {
                $product->stock_quantity = (int) $validated['stock_quantity'];
            }
            $product->save();

            $this->activityLogService->log(
                $product,
                'product_created',
                "Product {$product->name} ({$product->sku}) was created.",
                ['sku' => $product->sku, 'price' => $product->price],
                $request->user()
            );

            return $product;
        });

        return ApiResponse::success(
            (new ProductResource($product))->resolve(),
            'Product created successfully.',
            201
        );
    }

    public function show(Product $product): JsonResponse
    {
        return ApiResponse::success(
            (new ProductResource($product))->resolve(),
            'Product retrieved successfully.'
        );
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();

        $updated = DB::transaction(function () use ($request, $product, $validated) {
            $changes = [];
            foreach ($validated as $field => $newValue) {
                $oldValue = $product->{$field};
                if ((string) $oldValue !== (string) $newValue) {
                    $changes[$field] = ['old' => $oldValue, 'new' => $newValue];
                }
            }

            $product->update($validated);

            $this->activityLogService->log(
                $product,
                'product_updated',
                "Product {$product->name} ({$product->sku}) was updated.",
                ['changes' => $changes],
                $request->user()
            );

            return $product->fresh();
        });

        return ApiResponse::success(
            (new ProductResource($updated))->resolve(),
            'Product updated successfully.'
        );
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        DB::transaction(function () use ($request, $product) {
            $this->activityLogService->log(
                $product,
                'product_deleted',
                "Product {$product->name} ({$product->sku}) was deleted.",
                ['sku' => $product->sku],
                $request->user()
            );

            $product->delete();
        });

        return ApiResponse::success(null, 'Product deleted successfully.');
    }
}
