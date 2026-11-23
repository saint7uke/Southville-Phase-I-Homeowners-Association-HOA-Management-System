<?php

declare(strict_types=1);

namespace App\Filament\Homeowner\Resources\Complaints;

use App\Filament\Homeowner\Resources\Complaints\Pages\CreateComplaint;
use App\Filament\Homeowner\Resources\Complaints\Pages\ListComplaints;
use App\Filament\Homeowner\Resources\Complaints\Pages\ViewComplaint;
use App\Models\Complaint;
use App\Support\StatusColor;
use App\Validation\CaseAttachmentRules;
use App\Validation\ComplaintSubmissionValidator;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class ComplaintResource extends Resource
{
    protected static ?string $model = Complaint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $navigationLabel = 'My Complaints';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\UnitEnum|null $navigationGroup = 'Requests & Concerns';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('subject')->required()->maxLength(fn (?Complaint $record): int => max(255, mb_strlen((string) $record?->subject)))->visible(fn (string $operation) => $operation === 'view'),
            Select::make('category')->options(array_combine(ComplaintSubmissionValidator::CATEGORIES, ComplaintSubmissionValidator::CATEGORIES))->required()->live()->afterStateUpdated(fn (Set $set) => $set('category_other', null)),
            TextInput::make('category_other')->label(__('Please Specify'))->maxLength(160)
                ->visible(fn (Get $get): bool => $get('category') === 'Others')
                ->required(fn (Get $get, string $operation): bool => $get('category') === 'Others' && $operation !== 'view')
                ->dehydrateStateUsing(fn ($state) => is_string($state) ? trim($state) : $state),
            Select::make('priority')->options(array_combine(ComplaintSubmissionValidator::PRIORITIES, ComplaintSubmissionValidator::PRIORITIES))->default('Medium')->visible(fn (string $operation) => $operation === 'view'),
            Textarea::make('description')->required()->minLength(20)->maxLength(fn (?Complaint $record): int => max(255, mb_strlen((string) $record?->description)))->columnSpanFull(),
            FileUpload::make('attachments')->label(__('Supporting attachments'))->multiple()->maxFiles(3)->storeFiles(false)->acceptedFileTypes(CaseAttachmentRules::MIME_TYPES)->maxSize(5120)->columnSpanFull(),
            Placeholder::make('status_summary')->label(__('Current status'))->content(fn (?Complaint $record): string => $record?->status ?? '-')->visible(fn (string $operation): bool => $operation === 'view'),
            Placeholder::make('handler_summary')->label(__('Handled by'))->content(fn (?Complaint $record): string => $record?->handler?->full_name ?? 'Not yet assigned')->visible(fn (string $operation): bool => $operation === 'view'),
            Placeholder::make('timeline_summary')->label(__('Status timeline'))->content(fn (?Complaint $record): string => $record === null ? '-' : 'Submitted '.$record->created_at->format('M d, Y g:i A').' · Last updated '.$record->updated_at->format('M d, Y g:i A').($record->resolved_at ? ' · Closed '.$record->resolved_at->format('M d, Y g:i A') : ''))->visible(fn (string $operation): bool => $operation === 'view')->columnSpanFull(),
            Placeholder::make('resolution_summary')->label(__('Resolution notes'))->content(fn (?Complaint $record): string => $record?->admin_remarks ?: 'No resolution notes yet.')->visible(fn (string $operation): bool => $operation === 'view')->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('ticket_number')->label(__('Ticket'))->searchable(),
            TextColumn::make('subject')->searchable()->wrap(),
            TextColumn::make('category')->badge()->color(fn ($state): string => StatusColor::categoryFilament($state)),
            TextColumn::make('priority')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))->badge()->color(fn ($state): string => StatusColor::priorityFilament($state)),
            TextColumn::make('status')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))->badge()->color(fn ($state): string => StatusColor::filament($state)),
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('updated_at')->label(__('Last updated'))->dateTime()->sortable(),
        ])->defaultSort('created_at', 'desc')->recordActions([])->recordUrl(null);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('homeowner', fn (Builder $query): Builder => $query->where('user_id', Filament::auth()->id()));
    }

    public static function getPages(): array
    {
        return ['index' => ListComplaints::route('/'), 'create' => CreateComplaint::route('/create'), 'view' => ViewComplaint::route('/{record}')];
    }
}
