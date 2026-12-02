<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Actions\Dues\DeleteDuesSetting;
use App\Models\BulkBillingRun;
use App\Models\DuesSetting;
use App\Models\User;
use App\Support\AuthenticatedActor;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

final class DuesSettingDeleteActions
{
    public static function single(?string $redirect = null): Action
    {
        return self::configure(Action::make('delete'))
            ->action(function (DuesSetting $record, $livewire) use ($redirect): void {
                if (self::process(collect([$record])) === 1 && $redirect !== null) {
                    $livewire->redirect($redirect);
                }
            });
    }

    public static function bulk(): BulkAction
    {
        return self::configure(BulkAction::make('delete'))
            ->deselectRecordsAfterCompletion()
            ->action(fn (Collection $records): int => self::process($records));
    }

    private static function configure(Action $action): Action
    {
        return $action->label(__('Delete'))->icon('heroicon-o-trash')->color('danger')
            ->authorize(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'
                && (Filament::auth()->user()?->hasRole('hoa_admin') ?? false))
            ->requiresConfirmation()
            ->modalDescription(__('Only unused dues settings can be deleted. Settings with payments or billing obligations are kept. Use Close schedule to stop future billing.'))
            ->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'
                && (Filament::auth()->user()?->hasRole('hoa_admin') ?? false));
    }

    private static function process(Collection $records): int
    {
        $actor = app(AuthenticatedActor::class)->user();
        abort_unless($actor instanceof User && $actor->hasRole('hoa_admin'), 403);
        $counts = ['deleted' => 0, 'protected' => 0, 'missing' => 0, 'unauthorized' => 0, 'failed' => 0];
        foreach ($records as $record) {
            try {
                $counts[app(DeleteDuesSetting::class)->handle($record, $actor)]++;
            } catch (AuthorizationException) {
                $counts['unauthorized']++;
            } catch (\Throwable $exception) {
                report($exception);
                $counts['failed']++;
            }
        }
        $allDeleted = $records->isNotEmpty() && $counts['deleted'] === $records->count();
        $body = __('Deleted: :deleted. Protected: :protected. Already unavailable: :missing. Unauthorized: :unauthorized. Failed: :failed.', $counts);
        if ($counts['protected'] > 0) {
            $body .= "\n".__('Settings with payments or billing obligations cannot be deleted. Use Close schedule to stop future billing and preserve history.');
            if (BulkBillingRun::whereIn('dues_setting_id', $records->pluck('id'))->exists()) {
                $body .= "\n".__('Settings referenced by saved billing previews or runs are retained for audit history.');
            }
        }
        if ($counts['failed'] > 0) {
            $body .= "\n".__('Some settings could not be deleted. Reload the list and try again. Contact the administrator if the problem continues.');
        }
        Notification::make()->status($allDeleted ? 'success' : ($counts['deleted'] > 0 ? 'warning' : 'danger'))
            ->title(__('Dues settings deletion results'))->body($body)->send();

        return $counts['deleted'];
    }
}
