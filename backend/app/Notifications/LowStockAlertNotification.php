<?php

namespace App\Notifications;

use App\Models\Product;
use Illuminate\Notifications\Notification;

class LowStockAlertNotification extends Notification
{

    public function __construct(
        public readonly Product $product,
        public readonly int $currentStock
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'low_stock_alert',
            'title' => 'Low Stock Alert',
            'message' => "Product {$this->product->name} ({$this->product->sku}) is low on stock ({$this->currentStock} remaining).",
            'product_id' => $this->product->id,
        ];
    }
}
