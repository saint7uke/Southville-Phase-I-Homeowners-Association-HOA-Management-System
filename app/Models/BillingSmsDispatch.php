<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BillingSmsDispatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function notices(): HasMany
    {
        return $this->hasMany(BillingSmsNotice::class);
    }
}
