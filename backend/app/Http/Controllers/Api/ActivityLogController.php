<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'action' => ['nullable', 'string', 'max:50'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();

        $query = ActivityLog::with('user:id,name,email')
            ->where('organization_id', $user->organization_id);

        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if (!empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (!empty($filters['from_date'])) {
            $query->whereDate('created_at', '>=', $filters['from_date']);
        }

        if (!empty($filters['to_date'])) {
            $query->whereDate('created_at', '<=', $filters['to_date']);
        }

        $activities = $query->latest()->paginate($filters['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'message' => 'Audit logs retrieved successfully.',
            'data' => $activities,
        ]);
    }

    public function orderHistory(Request $request, Order $order)
    {
        $user = $request->user();

        // Staff can only view history of orders assigned to them.
        $isStaffOnly = $user->hasRole('Staff')
            && !$user->hasAnyRole(['Admin', 'Manager']);

        if (
            $isStaffOnly &&
            (int) $order->assigned_to !== (int) $user->id
        ) {
            abort(404);
        }

        $activities = ActivityLog::with('user:id,name')
            ->where('organization_id', $user->organization_id)
            ->where('subject_type', Order::class)
            ->where('subject_id', $order->id)
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'message' => 'Order activity history retrieved successfully.',
            'data' => $activities,
        ]);
    }

}
