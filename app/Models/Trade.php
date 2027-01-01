<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Trade extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['items' => 'array'];

    public function security(): BelongsTo
    {
        return $this->belongsTo(Security::class);
    }
}
