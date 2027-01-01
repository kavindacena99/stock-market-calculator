<?php

namespace App\Policies;

use App\Models\Trade;
use App\Models\User;

class TradePolicy
{
    public function update(User $user, Trade $trade): bool
    {
        return $user->id == $trade->user_id && ! $trade->voided_at;
    }
}
