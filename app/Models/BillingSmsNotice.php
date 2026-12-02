<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BillingSmsNotice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['snapshot', 'fingerprint'];

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'selected' => 'boolean'];
    }
}
