<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\IndexCustomerRequest;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\OrderResource;
use App\Models\Customer;
use App\Services\ActivityLogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    public function index(IndexCustomerRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $query = Customer::query();

        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDir = strtolower($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $customers = $query
            ->orderBy($sortBy, $sortDir)
            ->paginate($filters['per_page'] ?? 10)
            ->withQueryString();

        return ApiResponse::paginated(
            $customers,
            CustomerResource::class,
            'Customers retrieved successfully.'
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = DB::transaction(function () use ($request) {
            $customer = new Customer($request->validated());
            $customer->organization_id = $request->user()->organization_id;
            $customer->save();

            $this->activityLogService->log(
                $customer,
                'customer_created',
                "Customer {$customer->name} was created.",
                ['name' => $customer->name, 'email' => $customer->email],
                $request->user()
            );

            return $customer;
        });

        return ApiResponse::success(
            (new CustomerResource($customer))->resolve(),
            'Customer created successfully.',
            201
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        $ordersQuery = $customer->orders();

        $statusCounts = (clone $ordersQuery)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalOrderValue = (clone $ordersQuery)
            ->where('status', '!=', 'cancelled')
            ->sum('total');

        $recentOrders = (clone $ordersQuery)
            ->latest('order_date')
            ->latest('id')
            ->limit(5)
            ->get();

        $payload = array_merge((new CustomerResource($customer))->resolve(), [
            'order_summary' => [
                'total_orders' => (int) $statusCounts->sum(),
                'pending_orders' => (int) ($statusCounts['pending'] ?? 0),
                'completed_orders' => (int) ($statusCounts['completed'] ?? 0),
                'cancelled_orders' => (int) ($statusCounts['cancelled'] ?? 0),
                'total_order_value' => round((float) $totalOrderValue, 2),
            ],
            'recent_orders' => OrderResource::collection($recentOrders)->resolve(),
        ]);

        return ApiResponse::success($payload, 'Customer retrieved successfully.');
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $validated = $request->validated();

        $updated = DB::transaction(function () use ($request, $customer, $validated) {
            $changes = [];
            foreach ($validated as $field => $newValue) {
                $oldValue = $customer->{$field};
                if ($oldValue !== $newValue) {
                    $changes[$field] = ['old' => $oldValue, 'new' => $newValue];
                }
            }

            $customer->update($validated);

            $this->activityLogService->log(
                $customer,
                'customer_updated',
                "Customer {$customer->name} was updated.",
                ['changes' => $changes],
                $request->user()
            );

            return $customer->fresh();
        });

        return ApiResponse::success(
            (new CustomerResource($updated))->resolve(),
            'Customer updated successfully.'
        );
    }

    public function destroy(Request $request, Customer $customer): JsonResponse
    {
        DB::transaction(function () use ($request, $customer) {
            $this->activityLogService->log(
                $customer,
                'customer_deleted',
                "Customer {$customer->name} was deleted.",
                ['name' => $customer->name],
                $request->user()
            );

            $customer->delete();
        });

        return ApiResponse::success(null, 'Customer deleted successfully.');
    }
}
