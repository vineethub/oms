<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\User;
use Illuminate\Notifications\Notification;

class OrderAssignedNotification extends Notification
{

    public function __construct(
        public readonly Order $order,
        public readonly User $actor
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_assigned',
            'title' => 'New Order Assigned',
            'message' => "Order {$this->order->order_number} has been assigned to you by {$this->actor->name}.",
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
        ];
    }
}
