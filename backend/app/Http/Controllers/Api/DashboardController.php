<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $organizationId = $request->user()->organization_id;

        // Order statistics
        $orderStats = Order::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        // Customer statistics
        $totalCustomers = Customer::count();

        // Product statistics
        $totalProducts = Product::count();

        // Low stock products (stock quantity <= 5)
        $lowStockProducts = Product::where('stock_quantity', '<=', 5)
            ->count();

        // Revenue from completed orders only
        $totalRevenue = Order::where('status', 'completed')
            ->sum('total');

            // Recent orders
            $recentOrders = Order::with('customer:id,name')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(function ($order) {
                return [
                    'number' => $order->order_number,
                    'customer' => $order->customer?->name ?? 'Unknown Customer',
                    'date' => $order->order_date?->format('d M Y'),
                    'amount' => (float) $order->total,
                    'status' => ucfirst($order->status),
                ];
            });

        return response()->json([
            'success' => true,
            'message' => 'Dashboard statistics retrieved successfully.',
            'data' => [
                'orders' => [
                    'total' => (int) $orderStats->sum(),
                    'draft' => (int) ($orderStats['draft'] ?? 0),
                    'pending' => (int) ($orderStats['pending'] ?? 0),
                    'confirmed' => (int) ($orderStats['confirmed'] ?? 0),
                    'processing' => (int) ($orderStats['processing'] ?? 0),
                    'ready' => (int) ($orderStats['ready'] ?? 0),
                    'completed' => (int) ($orderStats['completed'] ?? 0),
                    'cancelled' => (int) ($orderStats['cancelled'] ?? 0),
                ],
                'customers' => [
                    'total' => $totalCustomers,
                ],
                'products' => [
                    'total' => $totalProducts,
                    'low_stock' => $lowStockProducts,
                ],
                'revenue' => [
                    'total' => (float) $totalRevenue,
                ],
                'recent_orders' => $recentOrders,
            ],
        ]);
    }
}
