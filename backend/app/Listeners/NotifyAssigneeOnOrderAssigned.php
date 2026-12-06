<?php

namespace App\Listeners;

use App\Events\OrderAssigned;
use App\Notifications\OrderAssignedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class NotifyAssigneeOnOrderAssigned implements ShouldQueue
{
    use InteractsWithQueue;

    public bool $afterCommit = true;

    public function handle(OrderAssigned $event): void
    {
        if ((int) $event->assignee->id === (int) $event->actor->id) {
            return;
        }

        $event->assignee->notify(
            new OrderAssignedNotification($event->order, $event->actor)
        );
    }
}

