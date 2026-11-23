<?php

namespace App\Filament\Resources\Complaints\Tables;

use App\Filament\Resources\Complaints\Actions\ReopenComplaintAction;
use App\Models\Complaint;
use App\Support\StatusColor;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Filament as FilamentFacade;
use Illuminate\Support\Facades\Gate;

class ComplaintsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('homeowner.user.full_name')
                    ->label(__('Homeowner'))
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('ticket_number')
                    ->searchable(),
                TextColumn::make('subject')
                    ->searchable(),
                TextColumn::make('category')
                    ->badge()
                    ->color(fn ($state): string => StatusColor::categoryFilament($state)),
                TextColumn::make('priority')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))
                    ->badge()
                    ->color(fn ($state): string => StatusColor::priorityFilament($state)),
                TextColumn::make('status')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))
                    ->badge()->color(fn ($state): string => StatusColor::filament($state)),
                TextColumn::make('handler.full_name')
                    ->label(__('Assigned staff'))
                    ->sortable(),
                TextColumn::make('resolved_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->options(['Noise' => __('Noise'), 'Property Damage' => __('Property Damage'), 'Neighbor Dispute' => __('Neighbor Dispute'), 'Common Area' => __('Common Area'), 'Security' => __('Security'), 'Others' => __('Others')]),
                SelectFilter::make('priority')->options(['Low' => __('Low'), 'Medium' => __('Medium'), 'High' => __('High'), 'Urgent' => __('Urgent')]),
                SelectFilter::make('status')->options(['Pending' => __('Pending'), 'Under Review' => __('Under Review'), 'Resolved' => __('Resolved'), 'Rejected' => __('Rejected'), 'Closed' => __('Closed'), 'Dismissed' => __('Dismissed')]),
                Filter::make('created_at')->schema([
                    DatePicker::make('from')->label(__('Submitted from')),
                    DatePicker::make('to')->label(__('Submitted to'))->afterOrEqual('from'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                    ->when($data['to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date))),
                TrashedFilter::make()->visible(fn (): bool => Filament::auth()->user()?->hasRole('hoa_admin') ?? false),
            ])
            ->recordActions([
                EditAction::make(),
                ReopenComplaintAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('archiveSelected')->label(__('Archive selected'))->color('danger')->requiresConfirmation()
                        ->modalDescription(__('Only complaints that are still Pending or Under Review can be archived. Other selected records will be reported as failed.'))
                        ->action(function (Collection $records): void {
                            $actor = FilamentFacade::auth()->user();
                            abort_unless($actor !== null, 403);
                            $archived = 0;
                            $failed = 0;
                            foreach ($records as $record) {
                                try {
                                    DB::transaction(function () use ($record, $actor): void {
                                        $complaint = Complaint::query()->lockForUpdate()->findOrFail($record->id);
                                        Gate::forUser($actor)->authorize('delete', $complaint);
                                        $complaint->delete();
                                    });
                                    $archived++;
                                } catch (\Throwable $exception) {
                                    report($exception);
                                    $failed++;
                                }
                            }
                            Notification::make()->status($archived > 0 && $failed === 0 ? 'success' : ($archived > 0 ? 'warning' : 'danger'))
                                ->title(__('Complaint archive results'))
                                ->body(__(':archived archived; :failed could not be archived. Finalized or unauthorized complaints are left unchanged.', compact('archived', 'failed')))->send();
                        }),
                ])->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'),
            ]);
    }
}
