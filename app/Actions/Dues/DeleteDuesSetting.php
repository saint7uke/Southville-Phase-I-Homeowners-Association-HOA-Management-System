<?php

declare(strict_types=1);

namespace App\Actions\Dues;

use App\Models\BulkBillingRun;
use App\Models\DuesSetting;
use App\Models\User;
use App\Services\DuesSchedulePeriods;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DeleteDuesSetting
{
    /** @return 'deleted'|'protected'|'missing' */
    public function handle(DuesSetting $setting, User $actor): string
    {
        if (! $actor->hasRole('hoa_admin')) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($setting, $actor): string {
            // Use the same lock order as schedule editing and billing generation.
            app(DuesSchedulePeriods::class)->lockNames([$setting->normalized_name]);
            $locked = DuesSetting::query()->lockForUpdate()->find($setting->getKey());
            if ($locked === null) {
                return 'missing';
            }
            if ($locked->normalized_name !== $setting->normalized_name) {
                throw new \RuntimeException('The dues schedule changed; reload before deleting.');
            }
            if ($locked->payments()->withTrashed()->exists() || $locked->obligations()->exists()
                || BulkBillingRun::where('dues_setting_id', $locked->id)->exists()) {
                return 'protected';
            }
            Gate::forUser($actor)->authorize('delete', $locked);
            if (! $locked->delete()) {
                throw new \RuntimeException('The dues schedule could not be deleted.');
            }

            return 'deleted';
        });
    }
}
