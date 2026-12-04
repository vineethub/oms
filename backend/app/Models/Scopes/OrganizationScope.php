<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class OrganizationScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     */
    public function apply(Builder $builder, Model $model): void
    {

        $user = Auth::user();

        // No authenticated user: return no tenant records.
        if (!$user) {
            $builder->whereRaw('1 = 0');
            return;
        }

        // Platform admins cannot access tenant data
        // through normal organization queries.
        if ($user->is_platform_admin || !$user->organization_id) {
            $builder->whereRaw('1 = 0');
            return;
        }

        $builder->where(
            $model->qualifyColumn('organization_id'),
            $user->organization_id
        );
    }
}
