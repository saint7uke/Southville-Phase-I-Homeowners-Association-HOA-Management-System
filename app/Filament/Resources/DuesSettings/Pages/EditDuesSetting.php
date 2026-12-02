<?php

namespace App\Filament\Resources\DuesSettings\Pages;

use App\Actions\Dues\SaveDuesSetting;
use App\Filament\Actions\DuesSettingDeleteActions;
use App\Filament\Concerns\HasIconOnlyRecordActions;
use App\Filament\Concerns\HasSpecificFeedback;
use App\Filament\Resources\DuesSettings\DuesSettingResource;
use App\Models\User;
use App\Support\AuthenticatedActor;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class EditDuesSetting extends EditRecord
{
    use HasIconOnlyRecordActions;
    use HasSpecificFeedback;

    protected static string $resource = DuesSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DuesSettingDeleteActions::single(DuesSettingResource::getUrl('index')),
        ];
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $actor = app(AuthenticatedActor::class)->user();
        if (! $actor instanceof User) {
            throw new AuthorizationException;
        }

        return app(SaveDuesSetting::class)->update($record, $data, $actor);
    }
}
