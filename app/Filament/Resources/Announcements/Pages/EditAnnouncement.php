<?php

namespace App\Filament\Resources\Announcements\Pages;

use App\Filament\Concerns\HasIconOnlyRecordActions;
use App\Filament\Concerns\HasSpecificFeedback;
use App\Filament\Resources\Announcements\AnnouncementResource;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditAnnouncement extends EditRecord
{
    use HasIconOnlyRecordActions;
    use HasSpecificFeedback;

    protected static string $resource = AnnouncementResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['title', 'content'] as $field) {
            if (mb_strlen((string) ($data[$field] ?? '')) > 255 && (string) $data[$field] !== (string) $this->record->{$field}) {
                throw ValidationException::withMessages(['data.'.$field => __('Changed text must be 255 characters or fewer. Shorten this field before saving.')]);
            }
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'),
        ];
    }
}
