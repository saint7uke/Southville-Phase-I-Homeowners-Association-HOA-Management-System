<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Households\ManageHousehold;
use App\Actions\Households\ManageHouseholdHead;
use App\Filament\Concerns\MapsDomainValidation;
use App\Filament\Schemas\HouseholdHeadReview;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\RbiPopulationReport;
use App\Support\ActionFeedback;
use App\Support\AuthenticatedActor;
use App\Support\OperationalAccess;
use App\Support\RbiReviewLabels;
use App\Support\RecordActionIcons;
use App\Support\StatusColor;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Livewire\Attributes\Locked;

final class HouseholdMembers extends Page implements HasTable
{
    use InteractsWithTable;
    use MapsDomainValidation;

    protected string $view = 'filament.pages.household-members';

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public int $householdId;

    #[Locked]
    public ?int $focusMemberId = null;

    public static function canAccess(): bool
    {
        return OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_homeowners');
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->householdId = (int) request()->query('household');
        Household::withTrashed()->findOrFail($this->householdId);
        $requestedMember = request()->query('member');
        if (is_numeric($requestedMember)) {
            $member = HouseholdMember::query()->where('household_id', $this->householdId)->whereKey((int) $requestedMember)->whereNull('ended_at')->first();
            $this->focusMemberId = $member?->id;
        }
    }

    private function fields(): array
    {
        return [TextInput::make('full_name')->required()->maxLength(255), Select::make('relationship')->label(__('Relationship to household head'))
            ->options(function (?HouseholdMember $record): array {
                return $record && $record->relationship === 'Head' && ($record->ended_at !== null || $this->household()->head_member_id === $record->id)
                    ? ['Head' => __('Head')] : array_combine(ManageHouseholdHead::RELATIONSHIPS, array_map(__(...), ManageHouseholdHead::RELATIONSHIPS));
            })->disabled(fn (?HouseholdMember $record): bool => $record && ($record->ended_at !== null || $this->household()->head_member_id === $record->id))
            ->dehydrated(true)->default('Other')->required(),
            DatePicker::make('date_of_birth')->maxDate(today()->subDay()), Select::make('sex')->options(['Male' => __('Male'), 'Female' => __('Female'), 'Prefer not to say' => __('Prefer not to say')]),
            Select::make('residency_status')->options(array_combine(ManageHousehold::RESIDENCY, ManageHousehold::RESIDENCY))->default('Resident')->required()
                ->helperText(fn (?HouseholdMember $record): ?string => $record?->ended_at && $record->relationship === 'Head'
                    ? __('A returning former head is recorded as Other until a new household head review.') : null)];
    }

    private function rbiFields(): array
    {
        $yesNoUnknown = ['unknown' => __('Not recorded'), '1' => __('Yes'), '0' => __('No')];

        return [
            TextInput::make('birthplace')->label(__('Place of birth'))->maxLength(255),
            TextInput::make('rbi_contact_number')->label(__('Contact number'))->tel()->maxLength(11)
                ->helperText(__('For unlinked residents only; linked accounts use the verified profile contact.')),
            TextInput::make('rbi_email')->label(__('Email address'))->email()->maxLength(255)
                ->helperText(__('For unlinked residents only; linked accounts use the verified profile email.')),
            TextInput::make('occupation')->label(__('Occupation / profession'))->maxLength(255),
            Select::make('occupation_category')->label(__('Occupation category'))->options(RbiReviewLabels::occupationOptions())->placeholder(__('Not recorded')),
            Select::make('citizenship')->options(['Filipino' => __('Filipino'), 'Foreigner' => __('Foreigner'), 'Other' => __('Other')])->placeholder(__('Not recorded')),
            Select::make('civil_status')->options(['Single' => __('Single'), 'Married' => __('Married'), 'Widowed' => __('Widowed'), 'Separated' => __('Separated'), 'Other' => __('Other')])->placeholder(__('Not recorded')),
            Select::make('education_level')->label(__('Educational attainment'))->options(['Elementary' => __('Elementary'), 'High School' => __('High School'), 'College' => __('College'), 'Post Grad' => __('Post graduate'), 'Vocational' => __('Vocational'), 'Other' => __('Other')])->placeholder(__('Not recorded')),
            Select::make('education_status')->label(__('Education status'))->options(['Graduate' => __('Graduate'), 'Undergraduate' => __('Undergraduate')])->placeholder(__('Not recorded')),
            Select::make('employment_status')->label(__('Employment status'))->options(['Employed' => __('Employed'), 'Unemployed' => __('Unemployed'), 'Not in labor force' => __('Not in labor force')])->placeholder(__('Not recorded')),
            Select::make('school_status')->label(__('School status'))->options(['In school' => __('In school'), 'Out of school' => __('Out of school'), 'Not applicable' => __('Not applicable')])->placeholder(__('Not recorded')),
            Select::make('is_pwd')->label(__('Person with disability (PWD)'))->options($yesNoUnknown),
            Select::make('is_ofw')->label(__('Overseas Filipino Worker (OFW)'))->options($yesNoUnknown),
            Select::make('is_solo_parent')->label(__('Solo parent'))->options($yesNoUnknown),
            Select::make('is_indigenous')->label(__('Indigenous Peoples'))->options($yesNoUnknown),
        ];
    }

    private function rbiReviewFields(): array
    {
        $labels = [
            'name' => 'Resident name', 'date_of_birth' => 'Date of birth', 'sex' => 'Sex', 'birthplace' => 'Place of birth',
            'contact' => 'Contact number', 'email' => 'Email address', 'occupation_category' => 'Occupation category', 'occupation' => 'Specific occupation',
            'citizenship' => 'Citizenship', 'civil_status' => 'Civil status', 'education_level' => 'Educational attainment', 'education_status' => 'Education status',
            'employment_status' => 'Employment status', 'school_status' => 'School status', 'is_pwd' => 'Person with disability (PWD)',
            'is_ofw' => 'Overseas Filipino Worker (OFW)', 'is_solo_parent' => 'Solo parent', 'is_indigenous' => 'Indigenous Peoples',
        ];

        return collect($labels)->map(fn (string $label, string $field) => Select::make('rbi_field_review.'.$field)
            ->label(__('Review: :field', ['field' => __($label)]))
            ->options(['confirmed' => __('Resident confirmed'), 'unknown' => __('Unknown'), 'declined' => __('Declined'), 'not_applicable' => __('Not applicable')])
            ->placeholder(__('Not reviewed'))->required())->all();
    }

    private function verifiedProfile(?HouseholdMember $record): ?User
    {
        $user = $record?->currentHomeowner?->user;

        return $user && $user->hasVerifiedEmail() && ! $user->trashed() ? $user : null;
    }

    private function sharedRbiValue(?HouseholdMember $record, string $field): string
    {
        if (! $record) {
            return '';
        }
        if ($field === 'address') {
            return (string) ($record->household?->full_address ?? '');
        }
        $profile = $this->verifiedProfile($record);
        $linked = $record->current_homeowner_id !== null;
        if ($linked && ! $profile) {
            return __('Needs profile review');
        }

        $value = match ($field) {
            'name' => $linked ? $profile?->full_name : $record->full_name,
            'birth_date' => $linked ? $profile?->date_of_birth?->format('Y-m-d') : $record->date_of_birth?->format('Y-m-d'),
            'age' => $linked ? $profile?->age : $record->date_of_birth?->age,
            'sex' => $linked ? $profile?->sex : $record->sex,
            'contact' => $linked ? $profile?->contact_number : $record->rbi_contact_number,
            'email' => $linked ? $profile?->email : $record->rbi_email,
            default => null,
        };

        return (string) $value;
    }

    public function household(): Household
    {
        abort_unless(self::canAccess(), 403);

        return Household::withTrashed()->findOrFail($this->householdId);
    }

    public function headStatus(): array
    {
        return app(ManageHouseholdHead::class)->status($this->household());
    }

    public function table(Table $table): Table
    {
        abort_unless(self::canAccess(), 403);

        return $table->query(HouseholdMember::query()->with(['currentHomeowner.user', 'rbiReviewer'])->where('household_id', $this->householdId)
            ->when($this->focusMemberId, fn ($query) => $query->whereKey($this->focusMemberId)))->columns([
                TextColumn::make('full_name')->searchable(), TextColumn::make('relationship')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state)), TextColumn::make('residency_status')->formatStateUsing(fn ($state) => $state === null ? null : __((string) $state)),
                TextColumn::make('date_of_birth')->label(__('Date of birth'))->state(function (HouseholdMember $record): mixed {
                    $user = $record->currentHomeowner?->user;

                    return $user && $user->hasVerifiedEmail() && ! $user->trashed() ? $user->date_of_birth : ($record->current_homeowner_id ? null : $record->date_of_birth);
                })->date(),
                TextColumn::make('rbi_completion')->label(__('Form B review'))->state(function (HouseholdMember $record): string {
                    $review = app(RbiPopulationReport::class)->reviewedFieldDispositions($record);

                    return $record->rbi_reviewed_at && collect(RbiPopulationReport::REVIEW_FIELDS)->every(fn (string $field): bool => in_array($review[$field] ?? null, RbiPopulationReport::REVIEW_DISPOSITIONS, true))
                        ? __('Details reviewed') : __('Review required');
                })->badge()
                    ->description(fn (HouseholdMember $record): ?string => $record->rbi_reviewed_at ? ($record->rbiReviewer?->full_name.' · '.$record->rbi_reviewed_at->format('M j, Y g:i A')) : null)
                    ->color(fn (string $state): string => StatusColor::filament($state)),
                TextColumn::make('ended_at')->label(__('Membership ended'))->dateTime(),
            ])->filters([TrashedFilter::make()->visible(fn (): bool => app(AuthenticatedActor::class)->user()?->hasRole('hoa_admin') ?? false)])->recordActions([
                Action::make('setHouseholdHead')->label(__('Assign head'))->icon('heroicon-o-user-circle')->button()->tooltip(__('Assign head'))->modalWidth('2xl')
                    ->visible(fn (HouseholdMember $record): bool => ! $this->household()->trashed() && app(ManageHouseholdHead::class)->eligible($record))
                    ->fillForm(fn (HouseholdMember $record): array => HouseholdHeadReview::data($this->household(), $record->id))
                    ->schema(HouseholdHeadReview::fields(fn (): Household => $this->household()))
                    ->action(function (array $data): void {
                        $this->runValidatedDomainAction(fn () => app(ManageHouseholdHead::class)->assign($this->householdId, $data, app(AuthenticatedActor::class)->user()));
                        ActionFeedback::success('Household Head and Relationships Confirmed Successfully!');
                    }),
                Action::make('editMember')->label(__('Edit'))->fillForm(fn (HouseholdMember $record): array => $record->only(['full_name', 'relationship', 'date_of_birth', 'sex', 'residency_status']))->schema($this->fields())->visible(fn (HouseholdMember $record): bool => ! $record->trashed() && ! $this->household()->trashed())
                    ->action(fn (HouseholdMember $record, array $data) => ActionFeedback::after('Resident Information Updated Successfully!', fn () => $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->saveMember($this->householdId, $record->id, $data, app(AuthenticatedActor::class)->user())))),
                Action::make('editRbiDetails')->label(__('Edit RBI Form B details'))->icon('heroicon-o-identification')->button()->tooltip(__('Edit RBI Form B details'))->modalWidth('3xl')
                    ->visible(fn (HouseholdMember $record): bool => ! $record->trashed() && $record->ended_at === null && ! $this->household()->trashed())
                    ->fillForm(fn (HouseholdMember $record): array => [...$record->only(['birthplace', 'rbi_contact_number', 'rbi_email', 'occupation', 'occupation_category', 'citizenship', 'civil_status', 'education_level', 'education_status', 'employment_status', 'school_status']),
                        'rbi_field_review' => $record->rbi_field_review ?? [],
                        ...collect(['is_pwd', 'is_ofw', 'is_solo_parent', 'is_indigenous'])->mapWithKeys(fn (string $field): array => [$field => $record->{$field} === null ? 'unknown' : ($record->{$field} ? '1' : '0')])->all()])
                    ->schema([
                        Placeholder::make('shared_profile_fields')->label(__('Shared identity fields'))->content(__('Name, date of birth, sex, phone and email come from the linked verified profile. They are not duplicated or edited here.')),
                        Placeholder::make('resident_confirmation_guidance')->label(__('Resident confirmation'))->content(__('Record the resident-confirmed value or explicitly mark Unknown, Declined, or Not applicable. Form C is blocked until every applicable field has a review outcome.')),
                        Placeholder::make('rbi_name')->label(__('Resident name'))->content(fn (?HouseholdMember $record): string => $this->sharedRbiValue($record, 'name')),
                        Placeholder::make('rbi_birth_date')->label(__('Date of birth / age'))->content(function (?HouseholdMember $record): string {
                            $birthDate = $this->sharedRbiValue($record, 'birth_date');

                            return $birthDate === __('Needs profile review') ? $birthDate : trim($birthDate.' / '.$this->sharedRbiValue($record, 'age'));
                        }),
                        Placeholder::make('rbi_sex')->label(__('Sex'))->content(fn (?HouseholdMember $record): string => $this->sharedRbiValue($record, 'sex')),
                        Placeholder::make('rbi_contact')->label(__('Contact number'))->content(fn (?HouseholdMember $record): string => $this->sharedRbiValue($record, 'contact')),
                        Placeholder::make('rbi_email')->label(__('Email address'))->content(fn (?HouseholdMember $record): string => $this->sharedRbiValue($record, 'email')),
                        Placeholder::make('rbi_address')->label(__('Household address'))->content(fn (?HouseholdMember $record): string => $this->sharedRbiValue($record, 'address')),
                        ...$this->rbiFields(),
                        ...$this->rbiReviewFields(),
                    ])
                    ->action(function (HouseholdMember $record, array $data): void {
                        $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->saveRbiDetails($record->id, $data, app(AuthenticatedActor::class)->user()));
                        ActionFeedback::success('RBI resident details updated.');
                    }),
                Action::make('formB')->label(__('RBI Form B PDF'))->icon('heroicon-o-document-arrow-down')
                    ->url(fn (HouseholdMember $record): string => route('admin.rbi.form-b.pdf', $record))->openUrlInNewTab()
                    ->visible(fn (HouseholdMember $record): bool => ! $record->trashed() && $record->ended_at === null
                        && OperationalAccess::allows(app(AuthenticatedActor::class)->user(), 'manage_homeowners', true)),
                Action::make('archiveMember')->label(__('Archive'))->requiresConfirmation()->visible(fn (HouseholdMember $record): bool => ! $record->trashed() && app(AuthenticatedActor::class)->user()?->hasRole('hoa_admin'))
                    ->action(fn (HouseholdMember $record) => ActionFeedback::after('Resident Archived Successfully!', fn () => $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->archive('member', $record->id, false, app(AuthenticatedActor::class)->user())))),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('addMember')->label(__('Add resident'))->visible(fn (): bool => ! $this->household()->trashed())->schema($this->fields())->action(fn (array $data) => ActionFeedback::after('Resident Created Successfully!', fn () => $this->runValidatedDomainAction(fn () => app(ManageHousehold::class)->saveMember($this->householdId, null, $data, app(AuthenticatedActor::class)->user())))),
            RecordActionIcons::action(Action::make('clearHouseholdHead')->label(__('Clear Household Head'))->requiresConfirmation()
                ->modalDescription(__('Current Head labels will become Other. Historical memberships will stay unchanged and the household will require HOA review.'))
                ->visible(fn (): bool => ! $this->household()->trashed() && ($this->household()->head_member_id !== null || $this->household()->members()->whereNull('ended_at')->where('relationship', 'Head')->exists()))
                ->fillForm(fn (): array => ['head_revision' => app(ManageHouseholdHead::class)->revision($this->household())])->schema([Hidden::make('head_revision')])
                ->action(function (array $data): void {
                    $this->runValidatedDomainAction(fn () => app(ManageHouseholdHead::class)->clear($this->householdId, $data['head_revision'] ?? '', app(AuthenticatedActor::class)->user()));
                    ActionFeedback::success('Household Head Cleared Successfully!');
                })),
        ];
    }
}
