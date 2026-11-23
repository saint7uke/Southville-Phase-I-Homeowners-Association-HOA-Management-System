<?php

declare(strict_types=1);

namespace App\Actions\Households;

use App\Models\AuditLog;
use App\Models\Homeowner;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use App\Services\RbiPopulationReport;
use App\Support\OperationalAccess;
use App\Support\PersonName;
use App\Support\PropertyAddress;
use App\Support\PropertyIdentity;
use App\Support\PropertyPhase;
use App\Validation\HomeownerProfileValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ManageHousehold
{
    public const RELATIONSHIPS = ['Head', 'Spouse', 'Partner', 'Child', 'Parent', 'Sibling', 'Relative', 'Other'];

    public const RESIDENCY = ['Resident', 'Temporarily away', 'Moved'];

    public function save(?int $id, array $data, User $actor): Household
    {
        OperationalAccess::authorize($actor, 'manage_homeowners');
        $existing = $id ? Household::query()->findOrFail($id) : null;
        if (! $existing) {
            Validator::make($data, ['house_number' => ['prohibited']])->validate();
        }
        // Never accept a replacement for a retired legacy identity field.
        $data['house_number'] = $existing?->house_number;
        $data['street'] = $existing?->street;
        $data['phase'] = $existing?->phase ?? PropertyAddress::DEFAULT_PHASE;
        if ($existing) {
            $data['phase_suffix'] = $existing->phase_suffix;
        }
        $data = [...$data, ...PropertyAddress::normalizeForStorage($data)];
        $data['house_number'] = filled($data['house_number']) ? $data['house_number'] : null;
        $data['contact_number'] = filled($data['contact_number'] ?? null) ? HomeownerProfileValidator::normalizePhone($data['contact_number']) : null;
        $validated = Validator::make($data, [
            'house_number' => ['nullable', 'string', 'max:50'], 'street' => ['nullable', 'string', 'max:100'],
            'phase_suffix' => $existing ? ['nullable', Rule::in([$existing->phase_suffix])] : PropertyPhase::rules(),
            'block' => ['required', 'string', 'max:20'], 'lot' => ['required', 'string', 'max:20'], 'phase' => ['required', 'string', 'max:50'],
            'contact_number' => ['nullable', 'regex:/^09\d{9}$/'], 'occupancy' => ['nullable', 'string', 'max:255'],
            'family_count' => ['nullable', 'integer', 'min:0', 'max:999'],
            'registered_homeowner_id' => ['nullable', 'integer'], 'head_member_id' => ['nullable', 'integer'],
        ])->validate();

        return DB::transaction(function () use ($id, $validated, $data, $actor, $existing): Household {
            // A legacy household may retain its resident's historical address_key
            // even though newly created records no longer copy the house number.
            $key = $existing ? PropertyIdentity::key($existing) : PropertyIdentity::key($validated);
            DB::table('property_address_registry')->insertOrIgnore(['address_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('property_address_registry')->where('address_key', $key)->lockForUpdate()->first();
            $record = $id ? Household::query()->lockForUpdate()->findOrFail($id) : null;
            $moved = $record && (PropertyIdentity::confirmedKey($record) !== null
                ? ! PropertyIdentity::same($record, $validated)
                : PropertyAddress::key($record->getAttributes()) !== PropertyAddress::key($validated));
            if ($moved) {
                throw ValidationException::withMessages(['block' => __('A household property identity cannot be moved. Reassign account membership instead.')]);
            }
            $identity = $record ? [...$validated, 'address_key' => $record->address_key] : $validated;
            if (PropertyIdentity::scope(Household::withTrashed(), $identity)->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['block' => __('This property already has a household record, including archived records. Open or restore it instead.')]);
            }
            if (filled($validated['registered_homeowner_id'] ?? null)) {
                $candidate = PropertyIdentity::scope(Homeowner::query(), $identity)->whereKey($validated['registered_homeowner_id'])
                    ->whereIn('ownership_type', ['Owner', 'Co-owner'])->whereHas('user', fn ($q) => $q->whereNull('users.deleted_at'))->first();
                if (! $candidate) {
                    throw ValidationException::withMessages(['registered_homeowner_id' => __('Select an Owner or Co-owner at this property.')]);
                }
            }
            $reviewHead = ($data['review_head'] ?? false) === true || ($data['review_head'] ?? false) === 1;
            if (! $reviewHead && (int) ($validated['head_member_id'] ?? $record?->head_member_id) !== (int) $record?->head_member_id) {
                throw ValidationException::withMessages(['head_member_id' => __('Use the household head review to change this assignment.')]);
            }
            if (! $reviewHead && array_key_exists('head_member_id', $validated) && $validated['head_member_id'] === null && $record?->head_member_id !== null) {
                throw ValidationException::withMessages(['head_member_id' => __('Use Clear Household Head to remove this assignment.')]);
            }
            unset($validated['head_member_id']);
            $record ??= new Household(['identifier' => (string) Str::uuid(), 'address_key' => $key]);
            $previousFamilyCount = $record->family_count;
            $validated['street'] = $record->exists ? $record->street : null;
            $validated['house_number'] = $record->exists ? $record->house_number : null;
            $record->fill($validated)->save();
            if ($previousFamilyCount !== $record->family_count) {
                AuditLog::query()->create([
                    'user_id' => $actor->id, 'panel' => $actor->hasRole('hoa_admin') ? 'admin' : 'staff',
                    'action' => 'RbiHousehold.family_count_updated', 'auditable_type' => Household::class,
                    'auditable_id' => $record->id, 'new_values' => ['family_count' => $record->family_count],
                    'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                ]);
            }
            if (array_key_exists('family_count', $validated) && $record->family_count !== null) {
                $record->forceFill(['family_count_reviewed_by' => $actor->id, 'family_count_reviewed_at' => now()])->save();
                AuditLog::query()->create([
                    'user_id' => $actor->id, 'panel' => $actor->hasRole('hoa_admin') ? 'admin' : 'staff',
                    'action' => 'RbiHousehold.family_count_reviewed', 'auditable_type' => Household::class, 'auditable_id' => $record->id,
                    'new_values' => ['family_count' => $record->family_count, 'reviewed_at' => $record->family_count_reviewed_at->toIso8601String()],
                    'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                ]);
            }
            if ($reviewHead) {
                app(ManageHouseholdHead::class)->assign($record->id, $data, $actor);
            }

            return $record->refresh();
        }, 3);
    }

    public function saveMember(int $householdId, ?int $id, array $data, User $actor): HouseholdMember
    {
        OperationalAccess::authorize($actor, 'manage_homeowners');
        $data['full_name'] = PersonName::normalize($data['full_name'] ?? null);
        $validated = Validator::make($data, [
            'full_name' => ['required', 'string', 'max:255', "regex:/^[\pL\s'.-]+$/u"],
            'relationship' => ['required', Rule::in(self::RELATIONSHIPS)], 'date_of_birth' => ['nullable', 'date', 'before:today'],
            'sex' => ['nullable', Rule::in(['Male', 'Female', 'Prefer not to say'])], 'residency_status' => ['required', Rule::in(self::RESIDENCY)],
            'household_id' => ['prohibited'], 'homeowner_id' => ['prohibited'], 'current_homeowner_id' => ['prohibited'], 'ended_at' => ['prohibited'],
        ])->validate();

        return DB::transaction(function () use ($householdId, $id, $validated): HouseholdMember {
            $household = Household::query()->lockForUpdate()->findOrFail($householdId);
            $member = $id ? $household->members()->lockForUpdate()->findOrFail($id) : new HouseholdMember(['household_id' => $household->id]);
            if ($member->current_homeowner_id && PersonName::key($validated['full_name']) !== PersonName::key($member->homeowner->user->full_name)) {
                throw ValidationException::withMessages(['full_name' => __('Update the linked account name through its profile, not the census.')]);
            }
            $isHead = $member->exists && $member->ended_at === null && $household->head_member_id === $member->id;
            $historical = $member->exists && $member->ended_at !== null;
            if (($validated['relationship'] === 'Head' && ! $isHead && ! ($historical && $member->relationship === 'Head'))
                || (($isHead || $historical) && $validated['relationship'] !== $member->relationship)) {
                throw ValidationException::withMessages(['relationship' => __('Use the household head review to change this assignment.')]);
            }
            if ($member->current_homeowner_id && $validated['residency_status'] === 'Moved') {
                throw ValidationException::withMessages(['residency_status' => __('Change the linked account address before marking its membership as moved.')]);
            }
            if ($member->homeowner_id && $member->ended_at && $validated['residency_status'] !== 'Moved') {
                throw ValidationException::withMessages(['residency_status' => __('Ended account memberships are historical. Reassign the account through its current address instead.')]);
            }
            if (! $member->homeowner_id) {
                $member->ended_at = $validated['residency_status'] === 'Moved' ? ($member->ended_at ?? now()) : null;
            }
            if ($historical && $member->ended_at === null) {
                app(ManageHouseholdHead::class)->detach($household, $member);
                if ($member->relationship === 'Head') {
                    $validated['relationship'] = 'Other';
                    $household->update(['needs_review' => true]);
                }
            }
            $member->fill($validated)->save();
            $member->forceFill(['rbi_field_review' => null, 'rbi_reviewed_by' => null, 'rbi_reviewed_at' => null])->save();
            $household->forceFill(['roster_reviewed_by' => null, 'roster_reviewed_at' => null])->save();
            if (! app(ManageHouseholdHead::class)->eligible($member)) {
                app(ManageHouseholdHead::class)->detach($household, $member);
            }

            return $member;
        });
    }

    public function archive(string $kind, int $id, bool $restore, User $actor): void
    {
        OperationalAccess::authorize($actor, 'manage_homeowners', true);
        $model = $kind === 'household' ? Household::class : ($kind === 'member' ? HouseholdMember::class : null);
        abort_unless($model, 422);
        $parentId = $kind === 'member' ? HouseholdMember::withTrashed()->findOrFail($id)->household_id : null;
        DB::transaction(function () use ($model, $id, $restore, $parentId): void {
            $parent = $parentId ? Household::withTrashed()->lockForUpdate()->findOrFail($parentId) : null;
            $record = $model::withTrashed()->lockForUpdate()->findOrFail($id);
            if ($record instanceof HouseholdMember) {
                if ($record->household_id !== $parentId) {
                    throw ValidationException::withMessages(['member' => __('Household membership changed. Reopen the head review and review all relationships again.')]);
                }
                if ($record->current_homeowner_id || ($restore && ($parent->trashed() || ($record->homeowner_id && ! PropertyIdentity::same($record->homeowner, $parent))))) {
                    throw ValidationException::withMessages(['member' => __('Resolve linked account or archived-household conflicts before this operation.')]);
                }
                if (! $restore) {
                    app(ManageHouseholdHead::class)->detach($parent, $record);
                } elseif ($record->relationship === 'Head') {
                    app(ManageHouseholdHead::class)->detach($parent, $record);
                    if ($record->ended_at === null) {
                        $record->update(['relationship' => 'Other']);
                    }
                    $parent->update(['needs_review' => true]);
                }
            } elseif (! $restore && $record->members()->whereNull('ended_at')->lockForUpdate()->get(['id'])->isNotEmpty()) {
                throw ValidationException::withMessages(['household' => __('Reassign or archive current members before archiving the household.')]);
            }
            $restore ? $record->restore() : $record->delete();
            if ($parent) {
                $parent->forceFill(['roster_reviewed_by' => null, 'roster_reviewed_at' => null])->save();
            }
        }, 3);
    }

    public function saveRbiDetails(int $memberId, array $data, User $actor): HouseholdMember
    {
        OperationalAccess::authorize($actor, 'manage_homeowners');
        foreach (['is_pwd', 'is_ofw', 'is_solo_parent', 'is_indigenous'] as $field) {
            $data[$field] = match ($data[$field] ?? 'unknown') {
                '1', 1, true => true, '0', 0, false => false, default => null
            };
        }
        $validated = Validator::make($data, [
            'birthplace' => ['nullable', 'string', 'max:255'], 'occupation' => ['nullable', 'string', 'max:255'],
            'occupation_category' => ['nullable', Rule::in(['government_employee', 'private_employee', 'self_employed_employer', 'professional', 'skilled_service_labor', 'agriculture_fishing', 'student', 'homemaker', 'retired', 'unemployed', 'not_in_labor_force', 'other'])],
            'rbi_contact_number' => ['nullable', 'regex:/^09\d{9}$/'], 'rbi_email' => ['nullable', 'email', 'max:255'],
            'citizenship' => ['nullable', Rule::in(['Filipino', 'Foreigner', 'Other'])],
            'civil_status' => ['nullable', Rule::in(['Single', 'Married', 'Widowed', 'Separated', 'Other'])],
            'education_level' => ['nullable', Rule::in(['Elementary', 'High School', 'College', 'Post Grad', 'Vocational', 'Other'])],
            'education_status' => ['nullable', Rule::in(['Graduate', 'Undergraduate'])],
            'employment_status' => ['nullable', Rule::in(['Employed', 'Unemployed', 'Not in labor force'])],
            'school_status' => ['nullable', Rule::in(['In school', 'Out of school', 'Not applicable'])],
            'is_pwd' => ['nullable', 'boolean'], 'is_ofw' => ['nullable', 'boolean'],
            'is_solo_parent' => ['nullable', 'boolean'], 'is_indigenous' => ['nullable', 'boolean'],
            'rbi_field_review' => ['required', 'array'],
            'rbi_field_review.*' => ['required', Rule::in(RbiPopulationReport::REVIEW_DISPOSITIONS)],
        ])->validate();

        $reviewedKeys = array_keys($validated['rbi_field_review']);
        $expectedKeys = RbiPopulationReport::REVIEW_FIELDS;
        sort($reviewedKeys);
        sort($expectedKeys);
        if ($reviewedKeys !== $expectedKeys) {
            throw ValidationException::withMessages(['rbi_field_review' => __('Review every Form B field before saving.')]);
        }

        return DB::transaction(function () use ($memberId, $validated, $actor): HouseholdMember {
            $member = HouseholdMember::query()->with('household')->lockForUpdate()->findOrFail($memberId);
            abort_if($member->ended_at !== null || $member->household?->trashed(), 404);
            $profile = $member->currentHomeowner?->user;
            $reviewedValues = [];
            foreach (RbiPopulationReport::REVIEW_FIELDS as $field) {
                if (($validated['rbi_field_review'][$field] ?? null) !== 'confirmed') {
                    $reviewedValues[$field] = null;

                    continue;
                }
                $value = match ($field) {
                    'name' => $member->current_homeowner_id ? ($profile?->hasVerifiedEmail() && ! $profile->trashed() ? $profile->full_name : null) : $member->full_name,
                    'date_of_birth' => $member->current_homeowner_id ? ($profile?->hasVerifiedEmail() && ! $profile->trashed() ? $profile->date_of_birth : null) : $member->date_of_birth,
                    'sex' => $member->current_homeowner_id ? ($profile?->hasVerifiedEmail() && ! $profile->trashed() ? $profile->sex : null) : $member->sex,
                    'contact' => $member->current_homeowner_id ? ($profile?->hasVerifiedEmail() && ! $profile->trashed() ? $profile->contact_number : null) : ($validated['rbi_contact_number'] ?? null),
                    'email' => $member->current_homeowner_id ? ($profile?->hasVerifiedEmail() && ! $profile->trashed() ? $profile->email : null) : ($validated['rbi_email'] ?? null),
                    'occupation_category' => $validated['occupation_category'] ?? null, 'occupation' => $validated['occupation'] ?? null,
                    'birthplace' => $validated['birthplace'] ?? null, 'citizenship' => $validated['citizenship'] ?? null, 'civil_status' => $validated['civil_status'] ?? null,
                    'education_level' => $validated['education_level'] ?? null, 'education_status' => $validated['education_status'] ?? null,
                    'employment_status' => $validated['employment_status'] ?? null, 'school_status' => $validated['school_status'] ?? null,
                    'is_pwd' => $validated['is_pwd'] ?? null, 'is_ofw' => $validated['is_ofw'] ?? null, 'is_solo_parent' => $validated['is_solo_parent'] ?? null, 'is_indigenous' => $validated['is_indigenous'] ?? null,
                    default => null,
                };
                if (blank($value) || ($field === 'sex' && $value === 'Prefer not to say')) {
                    throw ValidationException::withMessages(['rbi_field_review.'.$field => __('Choose Unknown, Declined, or Not applicable when no confirmed value is available.')]);
                }
                $reviewedValues[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
            }
            $review = $validated['rbi_field_review'];
            unset($validated['rbi_field_review']);
            $member->fill($validated)->save();
            $member->forceFill(['rbi_field_review' => $review, 'rbi_reviewed_values' => $reviewedValues, 'rbi_reviewed_by' => $actor->id, 'rbi_reviewed_at' => now()])->save();
            AuditLog::query()->create([
                'user_id' => $actor->id, 'panel' => $actor->hasRole('hoa_admin') ? 'admin' : 'staff', 'action' => 'RbiResident.updated',
                'auditable_type' => HouseholdMember::class, 'auditable_id' => $member->id,
                'new_values' => ['updated_fields' => array_keys($validated), 'review_dispositions' => array_count_values($review)], 'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            ]);

            return $member->refresh();
        }, 3);
    }

    public function confirmHouseholdRoster(int $householdId, User $actor): Household
    {
        OperationalAccess::authorize($actor, 'manage_homeowners');

        return DB::transaction(function () use ($householdId, $actor): Household {
            $household = Household::query()->lockForUpdate()->findOrFail($householdId);
            $household->members()->whereNull('ended_at')->orderBy('id')->lockForUpdate()->get(['id']);
            $household->forceFill(['roster_reviewed_by' => $actor->id, 'roster_reviewed_at' => now()])->save();
            AuditLog::query()->create([
                'user_id' => $actor->id, 'panel' => $actor->hasRole('hoa_admin') ? 'admin' : 'staff', 'action' => 'RbiHousehold.roster_reviewed',
                'auditable_type' => Household::class, 'auditable_id' => $household->id,
                'new_values' => ['roster_reviewed_at' => $household->roster_reviewed_at->toIso8601String(), 'current_member_count' => $household->members()->whereNull('ended_at')->count()],
                'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            ]);

            return $household->refresh();
        }, 3);
    }
}
