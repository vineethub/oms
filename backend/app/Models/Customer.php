<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Scopes\OrganizationScope;


class Customer extends Model
{
    protected $fillable = [
        'name',
        'email',
        'phone',
        'address',
        'status',
    ];
    protected static function booted(): void
    {
        static::addGlobalScope(new OrganizationScope());
    }
    
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

}
