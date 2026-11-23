<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class RbiReportSnapshot extends Model
{
    protected $fillable = ['year', 'semester', 'snapshot_at', 'report_data', 'created_by'];

    protected function casts(): array
    {
        return ['snapshot_at' => 'datetime', 'report_data' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('RBI report snapshots are immutable.'));
        self::deleting(fn () => throw new LogicException('RBI report snapshots are immutable.'));
    }
}
