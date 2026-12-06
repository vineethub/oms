<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\AssignOrderRequest;
use App\Http\Requests\Order\IndexOrderRequest;
use App\Http\Requests\Order\StoreOrderNoteRequest;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Requests\Order\UpdateOrderRequest;
use App\Http\Requests\Order\UpdateOrderStatusRequest;
use App\Http\Resources\OrderNoteResource;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OrderController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService
    ) {}

    public function index(IndexOrderRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Order::class);

        $orders = $this->orderService->listOrders(
            $request->user(),
            $request->validated()
        );

        return ApiResponse::paginated(
            $orders,
            OrderResource::class,
            'Orders retrieved successfully.'
        );
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        Gate::authorize('create', Order::class);

        $order = $this->orderService->createOrder(
            $request->user(),
            $request->validated()
        );

        return ApiResponse::success(
            (new OrderResource($order))->resolve(),
            'Order created successfully.',
            201
        );
    }

    public function show(Order $order): JsonResponse
    {
        Gate::authorize('view', $order);

        $order = $this->orderService->getOrderDetails($order);

        return ApiResponse::success(
            (new OrderResource($order))->resolve(),
            'Order retrieved successfully.'
        );
    }

    public function update(UpdateOrderRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('update', $order);

        $updated = $this->orderService->updateOrder(
            $request->user(),
            $order,
            $request->validated()
        );

        return ApiResponse::success(
            (new OrderResource($updated))->resolve(),
            'Order updated successfully.'
        );
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order): JsonResponse
    {
        $validated = $request->validated();

        $updated = $this->orderService->updateStatus(
            $request->user(),
            $order,
            $validated['status'],
            (int) $validated['version'],
            $validated['remarks'] ?? null
        );

        return ApiResponse::success(
            (new OrderResource($updated))->resolve(),
            'Order status updated successfully.'
        );
    }

    public function assign(AssignOrderRequest $request, Order $order): JsonResponse
    {
        $validated = $request->validated();

        $updated = $this->orderService->assignOrder(
            $request->user(),
            $order,
            (int) $validated['assigned_to'],
            (int) $validated['version']
        );

        return ApiResponse::success(
            (new OrderResource($updated))->resolve(),
            'Order assigned successfully.'
        );
    }

    public function destroy(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('delete', $order);

        $this->orderService->deleteOrder($request->user(), $order);

        return ApiResponse::success(null, 'Order deleted successfully.');
    }

    public function notes(Order $order): JsonResponse
    {
        Gate::authorize('viewNotes', $order);

        $notes = $order->notes()
            ->with('user:id,name')
            ->latest()
            ->paginate(20);

        return ApiResponse::paginated(
            $notes,
            OrderNoteResource::class,
            'Order notes retrieved successfully.'
        );
    }

    public function addNote(StoreOrderNoteRequest $request, Order $order): JsonResponse
    {
        Gate::authorize('addNote', $order);

        $note = $this->orderService->addNote(
            $request->user(),
            $order,
            $request->validated('note')
        );

        return ApiResponse::success(
            (new OrderNoteResource($note))->resolve(),
            'Note added successfully.',
            201
        );
    }
}
