<?php

namespace App\Filament\Resources\ServiceRequests\Pages;

use App\Actions\ServiceRequests\CreateServiceRequest as CreateServiceRequestAction;
use App\Filament\Concerns\HasSpecificFeedback;
use App\Filament\Concerns\MapsDomainValidation;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Models\Homeowner;
use App\Models\User;
use App\Support\AuthenticatedActor;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateServiceRequest extends CreateRecord
{
    use HasSpecificFeedback;
    use MapsDomainValidation;

    protected static string $resource = ServiceRequestResource::class;

    protected function getRedirectUrl(): string
    {
        return Filament::getCurrentPanel()?->getId() === 'admin'
            ? ServiceRequestResource::getUrl('index')
            : parent::getRedirectUrl();
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->requiresConfirmation()
            ->modalHeading(__('Review and create service request'))
            ->modalDescription(__('Confirm the resident, request details, assignment, and attachments before creating this service request.'));
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $actor = app(AuthenticatedActor::class)->user();
        if (! $actor instanceof User) {
            throw new AuthorizationException;
        }

        $homeowner = Homeowner::withTrashed()->find($data['homeowner_id'] ?? null);
        if (! $homeowner instanceof Homeowner) {
            throw ValidationException::withMessages(['homeowner_id' => __('Select a current resident.')]);
        }

        $attachments = $data['attachments'] ?? [];
        unset($data['homeowner_id'], $data['attachments'], $data['initial_status']);

        try {
            return $this->runValidatedDomainAction(fn () => app(CreateServiceRequestAction::class)->handle($homeowner, $data, $attachments, $actor), 'data');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()
                ->danger()
                ->title(__('Service request could not be created'))
                ->body(__('Nothing was saved. Please review the form and try again.'))
                ->send();
            $this->halt(shouldRollbackDatabaseTransaction: true);
        }
    }
}
