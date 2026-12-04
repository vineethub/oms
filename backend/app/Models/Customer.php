<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class Customer extends Model
{
    protected $fillable = [
        
    ];
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

}
