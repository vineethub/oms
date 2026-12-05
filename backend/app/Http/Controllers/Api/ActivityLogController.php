<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ActivityLog;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    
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
