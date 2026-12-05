<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogService
{
    public function log(
        Model $subject,
        string $action,
        string $description,
        array $properties = []
    ): ActivityLog {
        return ActivityLog::create([
            'organization_id' => Auth::user()->organization_id,
            'user_id' => Auth::id(),
            'action' => $action,
            'description' => $description,
            'properties' => $properties,
            'subject_type' => get_class($subject),
            'subject_id' => $subject->getKey(),
        ]);
    }
}
