<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\Product;

class ReportController extends Controller
{
    public function sales(Request $request)
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => [
                'nullable',
                'date',
                'after_or_equal:from_date',
            ],
        ]);

        $fromDate = $validated['from_date'] ?? null;
        $toDate = $validated['to_date'] ?? null;

        $orders = Order::query()
            ->where('status', 'completed')
            ->when($fromDate, fn ($query) =>
                $query->whereDate('order_date', '>=', $fromDate)
            )
            ->when($toDate, fn ($query) =>
                $query->whereDate('order_date', '<=', $toDate)
            );

        $summary = (clone $orders)
            ->selectRaw('
                COUNT(*) as total_orders,
                COALESCE(SUM(subtotal), 0) as total_subtotal,
                COALESCE(SUM(discount), 0) as total_discount,
                COALESCE(SUM(tax), 0) as total_tax,
                COALESCE(SUM(total), 0) as total_revenue
            ')
            ->first();

        $dailySales = (clone $orders)
            ->select(
                DB::raw('DATE(order_date) as date'),
                DB::raw('COUNT(*) as total_orders'),
                DB::raw('SUM(total) as revenue')
            )
            ->groupBy(DB::raw('DATE(order_date)'))
            ->orderBy('date')
            ->get();

        $totalOrders = (int) $summary->total_orders;
        $totalRevenue = (float) $summary->total_revenue;

        return response()->json([
            'success' => true,
            'message' => 'Sales report retrieved successfully.',
            'data' => [
                'filters' => [
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                ],
                'summary' => [
                    'total_orders' => $totalOrders,
                    'total_subtotal' => (float) $summary->total_subtotal,
                    'total_discount' => (float) $summary->total_discount,
                    'total_tax' => (float) $summary->total_tax,
                    'total_revenue' => $totalRevenue,
                    'average_order_value' => $totalOrders > 0
                        ? round($totalRevenue / $totalOrders, 2)
                        : 0,
                ],
                'daily_sales' => $dailySales,
            ],
        ]);
    }

    public function orders(Request $request)
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => [
                'nullable',
                'date',
                'after_or_equal:from_date',
            ],
        ]);

        $fromDate = $validated['from_date'] ?? null;
        $toDate = $validated['to_date'] ?? null;

        $orders = Order::query()
            ->when($fromDate, fn ($query) =>
                $query->whereDate('order_date', '>=', $fromDate)
            )
            ->when($toDate, fn ($query) =>
                $query->whereDate('order_date', '<=', $toDate)
            );

        $totalOrders = (clone $orders)->count();

        $ordersByStatus = (clone $orders)
        ->select('status', DB::raw('COUNT(*) as total'))
        ->groupBy('status')
        ->orderBy('status')
        ->get()
        ->map(fn ($row) => [
            'status' => $row->status,
            'total' => (int) $row->total,
        ]);

         $ordersByPriority = (clone $orders)
         ->select('priority', DB::raw('COUNT(*) as total'))
         ->groupBy('priority')
         ->orderBy('priority')
         ->get()
         ->map(fn ($row) => [
            'priority' => $row->priority,
            'total' => (int) $row->total,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Order report retrieved successfully.',
            'data' => [
                'filters' => [
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                ],
                'summary' => [
                    'total_orders' => $totalOrders,
                ],
                'orders_by_status' => $ordersByStatus,
                'orders_by_priority' => $ordersByPriority,
            ],
        ]);
    }


    public function productPerformance(Request $request)
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => [
                'nullable',
                'date',
                'after_or_equal:from_date',
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $fromDate = $validated['from_date'] ?? null;
        $toDate = $validated['to_date'] ?? null;
        $perPage = $validated['per_page'] ?? 10;

        $products = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.organization_id', $request->user()->organization_id)
            ->where('orders.status', 'completed')
            ->when($fromDate, fn ($query) =>
                $query->whereDate('orders.order_date', '>=', $fromDate)
            )
            ->when($toDate, fn ($query) =>
                $query->whereDate('orders.order_date', '<=', $toDate)
            )
            ->select(
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_sku',
                DB::raw('SUM(order_items.quantity) as total_quantity_sold'),
                DB::raw('SUM(order_items.line_total) as total_revenue'),
                DB::raw('COUNT(DISTINCT orders.id) as total_orders')
            )
            ->groupBy(
                'order_items.product_id',
                'order_items.product_name',
                'order_items.product_sku'
            )
            ->orderByDesc('total_quantity_sold')
            ->paginate($perPage);

        $products->getCollection()->transform(function ($product) {
            return [
                'product_id' => $product->product_id,
                'product_name' => $product->product_name,
                'product_sku' => $product->product_sku,
                'total_quantity_sold' => (int) $product->total_quantity_sold,
                'total_revenue' => (float) $product->total_revenue,
                'total_orders' => (int) $product->total_orders,
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Product performance report retrieved successfully.',
            'data' => [
                'filters' => [
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                ],
                'products' => $products,
            ],
        ]);
    }


    public function inventory(Request $request)
    {
        $validated = $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => [
                'nullable',
                'date',
                'after_or_equal:from_date',
            ],
            'low_stock' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $fromDate = $validated['from_date'] ?? null;
        $toDate = $validated['to_date'] ?? null;
        $lowStock = $validated['low_stock'] ?? false;
        $perPage = $validated['per_page'] ?? 10;

        // Current stock report
        $products = Product::query()
            ->when($lowStock, fn ($query) =>
                $query->where('stock_quantity', '<=', 5)
            )
            ->select([
                'id',
                'name',
                'sku',
                'stock_quantity',
                'price',
            ])
            ->orderBy('stock_quantity')
            ->paginate($perPage);

        // Historical stock movement report
        $transactions = DB::table('inventory_transactions')
            ->where(
                'organization_id',
                $request->user()->organization_id
            )
            ->when($fromDate, fn ($query) =>
                $query->whereDate('created_at', '>=', $fromDate)
            )
            ->when($toDate, fn ($query) =>
                $query->whereDate('created_at', '<=', $toDate)
            );

        $movementSummary = (clone $transactions)
            ->selectRaw("
                COUNT(*) as total_transactions,
                COALESCE(SUM(CASE WHEN type = 'addition' THEN quantity ELSE 0 END), 0) as total_additions,
                COALESCE(SUM(CASE WHEN type = 'subtraction' THEN quantity ELSE 0 END), 0) as total_subtractions
            ")
            ->first();

        $transactionsByType = (clone $transactions)
            ->select('type', DB::raw('COUNT(*) as total_transactions'), DB::raw('SUM(quantity) as total_quantity'))
            ->groupBy('type')
            ->orderBy('type')
            ->get()
            ->map(fn ($row) => [
                'type' => $row->type,
                'total_transactions' => (int) $row->total_transactions,
                'total_quantity' => (int) $row->total_quantity,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Inventory report retrieved successfully.',
            'data' => [
                'filters' => [
                    'from_date' => $fromDate,
                    'to_date' => $toDate,
                    'low_stock' => (bool) $lowStock,
                ],
                'stock_summary' => [
                    'total_products' => Product::count(),
                    'low_stock_products' => Product::where('stock_quantity', '<=', 5)->count(),
                ],
                'products' => $products,
                'movement_summary' => [
                    'total_transactions' => (int) $movementSummary->total_transactions,
                    'total_additions' => (int) $movementSummary->total_additions,
                    'total_subtractions' => (int) $movementSummary->total_subtractions,
                ],
                'transactions_by_type' => $transactionsByType,
            ],
        ]);
    }


}
