<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:day,week,month'],
        ]);

        $period = $validated['period'] ?? 'month';

        $orderStats = Order::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalCustomers = Customer::count();
        $totalProducts = Product::count();
        $lowStockProducts = Product::where('stock_quantity', '<=', 5)->count();

        $completedOrders = (int) ($orderStats['completed'] ?? 0);
        $totalRevenue = (float) Order::where('status', 'completed')->sum('total');
        $averageOrderValue = $completedOrders > 0
            ? round($totalRevenue / $completedOrders, 2)
            : 0.0;

        $recentOrders = Order::with('customer:id,name')
            ->latest('created_at')
            ->limit(5)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'number' => $order->order_number,
                'customer' => $order->customer?->name ?? 'Unknown Customer',
                'date' => $order->order_date?->format('d M Y'),
                'amount' => (float) $order->total,
                'status' => ucfirst($order->status),
            ]);

        $revenueTrend = $this->buildRevenueTrend($period);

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
                    'completed' => $completedOrders,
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
                    'total' => $totalRevenue,
                    'average_order_value' => $averageOrderValue,
                ],
                'revenue_trend' => [
                    'period' => $period,
                    'points' => $revenueTrend,
                ],
                'recent_orders' => $recentOrders,
            ],
        ]);
    }

    /**
     * Aggregate completed order revenue across day/week/month windows in a
     * database-agnostic manner (compatible with MySQL 8 and SQLite).
     *
     * @return array<int, array{label: string, revenue: float, orders: int}>
     */
    private function buildRevenueTrend(string $period): array
    {
        $now = Carbon::now();

        $startDate = match ($period) {
            'day' => $now->copy()->subDays(13)->startOfDay(),
            'week' => $now->copy()->subWeeks(7)->startOfWeek(),
            default => $now->copy()->subMonths(5)->startOfMonth(),
        };

        $dailyRows = Order::query()
            ->where('status', 'completed')
            ->whereDate('order_date', '>=', $startDate->toDateString())
            ->select(
                DB::raw('DATE(order_date) as day'),
                DB::raw('SUM(total) as revenue'),
                DB::raw('COUNT(*) as orders')
            )
            ->groupBy(DB::raw('DATE(order_date)'))
            ->get();

        $buckets = [];

        if ($period === 'day') {
            for ($i = 13; $i >= 0; $i--) {
                $date = $now->copy()->subDays($i);
                $key = $date->toDateString();
                $buckets[$key] = [
                    'label' => $date->format('d M'),
                    'revenue' => 0.0,
                    'orders' => 0,
                ];
            }

            foreach ($dailyRows as $row) {
                $key = Carbon::parse($row->day)->toDateString();
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (float) $row->revenue;
                    $buckets[$key]['orders'] += (int) $row->orders;
                }
            }
        } elseif ($period === 'week') {
            for ($i = 7; $i >= 0; $i--) {
                $weekStart = $now->copy()->subWeeks($i)->startOfWeek();
                $key = $weekStart->format('o-W');
                $buckets[$key] = [
                    'label' => 'Wk ' . $weekStart->format('d M'),
                    'revenue' => 0.0,
                    'orders' => 0,
                ];
            }

            foreach ($dailyRows as $row) {
                $key = Carbon::parse($row->day)->startOfWeek()->format('o-W');
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (float) $row->revenue;
                    $buckets[$key]['orders'] += (int) $row->orders;
                }
            }
        } else {
            for ($i = 5; $i >= 0; $i--) {
                $month = $now->copy()->subMonths($i)->startOfMonth();
                $key = $month->format('Y-m');
                $buckets[$key] = [
                    'label' => $month->format('M Y'),
                    'revenue' => 0.0,
                    'orders' => 0,
                ];
            }

            foreach ($dailyRows as $row) {
                $key = Carbon::parse($row->day)->format('Y-m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['revenue'] += (float) $row->revenue;
                    $buckets[$key]['orders'] += (int) $row->orders;
                }
            }
        }

        return array_values(array_map(fn (array $bucket) => [
            'label' => $bucket['label'],
            'revenue' => round($bucket['revenue'], 2),
            'orders' => $bucket['orders'],
        ], $buckets));
    }
}
