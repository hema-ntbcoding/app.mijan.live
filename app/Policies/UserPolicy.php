<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->role === 'admin' && $actor->hasPermission('manage_users');
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, User $target): bool
    {
        if (! $this->viewAny($actor)) {
            return false;
        }

        return $actor->role === 'admin' && $target->role === 'trader';
    }

    public function delete(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        return $this->update($actor, $target);
    }

    public function impersonate(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        return $actor->role === 'admin'
            && $actor->hasPermission('can_impersonate')
            && $target->role === 'trader';
    }
}
