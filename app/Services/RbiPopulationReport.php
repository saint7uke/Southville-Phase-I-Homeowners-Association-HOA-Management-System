<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\RbiReportSnapshot;
use App\Models\User;
use App\Support\OperationalAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RbiPopulationReport
{
    private const AGE_BRACKETS = ['0-4', '5-9', '10-14', '15-19', '20-24', '25-29', '30-34', '35-39', '40-44', '45-49', '50-54', '55-59', '60-64', '65-69', '70-74', '75-79', '80+'];

    public const REVIEW_FIELDS = ['name', 'date_of_birth', 'sex', 'birthplace', 'contact', 'email', 'occupation_category', 'occupation', 'citizenship', 'civil_status', 'education_level', 'education_status', 'employment_status', 'school_status', 'is_pwd', 'is_ofw', 'is_solo_parent', 'is_indigenous'];

    public const REVIEW_DISPOSITIONS = ['confirmed', 'unknown', 'declined', 'not_applicable'];

    public function preview(int $year, int $semester, Carbon $at): array
    {
        Validator::make(compact('year', 'semester'), [
            'year' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
            'semester' => ['required', 'integer', 'in:1,2'],
        ])->validate();

        $members = HouseholdMember::query()->with(['household', 'currentHomeowner.user'])
            ->whereNull('ended_at')->whereHas('household', fn ($query) => $query->whereNull('households.deleted_at'))
            ->orderBy('household_id')->orderBy('id')->get();
        $households = Household::query()->orderBy('id')->get();
        $age = array_fill_keys([...self::AGE_BRACKETS, 'unknown'], ['male' => 0, 'female' => 0, 'unknown' => 0, 'total' => 0]);
        $sex = ['male' => 0, 'female' => 0, 'unknown' => 0];
        $civil = ['single' => 0, 'married' => 0, 'other' => 0, 'unknown' => 0];
        $citizenship = ['filipino' => 0, 'foreigner' => 0, 'other' => 0, 'unknown' => 0];
        $sectors = ['labor_force' => 0, 'unemployed' => 0, 'pwd' => 0, 'solo_parent' => 0, 'indigenous' => 0, 'out_of_school_children_6_14' => 0, 'out_of_school_youth_15_24' => 0, 'ofw' => 0];
        $civilBySex = array_fill_keys(array_keys($civil), ['male' => 0, 'female' => 0, 'unknown' => 0]);
        $citizenshipBySex = array_fill_keys(array_keys($citizenship), ['male' => 0, 'female' => 0, 'unknown' => 0]);
        $sectorsBySex = array_fill_keys(array_keys($sectors), ['male' => 0, 'female' => 0, 'unknown' => 0]);
        $occupations = [];
        $missing = ['name' => 0, 'date_of_birth' => 0, 'sex' => 0, 'birthplace' => 0, 'contact' => 0, 'occupation' => 0, 'civil_status' => 0, 'citizenship' => 0,
            'education_level' => 0, 'education_status' => 0, 'employment_status' => 0, 'school_status' => 0, 'email' => 0,
            'pwd_classification' => 0, 'ofw_classification' => 0, 'solo_parent_classification' => 0, 'indigenous_classification' => 0,
            'family_count_households' => 0, 'unreviewed_members' => 0, 'unreviewed_rosters' => 0];
        $unreviewedFields = array_fill_keys(self::REVIEW_FIELDS, 0);
        $reviewDispositions = array_fill_keys(self::REVIEW_DISPOSITIONS, 0);
        $reviewOutcomes = array_fill_keys(self::REVIEW_FIELDS, [...array_fill_keys(self::REVIEW_DISPOSITIONS, 0), 'not_reviewed' => 0]);

        foreach ($members as $member) {
            $linked = $member->current_homeowner_id !== null;
            $profile = $this->verifiedProfile($member);
            $review = $this->reviewedFieldDispositions($member);
            $birthDate = ($review['date_of_birth'] ?? null) === 'confirmed' ? ($linked ? $profile?->date_of_birth : $member->date_of_birth) : null;
            if ($birthDate && Carbon::parse($birthDate)->startOfDay()->gt($at->copy()->startOfDay())) {
                // Invalid legacy/imported dates must not create negative brackets or
                // silently count a person as an infant. Require a fresh field review.
                $birthDate = null;
                unset($review['date_of_birth']);
            }
            $isConfirmed = fn (string $field): bool => ($review[$field] ?? null) === 'confirmed';
            foreach (self::REVIEW_FIELDS as $field) {
                $disposition = $review[$field] ?? null;
                if (in_array($disposition, self::REVIEW_DISPOSITIONS, true)) {
                    $reviewDispositions[$disposition]++;
                    $reviewOutcomes[$field][$disposition]++;
                } else {
                    $reviewOutcomes[$field]['not_reviewed']++;
                }
            }
            $personSex = $isConfirmed('sex') ? ($linked ? $profile?->sex : $member->sex) : null;
            $personAge = $birthDate ? (int) Carbon::parse($birthDate)->diffInYears($at) : null;
            $sexKey = match ($personSex) {
                'Male' => 'male', 'Female' => 'female', default => 'unknown'
            };
            $sex[$sexKey]++;
            $bracket = $personAge === null ? 'unknown' : ($personAge >= 80 ? '80+' : (string) (intdiv($personAge, 5) * 5).'-'.((intdiv($personAge, 5) * 5) + 4));
            $age[$bracket][$sexKey]++;
            $age[$bracket]['total']++;

            $civilKey = ! $isConfirmed('civil_status') ? 'unknown' : match (strtolower((string) $member->civil_status)) {
                'single' => 'single', 'married' => 'married', '' => 'unknown', default => 'other'
            };
            $citizenshipKey = ! $isConfirmed('citizenship') ? 'unknown' : match (strtolower((string) $member->citizenship)) {
                'filipino' => 'filipino', 'foreigner' => 'foreigner', '' => 'unknown', default => 'other'
            };
            $civil[$civilKey]++;
            $citizenship[$citizenshipKey]++;
            $civilBySex[$civilKey][$sexKey]++;
            $citizenshipBySex[$citizenshipKey][$sexKey]++;
            if ($isConfirmed('employment_status') && in_array($member->employment_status, ['Employed', 'Unemployed'], true)) {
                $sectors['labor_force']++;
                $sectorsBySex['labor_force'][$sexKey]++;
            }
            if ($isConfirmed('employment_status') && $member->employment_status === 'Unemployed') {
                $sectors['unemployed']++;
                $sectorsBySex['unemployed'][$sexKey]++;
            }
            foreach (['is_pwd' => 'pwd', 'is_solo_parent' => 'solo_parent', 'is_indigenous' => 'indigenous', 'is_ofw' => 'ofw'] as $field => $key) {
                if ($isConfirmed($field) && $member->{$field} === true) {
                    $sectors[$key]++;
                    $sectorsBySex[$key][$sexKey]++;
                }
            }
            if ($isConfirmed('school_status') && $member->school_status === 'Out of school' && $personAge !== null) {
                if ($personAge >= 6 && $personAge <= 14) {
                    $sectors['out_of_school_children_6_14']++;
                    $sectorsBySex['out_of_school_children_6_14'][$sexKey]++;
                }
                if ($personAge >= 15 && $personAge <= 24) {
                    $sectors['out_of_school_youth_15_24']++;
                    $sectorsBySex['out_of_school_youth_15_24'][$sexKey]++;
                }
            }
            if ($isConfirmed('occupation_category') && filled($member->occupation_category)) {
                $occupations[$member->occupation_category] = ($occupations[$member->occupation_category] ?? 0) + 1;
            }
            foreach (self::REVIEW_FIELDS as $field) {
                if (! in_array($review[$field] ?? null, self::REVIEW_DISPOSITIONS, true)) {
                    $unreviewedFields[$field]++;
                }
            }
            if (collect(self::REVIEW_FIELDS)->contains(fn (string $field): bool => ! in_array($review[$field] ?? null, self::REVIEW_DISPOSITIONS, true))) {
                $missing['unreviewed_members']++;
            }
            if ($birthDate === null) {
                $missing['date_of_birth']++;
            }
            if ($linked && $profile === null) {
                $missing['name']++;
            }
            if ($personSex === null || $personSex === 'Prefer not to say') {
                $missing['sex']++;
            }
            foreach (['birthplace', 'occupation', 'civil_status', 'citizenship', 'education_level', 'education_status', 'employment_status', 'school_status'] as $field) {
                if (blank($member->{$field})) {
                    $missing[$field]++;
                }
            }
            if (blank($linked ? $profile?->contact_number : $member->rbi_contact_number)) {
                $missing['contact']++;
            }
            if (blank($linked ? $profile?->email : $member->rbi_email)) {
                $missing['email']++;
            }
            if ($member->is_pwd === null) {
                $missing['pwd_classification']++;
            }
            if ($member->is_ofw === null) {
                $missing['ofw_classification']++;
            }
            if ($member->is_solo_parent === null) {
                $missing['solo_parent_classification']++;
            }
            if ($member->is_indigenous === null) {
                $missing['indigenous_classification']++;
            }
        }

        foreach ($households as $household) {
            if ($household->roster_reviewed_at === null) {
                $missing['unreviewed_rosters']++;
            }
            if ($household->family_count === null || $household->family_count_reviewed_at === null) {
                $missing['family_count_households']++;
            }
        }
        ksort($occupations, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'year' => $year, 'semester' => $semester, 'snapshot_at' => $at->toIso8601String(),
            'total_population' => $members->count(), 'total_households' => $households->count(),
            'total_families' => $households->contains(fn (Household $household): bool => $household->family_count === null) ? null : (int) $households->sum('family_count'),
            'age_brackets' => $age, 'sex' => $sex, 'civil_status' => $civil, 'civil_status_by_sex' => $civilBySex,
            'citizenship' => $citizenship, 'citizenship_by_sex' => $citizenshipBySex,
            'sectors' => $sectors, 'sectors_by_sex' => $sectorsBySex, 'sector_labels' => [
                'labor_force' => 'Labor force', 'unemployed' => 'Unemployed', 'pwd' => 'Persons with disability (PWD)',
                'solo_parent' => 'Solo parents', 'indigenous' => 'Indigenous Peoples',
                'out_of_school_children_6_14' => 'Out-of-school children ages 6–14',
                'out_of_school_youth_15_24' => 'Out-of-school youth ages 15–24', 'ofw' => 'Overseas Filipino Workers (OFW)',
            ],
            'occupations' => $occupations, 'occupation_labels' => [
                'government_employee' => 'Government employee', 'private_employee' => 'Private employee', 'self_employed_employer' => 'Self-employed / employer',
                'professional' => 'Professional', 'skilled_service_labor' => 'Skilled / service / labor', 'agriculture_fishing' => 'Agriculture / fishing',
                'student' => 'Student', 'homemaker' => 'Homemaker', 'retired' => 'Retired', 'unemployed' => 'Unemployed',
                'not_in_labor_force' => 'Not in labor force', 'other' => 'Other',
            ], 'missing' => $missing, 'unreviewed_fields' => $unreviewedFields, 'review_dispositions' => $reviewDispositions, 'review_outcomes' => $reviewOutcomes,
            'can_snapshot' => $missing['family_count_households'] === 0 && $missing['unreviewed_rosters'] === 0 && $missing['unreviewed_members'] === 0,
        ];
    }

    public function snapshot(int $year, int $semester, User $actor): RbiReportSnapshot
    {
        OperationalAccess::authorize($actor, 'manage_homeowners');

        return DB::transaction(function () use ($year, $semester, $actor): RbiReportSnapshot {
            $at = now();
            Household::query()->orderBy('id')->lockForUpdate()->get(['id']);
            HouseholdMember::query()->whereNull('ended_at')->orderBy('household_id')->orderBy('id')->lockForUpdate()->get(['id']);
            $report = $this->preview($year, $semester, $at);
            if (! $report['can_snapshot']) {
                throw ValidationException::withMessages(['rbi_review' => __('Review every current household roster, family count, and applicable Form B field before saving this report.')]);
            }
            $snapshot = RbiReportSnapshot::query()->create([
                'year' => $year, 'semester' => $semester, 'snapshot_at' => $at,
                'report_data' => $report, 'created_by' => $actor->id,
            ]);
            AuditLog::query()->create([
                'user_id' => $actor->id, 'panel' => $actor->hasRole('hoa_admin') ? 'admin' : 'staff', 'action' => 'RbiReport.snapshot_created',
                'auditable_type' => RbiReportSnapshot::class, 'auditable_id' => $snapshot->id,
                'new_values' => ['year' => $year, 'semester' => $semester, 'snapshot_at' => $at->toIso8601String()],
                'ip_address' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            ]);

            return $snapshot;
        }, 3);
    }

    private function verifiedProfile(HouseholdMember $member): ?User
    {
        $user = $member->currentHomeowner?->user;

        return $user && $user->hasVerifiedEmail() && ! $user->trashed() ? $user : null;
    }

    public function reviewedFieldDispositions(HouseholdMember $member): array
    {
        $profile = $this->verifiedProfile($member);
        $review = $member->rbi_field_review ?? [];
        $reviewedValues = $member->rbi_reviewed_values ?? [];
        foreach (self::REVIEW_FIELDS as $field) {
            if (($review[$field] ?? null) === 'confirmed'
                && $this->normalizeReviewedValue($field, $this->currentFieldValue($member, $profile, $field)) !== ($reviewedValues[$field] ?? null)) {
                unset($review[$field]);
            }
        }

        return $review;
    }

    private function currentFieldValue(HouseholdMember $member, ?User $profile, string $field): mixed
    {
        $linked = $member->current_homeowner_id !== null;

        return match ($field) {
            'name' => $linked ? $profile?->full_name : $member->full_name,
            'date_of_birth' => $linked ? $profile?->date_of_birth : $member->date_of_birth,
            'sex' => $linked ? $profile?->sex : $member->sex,
            'birthplace' => $member->birthplace,
            'contact' => $linked ? $profile?->contact_number : $member->rbi_contact_number,
            'email' => $linked ? $profile?->email : $member->rbi_email,
            'occupation_category' => $member->occupation_category, 'occupation' => $member->occupation,
            'citizenship' => $member->citizenship, 'civil_status' => $member->civil_status,
            'education_level' => $member->education_level, 'education_status' => $member->education_status,
            'employment_status' => $member->employment_status, 'school_status' => $member->school_status,
            'is_pwd' => $member->is_pwd, 'is_ofw' => $member->is_ofw,
            'is_solo_parent' => $member->is_solo_parent, 'is_indigenous' => $member->is_indigenous,
            default => null,
        };
    }

    private function normalizeReviewedValue(string $field, mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (in_array($field, ['is_pwd', 'is_ofw', 'is_solo_parent', 'is_indigenous'], true)) {
            return $value === null ? null : (bool) $value;
        }

        return $value === null ? null : (string) $value;
    }
}
