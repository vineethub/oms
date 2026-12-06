<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use Illuminate\Notifications\Notification;

class OrderStatusChangedNotification extends Notification
{

    public function __construct(
        public readonly Order $order,
        public readonly string $previousStatus,
        public readonly string $newStatus,
        public readonly User $actor
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_status_changed',
            'title' => 'Order Status Updated',
            'message' => "Order {$this->order->order_number} moved from {$this->previousStatus} to {$this->newStatus} by {$this->actor->name}.",
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
        ];
    }
}
