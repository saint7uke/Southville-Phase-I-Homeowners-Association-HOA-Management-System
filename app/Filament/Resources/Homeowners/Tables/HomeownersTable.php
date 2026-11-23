<?php

declare(strict_types=1);

namespace App\Filament\Resources\Homeowners\Tables;

use App\Actions\Users\ChangeAccountStatus;
use App\Enums\UserAccountStatus;
use App\Models\Homeowner;
use App\Support\ActionFeedback;
use App\Support\CurrentPropertyAddress;
use App\Support\StatusColor;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class HomeownersTable
{
    public static function configure(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'landlord.user']))->columns([
            TextColumn::make('user.full_name')->label(__('Resident'))->searchable(['first_name', 'last_name'])->sortable(['last_name']),
            TextColumn::make('full_address')->label(__('Property address'))->state(fn (Homeowner $record) => CurrentPropertyAddress::concise($record))->searchable(['block', 'lot'])->wrap(),
            TextColumn::make('user.email')->label(__('Email'))->searchable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('ownership_type')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))->badge(),
            TextColumn::make('landlord_display')
                ->label(__('Landlord / relationship'))
                ->state(fn (Homeowner $record): string => match (true) {
                    $record->ownership_type !== 'Tenant' => 'Not applicable',
                    $record->landlord_homeowner_id === null => 'Needs landlord review',
                    default => $record->landlord?->user?->full_name ?? 'Linked homeowner unavailable',
                })
                ->badge()
                ->color(fn (string $state): string => $state === 'Needs landlord review' ? 'warning' : ($state === 'Not applicable' ? 'gray' : 'success'))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))->badge()->color(fn ($state): string => StatusColor::filament($state)),
            TextColumn::make('residency_date')->date()->sortable()->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('user.contact_number')->label(__('Contact')),
        ])->defaultSort('created_at', 'desc')->filters([
            SelectFilter::make('status')->options(['Active' => __('Active'), 'Inactive' => __('Inactive'), 'Delinquent' => __('Delinquent')]),
            SelectFilter::make('ownership_type')->options(['Owner' => __('Owner'), 'Tenant' => __('Tenant'), 'Co-owner' => __('Co-owner')]),
            SelectFilter::make('landlord_relationship')
                ->label(__('Landlord relationship'))
                ->options(['linked' => 'Linked', 'needs_review' => 'Needs landlord review'])
                ->query(fn (Builder $query, array $data): Builder => $query
                    ->when(($data['value'] ?? null) === 'linked', fn (Builder $query): Builder => $query->where('ownership_type', 'Tenant')->whereNotNull('landlord_homeowner_id'))
                    ->when(($data['value'] ?? null) === 'needs_review', fn (Builder $query): Builder => $query->where('ownership_type', 'Tenant')->whereNull('landlord_homeowner_id'))),
            Filter::make('residency_date')->schema([
                DatePicker::make('from')->label(__('Move-in from')),
                DatePicker::make('to')->label(__('Move-in to'))->afterOrEqual('from'),
            ])->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('residency_date', '>=', $date))
                ->when($data['to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('residency_date', '<=', $date))),
            TrashedFilter::make()->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'),
        ])->recordActions([
            EditAction::make()->button()->tooltip(__('Edit')),
            Action::make('approve')
                ->label(__('Approve Registration'))
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->requiresConfirmation()
                ->visible(fn (Homeowner $record): bool => Filament::getCurrentPanel()?->getId() === 'admin' && $record->user?->account_status === 'Pending')
                ->action(function (Homeowner $record) {
                    app(ChangeAccountStatus::class)->handle($record->user, UserAccountStatus::Active, Filament::auth()->user());
                    ActionFeedback::success('Homeowner Approved Successfully!');
                }),
            Action::make('viewDocument')
                ->label(__('View Document'))
                ->icon('heroicon-o-document')
                ->url(fn (Homeowner $record): string => route('homeowners.verification-document', $record))
                ->openUrlInNewTab()
                ->visible(fn (Homeowner $record): bool => ! empty($record->verification_document_path)),
            Action::make('deactivate')
                ->label(__('Deactivate'))
                ->requiresConfirmation()
                ->color('warning')
                ->visible(fn (Homeowner $record): bool => Filament::getCurrentPanel()?->getId() === 'admin' && $record->user?->account_status === UserAccountStatus::Active->value)
                ->action(function (Homeowner $record) {
                    app(ChangeAccountStatus::class)->handle($record->user, UserAccountStatus::Inactive, Filament::auth()->user());
                    ActionFeedback::success('Homeowner Deactivated Successfully!');
                }),
            Action::make('activate')
                ->label(__('Activate'))
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Homeowner $record): bool => Filament::getCurrentPanel()?->getId() === 'admin'
                    && ! $record->trashed()
                    && $record->user?->account_status === UserAccountStatus::Inactive->value)
                ->action(function (Homeowner $record): void {
                    app(ChangeAccountStatus::class)->handle($record->user, UserAccountStatus::Active, Filament::auth()->user());
                    ActionFeedback::success('Homeowner Activated Successfully!');
                }),
            DeleteAction::make()->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'),
        ])->toolbarActions([
            BulkActionGroup::make([
                BulkAction::make('deactivateSelected')
                    ->label(__('Deactivate selected'))
                    ->requiresConfirmation()
                    ->color('warning')
                    ->action(function (Collection $records): void {
                        $actor = Filament::auth()->user();
                        $changed = 0;
                        foreach ($records->load('user') as $record) {
                            Gate::forUser($actor)->authorize('update', $record);
                            if ($record->user->account_status === UserAccountStatus::Active->value) {
                                app(ChangeAccountStatus::class)->handle($record->user, UserAccountStatus::Inactive, $actor);
                                $changed++;
                            }
                        }
                        Notification::make()->status($changed > 0 ? 'success' : 'info')->title(__($changed > 0 ? 'Homeowner Accounts Deactivated Successfully!' : 'No Homeowner Accounts Required Deactivation'))
                            ->body(__(':count accounts deactivated.', ['count' => $changed]))->send();
                    }),
                DeleteBulkAction::make(),
            ])->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'),
        ]);
    }
}
