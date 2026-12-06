<?php

namespace App\Listeners;

use App\Events\OrderStatusChanged;
use App\Models\User;
use App\Notifications\OrderStatusChangedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Notification;

class NotifyStakeholdersOnOrderStatusChanged implements ShouldQueue
{
    use InteractsWithQueue;

    public bool $afterCommit = true;

    public function handle(OrderStatusChanged $event): void
    {
        $order = $event->order;

        // Notify creator, assignee, and organization admins/managers (excluding the actor).
        $recipientIds = collect([
            $order->created_by,
            $order->assigned_to,
        ])->filter();

        $managers = User::query()
            ->where('organization_id', $order->organization_id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Admin', 'Manager']))
            ->pluck('id');

        $allIds = $recipientIds
            ->merge($managers)
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $event->actor->id)
            ->values();

        if ($allIds->isEmpty()) {
            return;
        }

        $recipients = User::whereIn('id', $allIds)
            ->where('is_active', true)
            ->get();

        Notification::send(
            $recipients,
            new OrderStatusChangedNotification(
                $order,
                $event->previousStatus,
                $event->newStatus,
                $event->actor
            )
        );
    }
}

