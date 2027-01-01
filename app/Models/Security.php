<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Security extends Model
{
    protected $guarded = ['id'];

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }
}
