<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BulkBillingItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['property_snapshot' => 'array', 'amount' => 'decimal:2', 'due_date' => 'date'];
    }
}
