<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\Homeowner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RestoreUserAccount
{
    public function handle(User $user, User $actor): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $locked = User::withTrashed()->lockForUpdate()->findOrFail($user->id);
            $actor = User::query()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('restore', $locked);
            if (! $locked->trashed()) {
                throw ValidationException::withMessages(['record' => __('This account has already been restored.')]);
            }

            $locked->restore();
            if ($locked->account_status === 'Active') {
                $locked->account_status = 'Inactive';
                $locked->save();
            }

            if ($homeowner = Homeowner::withTrashed()->where('user_id', $locked->id)->first()) {
                if ($homeowner->status !== 'Delinquent') {
                    $homeowner->status = 'Inactive';
                    $homeowner->save();
                }
            }

            DB::table((string) config('session.table', 'sessions'))->where('user_id', $locked->id)->delete();

            return $locked->refresh();
        });
    }
}
