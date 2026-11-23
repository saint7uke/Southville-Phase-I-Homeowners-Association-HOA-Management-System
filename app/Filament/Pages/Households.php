<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Households\ManageHousehold;
use App\Actions\Households\ManageHouseholdHead;
use App\Filament\Concerns\MapsDomainValidation;
use App\Filament\Schemas\HouseholdHeadReview;
use App\Models\Homeowner;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\RbiReportSnapshot;
use App\Services\RbiPopulationReport;
use App\Support\ActionFeedback;
use App\Support\AuthenticatedActor;
use App\Support\CurrentPropertyAddress;
use App\Support\OperationalAccess;
use App\Support\PropertyAddress;
use App\Support\PropertyIdentity;
use App\Support\PropertyPhase;
use App\Support\StatusColor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Livewire\Attributes\Url;

final class Households extends Page implements HasTable
{
    use InteractsWithTable;
    use MapsDomainValidation;

    public int $rbiYear;

    public int $rbiSemester = 1;

    public ?array $rbiPreview = null;

    #[Url(as: 'tab', except: 'households', history: true)]
    public string $activeTab = 'households';

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->rbiYear = now()->year;
        $this->activeTab = in_array($this->activeTab, ['households', 'residents', 'report'], true) ? $this->activeTab : 'households';
    }

    public function updatedActiveTab(): void
    {
        if ($this->activeTab !== 'report') {
            $this->resetTable();
        }
    }

    public function previewRbiReport(): void
    {
        OperationalAccess::authorize(app(AuthenticatedActor::class)->user(), 'manage_homeowners');
        $this->activeTab = 'report';
        $this->rbiPreview = app(RbiPopulationReport::class)->preview($this->rbiYear, $this->rbiSemester, now());
    }

    public function saveRbiReport(): void
    {
        OperationalAccess::authorize(app(AuthenticatedActor::class)->user(), 'manage_homeowners');
        $this->activeTab = 'report';
        $snapshot = app(RbiPopulationReport::class)->snapshot($this->rbiYear, $this->rbiSemester, app(AuthenticatedActor::class)->user());
        $this->rbiPreview = $snapshot->report_data;
        Notification::make()->success()->title(__('RBI Form C snapshot saved.'))->send();
    }

    public function rbiSnapshots()
    {
        abort_unless(self::canAccess(), 403);

        return RbiReportSnapshot::query()->with('creator')->latest('snapshot_at')->limit(10)->get();
    }

    protected string $view = 'filament.pages.households';

    protected static ?string $navigationLabel = 'Households & RBI Forms';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static string|\UnitEnum|null $navigationGroup = 'Community';

    public static function canAccess(): bool
    {
        return OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_homeowners');
    }

    public function table(Table $table): Table
    {
        abort_unless(self::canAccess(), 403);

        if ($this->activeTab === 'residents') {
            return $this->residentTable($table);
        }

        return $table->query(Household::query()->with(['rosterReviewer', 'familyCountReviewer'])->withCount(['members' => fn ($q) => $q->whereNull('ended_at')]))
            ->columns([
                TextColumn::make('identifier')->label(__('Household reference'))->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('full_address')->label(__('Property'))->state(fn (Household $record) => CurrentPropertyAddress::concise($record))->searchable(['block', 'lot'])->wrap(),
                TextColumn::make('members_count')->label(__('Current members')), TextColumn::make('roster_review')->label(__('Form A roster'))->state(fn (Household $record): string => $record->roster_reviewed_at ? __('Roster reviewed') : __('Review required'))->description(fn (Household $record): ?string => $record->roster_reviewed_at ? ($record->rosterReviewer?->full_name.' · '.$record->roster_reviewed_at->format('M j, Y g:i A')) : null)->badge()->color(fn (string $state): string => StatusColor::filament($state)),
                TextColumn::make('family_count_review')->label(__('Family count review'))->state(fn (Household $record): string => $record->family_count_reviewed_at ? __('Reviewed') : __('Review required'))->description(fn (Household $record): ?string => $record->family_count_reviewed_at ? ($record->familyCountReviewer?->full_name.' · '.$record->family_count_reviewed_at->format('M j, Y g:i A')) : null)->badge()->color(fn (string $state): string => StatusColor::filament($state)),
                TextColumn::make('needs_review')->label(__('Review'))->state(fn (Household $record): string => __($record->needs_review || app(ManageHouseholdHead::class)->status($record)['warning'] ? 'Review required' : 'Confirmed'))->badge()->color(fn (Household $record): string => StatusColor::filament($record->needs_review || app(ManageHouseholdHead::class)->status($record)['warning'] ? 'Review required' : 'Confirmed')),
                TextColumn::make('current_head')->label(__('Household head'))->state(fn (Household $record): string => app(ManageHouseholdHead::class)->status($record)['head_name'] ?? __('Not assigned'))->wrap()
                    ->description(fn (Household $record): ?string => app(ManageHouseholdHead::class)->status($record)['warning']),
            ])->filters([TrashedFilter::make()->visible(fn (): bool => app(AuthenticatedActor::class)->user()?->hasRole('hoa_admin') ?? false)])
            ->recordActions([
                Action::make('editHousehold')->label(__('Edit household'))->icon('heroicon-o-pencil-square')->button()->tooltip(__('Edit household'))->modalWidth('2xl')->fillForm(fn (Household $record): array => [...$record->getAttributes(), ...HouseholdHeadReview::data($record), 'review_head' => false])->schema($this->householdFields())
                    ->visible(fn (Household $record): bool => ! $record->trashed())
                    ->action(function (Household $record, array $data): void {
                        $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->save($record->id, $data, app(AuthenticatedActor::class)->user()));
                        Notification::make()->success()->title(__(($data['review_head'] ?? false) ? 'Household Head and Relationships Confirmed Successfully!' : 'Household Information Updated Successfully!'))->send();
                    }),
                ActionGroup::make([
                    Action::make('reviewRoster')->label(__('Confirm current household roster'))->icon('heroicon-o-clipboard-document-check')->requiresConfirmation()
                        ->modalDescription(__('Confirm that the household roster lists everyone currently living in this household.'))
                        ->visible(fn (Household $record): bool => ! $record->trashed())
                        ->action(function (Household $record): void {
                            app(ManageHousehold::class)->confirmHouseholdRoster($record->id, app(AuthenticatedActor::class)->user());
                            Notification::make()->success()->title(__('Household roster review recorded.'))->send();
                        }),
                    Action::make('clearHouseholdHead')->label(__('Clear Household Head'))->requiresConfirmation()
                        ->modalDescription(__('Current Head labels will become Other. Historical memberships will stay unchanged and the household will require HOA review.'))
                        ->visible(fn (Household $record): bool => ! $record->trashed() && ($record->head_member_id !== null || $record->members()->whereNull('ended_at')->where('relationship', 'Head')->exists()))
                        ->fillForm(fn (Household $record): array => ['head_revision' => app(ManageHouseholdHead::class)->revision($record)])
                        ->schema([Hidden::make('head_revision')])
                        ->action(function (Household $record, array $data): void {
                            $this->runValidatedDomainAction(fn () => app(ManageHouseholdHead::class)->clear($record->id, $data['head_revision'] ?? '', app(AuthenticatedActor::class)->user()));
                            ActionFeedback::success('Household Head Cleared Successfully!');
                        }),
                    Action::make('members')->label(__('View / manage members'))->url(fn (Household $record): string => HouseholdMembers::getUrl(['household' => $record->id])),
                    Action::make('pdf')->label(__('Household summary PDF'))
                        ->url(fn (Household $record): string => Filament::getCurrentPanel()?->getId() === 'admin'
                            ? route('admin.households.export', ['household' => $record, 'format' => 'pdf']) : route('households.pdf', $record))
                        ->openUrlInNewTab()->visible(fn (Household $record): bool => ! $record->trashed()),
                    Action::make('formA')->label(__('RBI Form A PDF'))->icon('heroicon-o-document-arrow-down')->url(fn (Household $record): string => route('rbi.form-a.pdf', $record))
                        ->openUrlInNewTab()->visible(fn (Household $record): bool => ! $record->trashed()),
                    Action::make('excel')->label(__('Provisional RBI Excel'))
                        ->url(fn (Household $record): string => route('admin.households.export', ['household' => $record, 'format' => 'xlsx']))
                        ->visible(fn (Household $record): bool => ! $record->trashed() && Filament::getCurrentPanel()?->getId() === 'admin'
                            && OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_homeowners', true)),
                    Action::make('archive')->label(__('Archive'))->color('danger')->requiresConfirmation()->visible(fn (Household $record): bool => ! $record->trashed() && app(AuthenticatedActor::class)->user()?->hasRole('hoa_admin'))
                        ->action(fn (Household $record) => ActionFeedback::after('Household Archived Successfully!', fn () => $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->archive('household', $record->id, false, app(AuthenticatedActor::class)->user())))),
                ])->label(__('More actions'))->tooltip(__('More actions'))->icon('heroicon-o-ellipsis-horizontal')->iconButton()->extraAttributes(['data-hoa-record-action' => 'true']),
            ]);
    }

    private function residentTable(Table $table): Table
    {
        return $table->query(HouseholdMember::query()
            ->with(['household', 'currentHomeowner.user'])
            ->whereNull('ended_at')
            ->whereHas('household', fn ($query) => $query->whereNull('deleted_at'))
            ->whereDoesntHave('currentHomeowner', fn ($query) => $query->onlyTrashed()))
            ->columns([
                TextColumn::make('full_name')->label(__('Resident'))->state(fn (HouseholdMember $record): string => $record->currentHomeowner?->user?->full_name ?? $record->full_name)
                    ->searchable(query: fn ($query, string $search) => $query->where(fn ($names) => $names->where('household_members.full_name', 'like', "%{$search}%")
                        ->orWhereHas('currentHomeowner.user', function ($profile) use ($search): void {
                            foreach (preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                                $profile->where(fn ($parts) => $parts->where('first_name', 'like', "%{$part}%")
                                    ->orWhere('middle_name', 'like', "%{$part}%")->orWhere('last_name', 'like', "%{$part}%"));
                            }
                        })))->sortable()->wrap(),
                TextColumn::make('household.full_address')->label(__('Household / property'))->state(fn (HouseholdMember $record): string => CurrentPropertyAddress::concise($record->household))
                    ->searchable(query: fn ($query, string $search) => $query->whereHas('household', fn ($households) => $households
                        ->where(fn ($address) => $address->where('block', 'like', "%{$search}%")->orWhere('lot', 'like', "%{$search}%"))))->wrap(),
                TextColumn::make('relationship')->label(__('Relationship'))->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state))->sortable(),
                TextColumn::make('current_age')->label(__('Age'))->state(function (HouseholdMember $record): ?int {
                    $profile = $record->currentHomeowner?->user;
                    $birthDate = $profile && $profile->hasVerifiedEmail() && ! $profile->trashed() ? $profile->date_of_birth : ($record->current_homeowner_id ? null : $record->date_of_birth);

                    return $birthDate?->age;
                })->sortable(query: fn ($query, string $direction) => $query->orderBy('date_of_birth', $direction)),
                TextColumn::make('sex')->label(__('Sex'))->state(function (HouseholdMember $record): ?string {
                    $profile = $record->currentHomeowner?->user;

                    return $profile && $profile->hasVerifiedEmail() && ! $profile->trashed() ? $profile->sex : ($record->current_homeowner_id ? null : $record->sex);
                })->formatStateUsing(fn ($state) => $state === null ? __('Not recorded') : __((string) $state))->sortable(),
                TextColumn::make('rbi_completion')->label(__('Form B review'))->state(function (HouseholdMember $record): string {
                    $review = app(RbiPopulationReport::class)->reviewedFieldDispositions($record);

                    return $record->rbi_reviewed_at && collect(RbiPopulationReport::REVIEW_FIELDS)->every(fn (string $field): bool => in_array($review[$field] ?? null, RbiPopulationReport::REVIEW_DISPOSITIONS, true))
                        ? __('Details reviewed') : __('Review required');
                })->badge()->color(fn (string $state): string => StatusColor::filament($state)),
            ])
            ->recordActions([
                Action::make('reviewFormB')->label(__('Review Form B'))->icon('heroicon-o-identification')->button()->tooltip(__('Review Form B'))
                    ->url(fn (HouseholdMember $record): string => HouseholdMembers::getUrl(['household' => $record->household_id, 'member' => $record->id])),
                Action::make('exportFormB')->label(__('RBI Form B PDF'))->icon('heroicon-o-document-arrow-down')->tooltip(__('RBI Form B PDF'))
                    ->url(fn (HouseholdMember $record): string => route('admin.rbi.form-b.pdf', $record))->openUrlInNewTab()
                    ->visible(fn (): bool => OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_homeowners', true)),
            ]);
    }

    private function householdFields(): array
    {
        return [
            Select::make('phase_suffix')->label(__('Phase'))->options(fn ($record): array => PropertyPhase::options() + ($record && filled($record->phase_suffix) ? [$record->phase_suffix => $record->phase_suffix] : []))->required(fn ($record): bool => $record === null)->disabled(fn ($record): bool => $record !== null),
            TextInput::make('block')->required()->maxLength(20), TextInput::make('lot')->required()->maxLength(20), Hidden::make('phase')->default(PropertyAddress::DEFAULT_PHASE),
            TextInput::make('contact_number')->label(__('Household contact number'))->maxLength(20), TextInput::make('occupancy')->maxLength(255),
            TextInput::make('family_count')->label(__('Number of families'))->numeric()->minValue(0)->maxValue(999)
                ->helperText(__('Enter only after checking the number of families. Saving records who reviewed this count.')),
            Select::make('registered_homeowner_id')->label(__('Registered Owner / Co-owner'))->options(fn ($record): array => $record ? PropertyIdentity::scope(Homeowner::query()->with('user'), $record)->whereIn('ownership_type', ['Owner', 'Co-owner'])->get()->mapWithKeys(fn ($h) => [$h->id => $h->user->full_name])->all() : []),
            Toggle::make('review_head')->label(__('Review household head and all relationships'))->live()->default(false)->visible(fn ($record): bool => $record !== null),
            Group::make()->visible(fn ($record): bool => $record !== null)->schema(fn ($record): array => $record
                ? HouseholdHeadReview::fields(fn (): Household => $record, fn (Get $get): bool => (bool) $get('review_head')) : []),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('createHousehold')->label(__('Add household'))->schema($this->householdFields())->action(function (array $data): void {
            $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->save(null, $data, app(AuthenticatedActor::class)->user()));
            Notification::make()->success()->title(__('Household Created Successfully!'))->send();
        })];
    }
}
