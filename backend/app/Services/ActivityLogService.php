<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogService
{
    public function log(
        Model $subject,
        string $action,
        string $description,
        array $properties = [],
        ?User $actor = null
    ): ActivityLog {
        $user = $actor ?? Auth::user();
        $organizationId = $user?->organization_id ?? ($subject->organization_id ?? null);

        return ActivityLog::create([
            'organization_id' => $organizationId,
            'user_id' => $user?->id,
            'action' => $action,
            'description' => $description,
            'properties' => $properties,
            'subject_type' => get_class($subject),
            'subject_id' => $subject->getKey(),
        ]);
    }
}
