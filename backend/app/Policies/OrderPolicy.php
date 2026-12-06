<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view-orders');
    }

    public function view(User $user, Order $order): bool
    {
        if (!$user->can('view-orders')) {
            return false;
        }

        if ((int) $order->organization_id !== (int) $user->organization_id) {
            return false;
        }

        if ($user->isStaffOnly()) {
            return (int) $order->assigned_to === (int) $user->id;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return $user->can('create-orders');
    }

    public function update(User $user, Order $order): bool
    {
        return $user->can('update-orders')
            && (int) $order->organization_id === (int) $user->organization_id;
    }

    public function delete(User $user, Order $order): bool
    {
        return $user->can('delete-orders')
            && (int) $order->organization_id === (int) $user->organization_id;
    }

    public function assign(User $user, Order $order): bool
    {
        return $user->hasAnyRole(['Admin', 'Manager'])
            && $user->can('assign-orders')
            && (int) $order->organization_id === (int) $user->organization_id;
    }

    public function updateStatus(User $user, Order $order, ?string $newStatus = null): bool
    {
        if (!$user->can('update-order-status')) {
            return false;
        }

        if ((int) $order->organization_id !== (int) $user->organization_id) {
            return false;
        }

        if ($user->hasAnyRole(['Admin', 'Manager'])) {
            return true;
        }

        if ($user->hasRole('Staff')) {
            if ($newStatus !== null && !in_array($newStatus, ['processing', 'ready'], true)) {
                return false;
            }

            return (int) $order->assigned_to === (int) $user->id;
        }

        return false;
    }

    public function viewNotes(User $user, Order $order): bool
    {
        return $this->view($user, $order);
    }

    public function addNote(User $user, Order $order): bool
    {
        if (!$user->can('add-order-notes')) {
            return false;
        }

        if ((int) $order->organization_id !== (int) $user->organization_id) {
            return false;
        }

        if ($user->isStaffOnly()) {
            return (int) $order->assigned_to === (int) $user->id;
        }

        return true;
    }
}

