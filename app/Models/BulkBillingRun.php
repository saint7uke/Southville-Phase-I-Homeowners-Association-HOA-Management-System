<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BulkBillingRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['schedule_snapshot' => 'array', 'confirmed_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BulkBillingItem::class);
    }
}
