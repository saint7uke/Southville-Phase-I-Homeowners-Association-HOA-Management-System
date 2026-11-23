<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Dues\PrepareMonthlyAssessment;
use App\Models\DuesSetting;
use App\Models\Homeowner;
use App\Services\AnnualDuesSummary;
use App\Support\AuthenticatedActor;
use App\Support\CurrentPropertyAddress;
use App\Support\OperationalAccess;
use App\Support\StatusColor;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class AnnualDues extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.annual-dues';

    protected static ?string $navigationLabel = 'Annual Dues';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    public ?int $homeownerId = null;

    public int $year;

    public static function canAccess(): bool
    {
        return OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_payments');
    }

    public function mount(): void
    {
        $this->year = now('Asia/Manila')->year;
    }

    public function updatingTableSearch(): void
    {
        $this->homeownerId = null;
    }

    public function table(Table $table): Table
    {
        abort_unless(static::canAccess(), 403);

        $query = Homeowner::query()
            ->with('user')
            ->whereHas('user', fn (Builder $query): Builder => $query->whereNull('users.deleted_at'));

        if ($this instanceof \App\Filament\Homeowner\Pages\AnnualDues) {
            $query->whereRaw('1 = 0');
        }

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('user.full_name')
                    ->label(__('Resident'))
                    ->searchable(['first_name', 'middle_name', 'last_name', 'email'])
                    ->sortable(['last_name']),
                TextColumn::make('full_address')
                    ->label(__('Property address'))
                    ->state(fn (Homeowner $record): string => CurrentPropertyAddress::concise($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($search): void {
                        $query->where('block', 'like', "%{$search}%")
                            ->orWhere('lot', 'like', "%{$search}%");
                    }))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderBy('block', $direction)
                        ->orderBy('lot', $direction)),
                TextColumn::make('status')
                    ->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))
                    ->badge()
                    ->color(fn ($state): string => StatusColor::filament($state))
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('viewDues')
                    ->label(__('View dues'))
                    ->tooltip(__('View dues'))
                    ->icon('heroicon-o-eye')
                    ->iconButton()
                    ->modalHeading(fn (Homeowner $record): string => __('Annual dues details for :name', ['name' => $record->user->full_name]))
                    ->modalWidth('5xl')
                    ->modalContent(fn (Homeowner $record) => view('filament.pages.annual-dues-modal', [
                        'summary' => app(AnnualDuesSummary::class)->forResident($record, $this->year),
                        'year' => $this->year,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close')),
            ]);
    }

    protected function resident(): ?Homeowner
    {
        abort_unless(static::canAccess(), 403);

        return $this->homeownerId ? Homeowner::findOrFail($this->homeownerId) : null;
    }

    protected function getViewData(): array
    {
        $this->validate(['year' => ['required', 'integer', 'between:1900,'.now('Asia/Manila')->year]]);
        $resident = $this->resident();
        $isHomeownerPage = $this instanceof \App\Filament\Homeowner\Pages\AnnualDues;

        return [
            'showHomeownerLookup' => ! $isHomeownerPage,
            'selectedHomeowner' => $isHomeownerPage ? null : $resident,
            'summary' => $resident ? app(AnnualDuesSummary::class)->forResident($resident, $this->year) : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('prepareBillingMonth')->label(new HtmlString('<span data-i18n="Prepare billing month">'.e(__('Prepare billing month')).'</span>'))->schema([
            Select::make('homeowner_id')->label(__('Homeowner'))
                ->getSearchResultsUsing(fn (string $search): array => Homeowner::query()->with('user')
                    ->whereHas('user', fn ($query) => $query->whereNull('users.deleted_at')->where(function ($query) use ($search): void {
                        $query->where('first_name', 'like', "%{$search}%")
                            ->orWhere('middle_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    }))->limit(50)->get()->mapWithKeys(fn ($owner) => [$owner->id => $owner->user->full_name.' · '.$owner->full_address])->all())
                ->getOptionLabelUsing(fn ($value): ?string => ($owner = Homeowner::with('user')->find($value)) ? $owner->user->full_name.' · '.$owner->full_address : null)
                ->searchable()->required(),
            Select::make('dues_setting_id')->label(__('Monthly dues schedule'))->options(fn () => DuesSetting::where('frequency', 'Monthly')->where('is_active', true)->pluck('name', 'id'))->required(),
            Select::make('billing_year')->label(__('Year'))->options(array_combine(range(now('Asia/Manila')->year - 10, now('Asia/Manila')->year), range(now('Asia/Manila')->year - 10, now('Asia/Manila')->year)))->default(now('Asia/Manila')->year)->required(),
            Select::make('billing_month')->label(__('Billing month'))->options(collect(range(1, 12))->mapWithKeys(fn ($month) => [$month => __(date('F', mktime(0, 0, 0, $month, 1)))])->all())->required(),
        ])->action(function (array $data): void {
            abort_unless(static::canAccess(), 403);
            $record = app(PrepareMonthlyAssessment::class)->handle($data, app(AuthenticatedActor::class)->user());
            $this->homeownerId = (int) $data['homeowner_id'];
            $this->year = (int) $data['billing_year'];
            Notification::make()->info()->title(__('Billing Month Available for Payment'))->body(__('Select this billing month when recording the payment.'))->send();
        })];
    }
}
