<?php

namespace App\Filament\Resources\ServiceRequests\Tables;

use App\Actions\Certificates\IssueCertificate;
use App\Actions\ServiceRequests\UpdateServiceRequest;
use App\Filament\Resources\Certificates\CertificateResource;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\CertificateTypeCatalog;
use App\Support\ActionFeedback;
use App\Support\AuthenticatedActor;
use App\Support\OperationalAccess;
use App\Support\StatusColor;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Throwable;

class ServiceRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('homeowner.user.full_name')
                    ->label(__('Homeowner'))
                    ->searchable(['first_name', 'middle_name', 'last_name', 'email']),
                TextColumn::make('ticket_number')
                    ->searchable(),
                TextColumn::make('request_type')
                    ->searchable(),
                TextColumn::make('subject')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('status')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))
                    ->badge()->color(fn ($state): string => StatusColor::filament($state)),
                TextColumn::make('handler.full_name')
                    ->label(__('Assigned staff'))
                    ->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('completed_at')
                    ->dateTime('M d, Y g:i A')
                    ->sortable()->toggleable(isToggledHiddenByDefault: true),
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
                SelectFilter::make('request_type')->options(fn (): array => app(CertificateTypeCatalog::class)->historicalOptions()),
                SelectFilter::make('status')->options(['Pending' => __('Pending'), 'Processing' => __('Processing'), 'Approved' => __('Approved'), 'Rejected' => __('Rejected'), 'Completed' => __('Completed')]),
                Filter::make('created_at')->schema([
                    DatePicker::make('from')->label(__('Submitted from')),
                    DatePicker::make('to')->label(__('Submitted to'))->afterOrEqual('from'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                    ->when($data['to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date))),
                TrashedFilter::make()->visible(fn (): bool => Filament::auth()->user()?->hasRole('hoa_admin') ?? false),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve'))->icon('heroicon-o-check')->button()->tooltip(__('Approve'))->color('success')->requiresConfirmation()
                    ->visible(fn (ServiceRequest $record): bool => $record->status === 'Processing' && (Filament::auth()->user()?->can('update', $record) ?? false))
                    ->action(function (ServiceRequest $record): void {
                        try {
                            app(UpdateServiceRequest::class)->handle($record, [...$record->only(['subject', 'details', 'handled_by', 'admin_remarks']), 'status' => 'Approved'], app(AuthenticatedActor::class)->user());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()
                                ->title(__('Request approval was not completed'))
                                ->body(collect($exception->errors())->flatten()->first() ?? __('Please review the request and try again.'))
                                ->send();

                            return;
                        } catch (Throwable $exception) {
                            report($exception);
                            Notification::make()->danger()
                                ->title(__('Request approval was not completed'))
                                ->body(__('The request could not be approved. Please refresh the list and try again.'))
                                ->send();

                            return;
                        }

                        ActionFeedback::success('Service Request Approved Successfully!');
                    }),
                Action::make('reject')->label(__('Reject'))->icon('heroicon-o-x-mark')->button()->tooltip(__('Reject'))->color('danger')->requiresConfirmation()
                    ->schema([Textarea::make('admin_remarks')->label(__('Rejection reason'))->required()->maxLength(3000)])
                    ->visible(fn (ServiceRequest $record): bool => in_array($record->status, ['Pending', 'Processing'], true) && (Filament::auth()->user()?->can('update', $record) ?? false))
                    ->action(fn (ServiceRequest $record, array $data) => ActionFeedback::after('Service Request Rejected Successfully!', fn () => app(UpdateServiceRequest::class)->handle($record, [...$record->only(['subject', 'details', 'handled_by']), 'admin_remarks' => $data['admin_remarks'], 'status' => 'Rejected'], app(AuthenticatedActor::class)->user()))),
                Action::make('issueCertificate')
                    ->label(fn (ServiceRequest $record): string => in_array($record->request_type, CertificateTypeCatalog::ALLOWED, true) ? __('Prepare certificate') : __('Issue certificate'))
                    ->icon('heroicon-o-document-check')
                    ->color('success')
                    ->requiresConfirmation(fn (ServiceRequest $record): bool => ! in_array($record->request_type, CertificateTypeCatalog::ALLOWED, true))
                    ->url(fn (ServiceRequest $record): ?string => in_array($record->request_type, CertificateTypeCatalog::ALLOWED, true)
                        ? CertificateResource::getUrl('create', ['request' => $record->id]) : null)
                    ->visible(fn (ServiceRequest $record): bool => ! $record->trashed() && $record->status === 'Approved'
                        && OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_requests')
                        && app(CertificateTypeCatalog::class)->isCertificateType($record->request_type))
                    ->action(function (ServiceRequest $record): void {
                        $actor = app(AuthenticatedActor::class)->user();
                        abort_unless($actor instanceof User, 403);
                        app(IssueCertificate::class)->fromApprovedRequest($record, $actor);
                        ActionFeedback::success('Certificate Issued Successfully!');
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ])->visible(fn (): bool => Filament::getCurrentPanel()?->getId() === 'admin'),
            ]);
    }
}
