<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\RbiReportSnapshot;
use App\Models\User;
use App\Support\RbiReviewLabels;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use RuntimeException;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * Prints reviewed RBI data onto the association's supplied 2024 forms.
 * The source pages are imported unchanged; system-only data is placed on
 * clearly identified continuation sheets rather than modifying form text.
 */
final class RbiTemplatePdfRenderer
{
    private const TEMPLATE_A = 'RBI-Form-A.pdf';

    private const TEMPLATE_B = 'RBI-Form-B.pdf';

    private const TEMPLATE_C = 'RBI-Form-C.pdf';

    private const FORM_A_COLUMNS = [
        ['last_name', 'LAST NAME', 12.45, 43.94], ['first_name', 'FIRST NAME', 56.39, 41.66],
        ['middle_name', 'MIDDLE NAME', 98.05, 33.27], ['suffix', 'EXT', 131.32, 14.48],
        ['birthplace', 'PLACE OF BIRTH', 145.80, 29.46], ['date_of_birth', 'DATE OF BIRTH', 175.26, 30.23],
        ['age', 'AGE', 205.49, 12.45], ['sex', 'SEX', 217.94, 14.48], ['civil_status', 'CIVIL STATUS', 232.42, 19.05],
        ['citizenship', 'CITIZENSHIP', 251.47, 22.35], ['occupation', 'OCCUPATION', 273.82, 28.70],
        ['sectors', 'SECTORS', 302.52, 41.91],
    ];

    private const FORM_A_FIRST_ROW_Y = 98.55;

    private const FORM_A_ROW_HEIGHT = 4.45;

    private Fpdi $pdf;

    /** @var array<int, array{member: int|string, field: string, value: string}> */
    private array $continuation = [];

    public function formA(Household $household, Collection $members): string
    {
        $this->startDocument();
        $size = $this->templatePage(self::TEMPLATE_A, 1);
        $this->writeFormAHeader($household, $members->count());

        foreach ($members->values() as $index => $member) {
            $memberNumber = $index + 1;
            $values = $this->formARow($member, $memberNumber);

            if ($memberNumber > 12) {
                $this->continuation[] = ['member' => $memberNumber, 'field' => 'Roster continuation', 'value' => $this->describeRow($values)];

                continue;
            }

            $this->writeFormARow($memberNumber, $values, self::FORM_A_FIRST_ROW_Y + (($memberNumber - 1) * self::FORM_A_ROW_HEIGHT), $memberNumber);
        }

        if ($this->continuation !== []) {
            $this->writeContinuationPages('RBI Form A - Continuation', $size, $this->continuation);
        }

        return $this->finish();
    }

    public function formB(HouseholdMember $member): string
    {
        $this->startDocument();
        $this->templatePage(self::TEMPLATE_B, 1);
        $member->loadMissing(['household', 'currentHomeowner.user']);
        $profile = $this->verifiedProfile($member);
        $linked = $member->current_homeowner_id !== null;
        $review = app(RbiPopulationReport::class)->reviewedFieldDispositions($member);
        $this->continuation = [];

        $parts = $profile ? [
            'last_name' => $profile->last_name,
            'suffix' => $profile->suffix,
            'first_name' => $profile->first_name,
            'middle_name' => $profile->middle_name,
        ] : ['last_name' => '*', 'suffix' => '', 'first_name' => '', 'middle_name' => ''];

        if (! $profile) {
            $this->continuation[] = [
                'member' => $member->id,
                'field' => 'Full name as recorded in the household roster',
                'value' => $member->current_homeowner_id ? __('Needs profile review') : (string) $member->full_name,
            ];
        }

        $this->placeFormBValue($parts['last_name'], 21.8, 77.5, 49.5, 7.2, 8, 'last_name', $member, 'Last name');
        $this->placeFormBValue($parts['suffix'], 74.2, 77.5, 24.9, 7.2, 8, 'suffix', $member, 'Suffix');
        $this->placeFormBValue($parts['first_name'], 100.8, 77.5, 51.3, 7.2, 8, 'first_name', $member, 'First name');
        $this->placeFormBValue($parts['middle_name'], 155.2, 77.5, 42.4, 7.2, 8, 'middle_name', $member, 'Middle name');

        $birthDate = $linked ? $profile?->date_of_birth : $member->date_of_birth;
        $contactNumber = $linked ? $profile?->contact_number : $member->rbi_contact_number;
        $email = $linked ? $profile?->email : $member->rbi_email;
        $this->placeFormBValue($this->reviewedDisplay($review, 'date_of_birth', $birthDate, fn ($value) => $this->date($value, 'm/d/Y')), 21.8, 95.3, 31.8, 7.6, 7.5, 'date_of_birth', $member, 'Birth date');
        $this->placeFormBValue($this->reviewedDisplay($review, 'birthplace', $member->birthplace), 54.9, 95.3, 57.4, 7.6, 7.5, 'birthplace', $member, 'Birth place');
        $this->placeFormBValue($this->reviewedDisplay($review, 'sex', $linked ? $profile?->sex : $member->sex), 113.3, 95.3, 12.0, 7.6, 7, 'sex', $member, 'Sex');
        $this->placeFormBValue($this->reviewedDisplay($review, 'civil_status', $member->civil_status), 126.5, 95.3, 24.1, 7.6, 7, 'civil_status', $member, 'Civil status');
        // PhilSys number and religion are intentionally not collected by the HOA system.

        // Household address is sourced from the household record, not resident identity review.
        $this->placeFormBValue((string) $member->household?->full_address, 21.8, 113.1, 123.8, 7.4, 8, 'household_address', $member, 'Residence address');
        $this->placeFormBValue($this->reviewedDisplay($review, 'citizenship', $member->citizenship), 146.8, 113.1, 50.8, 7.4, 7.5, 'citizenship', $member, 'Citizenship');
        $this->placeFormBValue($this->reviewedDisplay($review, 'occupation', $member->occupation), 22.6, 130.0, 57.2, 7.5, 7.5, 'occupation', $member, 'Profession / occupation');
        $this->placeFormBValue($this->reviewedDisplay($review, 'contact', $contactNumber), 82.8, 130.0, 62.2, 7.5, 7.5, 'contact', $member, 'Contact number');
        $this->placeFormBValue($this->reviewedDisplay($review, 'email', $email), 147.8, 130.0, 49.8, 7.5, 7.2, 'email', $member, 'Email address');

        $this->writeEducationMarks($member, $review);
        $this->writeFormBDate();

        $this->appendFormBSystemFields($member, $review);
        if ($this->continuation !== []) {
            $this->writeContinuationPages('RBI Form B - System details and continuation', [210.01, 297.0, 'orientation' => 'P'], $this->continuation);
        }

        return $this->finish();
    }

    public function formC(array $report, RbiReportSnapshot $snapshot): string
    {
        $this->startDocument();
        $this->templatePage(self::TEMPLATE_C, 1);
        $this->writeFormCPeriodAndTotals($report, $snapshot);
        $this->writeFormCAgeRows($report);
        $this->writeFormCSectorRows($report);
        $this->templatePage(self::TEMPLATE_C, 2);
        $this->writeFormCCitizenshipRows($report, $snapshot);
        $this->writeFormCAnnex($report, $snapshot);

        return $this->finish();
    }

    private function startDocument(): void
    {
        $this->pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8');
        $this->pdf->SetCreator('Southville Phase I HOA');
        $this->pdf->SetMargins(0, 0, 0);
        $this->pdf->SetHeaderMargin(0);
        $this->pdf->SetFooterMargin(0);
        $this->pdf->SetAutoPageBreak(false, 0);
        $this->pdf->SetPrintHeader(false);
        $this->pdf->SetPrintFooter(false);
        $this->pdf->SetCellPaddings(0, 0, 0, 0);
        $this->pdf->SetTextColor(0, 0, 0);
        $this->continuation = [];
    }

    /** @return array{0: float, 1: float, orientation?: string} */
    private function templatePage(string $file, int $page): array
    {
        $path = resource_path('rbi-templates/'.$file);
        if (! is_readable($path)) {
            throw new RuntimeException('The supplied RBI template is missing or unreadable: '.$file);
        }

        $pageCount = $this->pdf->setSourceFile($path);
        if ($page < 1 || $page > $pageCount) {
            throw new RuntimeException('The supplied RBI template has an unexpected page count: '.$file);
        }

        $template = $this->pdf->importPage($page);
        $size = $this->pdf->getTemplateSize($template);
        $this->pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
        $this->pdf->useTemplate($template, 0, 0, $size['width'], $size['height']);

        return [$size['width'], $size['height'], 'orientation' => $size['orientation']];
    }

    private function writeFormAHeader(Household $household, int $memberCount): void
    {
        $address = (string) $household->full_address;
        if ($address !== '' && ! $this->writeCell(56.4, 57.9, 74.7, 5.8, $address, 7.5, 'L')) {
            $this->writeCell(56.4, 57.9, 74.7, 5.8, '*', 7.5, 'L');
            $this->continuation[] = ['member' => 'Household', 'field' => 'Address', 'value' => $address];
        }
        $this->writeCell(65.5, 63.8, 65, 5.8, (string) $memberCount, 7.5, 'L');
        // The system has no verified Region/Province/City/Barangay fields; leave these blank.
    }

    /** @return array<string, string> */
    private function formARow(HouseholdMember $member, int $memberNumber): array
    {
        $profile = $this->verifiedProfile($member);
        $review = app(RbiPopulationReport::class)->reviewedFieldDispositions($member);
        $linked = $member->current_homeowner_id !== null;
        $unlinked = ! $linked;
        $nameParts = $profile ? [
            'last_name' => (string) $profile->last_name,
            'first_name' => (string) $profile->first_name,
            'middle_name' => (string) $profile->middle_name,
            'suffix' => (string) $profile->suffix,
        ] : ['last_name' => '*', 'first_name' => '', 'middle_name' => '', 'suffix' => ''];

        if (! $profile) {
            $this->continuation[] = [
                'member' => $memberNumber,
                'field' => $unlinked ? 'Full name as recorded (not split into name parts)' : 'Linked profile name',
                'value' => $unlinked ? (string) $member->full_name : __('Needs profile review'),
            ];
        }

        $birthDate = $linked ? $profile?->date_of_birth : $member->date_of_birth;
        $birthDateDisplay = $this->reviewedDisplay($review, 'date_of_birth', $birthDate, fn ($value) => $this->date($value, 'm/d/Y'));
        $age = ($review['date_of_birth'] ?? null) === 'confirmed' && $birthDate instanceof CarbonInterface
            ? (string) $birthDate->age
            : $this->reviewLabel($review['date_of_birth'] ?? null);

        $sectors = $this->formASectorText($member, $review, $age);

        return [
            ...$nameParts,
            'birthplace' => $this->reviewedDisplay($review, 'birthplace', $member->birthplace),
            'date_of_birth' => $birthDateDisplay,
            'age' => $age,
            'sex' => $this->reviewedDisplay($review, 'sex', $linked ? $profile?->sex : $member->sex),
            'civil_status' => $this->reviewedDisplay($review, 'civil_status', $member->civil_status),
            'citizenship' => $this->reviewedDisplay($review, 'citizenship', $member->citizenship),
            'occupation' => $this->reviewedDisplay($review, 'occupation', $member->occupation),
            'sectors' => $sectors,
        ];
    }

    /** @param array<string, string> $values */
    private function writeFormARow(int $memberNumber, array $values, float $y, int $reference): void
    {
        foreach (self::FORM_A_COLUMNS as [$key, $label, $x, $width]) {
            $value = $values[$key] ?? '';
            if ($value !== '' && ! $this->writeCell($x + 0.4, $y, $width - 0.8, self::FORM_A_ROW_HEIGHT, $value, 5.3, 'C')) {
                $this->writeCell($x + 0.4, $y, $width - 0.8, self::FORM_A_ROW_HEIGHT, '*', 5.5, 'C');
                $this->continuation[] = ['member' => $reference, 'field' => $label, 'value' => $value];
            }
        }
    }

    private function formASectorText(HouseholdMember $member, array $review, string $age): string
    {
        $items = [];
        $employment = $review['employment_status'] ?? null;
        if ($employment === 'confirmed') {
            if (in_array($member->employment_status, ['Employed', 'Unemployed'], true)) {
                $items[] = $member->employment_status === 'Employed' ? 'Labor force' : 'Unemployed';
            }
        } else {
            $items[] = 'Labor/employment: '.$this->reviewLabel($employment);
        }

        foreach ([
            'is_pwd' => ['Person with disability (PWD)', 'PWD'],
            'is_ofw' => ['OFW', 'OFW'],
            'is_solo_parent' => ['Solo parent', 'Solo parent'],
            'is_indigenous' => ['Indigenous Peoples (IP)', 'IP'],
        ] as $field => [$label, $short]) {
            $disposition = $review[$field] ?? null;
            if ($disposition === 'confirmed') {
                $items[] = $member->{$field} === true ? $short : $short.': No';
            } else {
                $items[] = $short.': '.$this->reviewLabel($disposition);
            }
        }

        $schoolReview = $review['school_status'] ?? null;
        $dobReviewed = ($review['date_of_birth'] ?? null) === 'confirmed';
        if ($schoolReview === 'confirmed' && $member->school_status === 'Out of school' && $dobReviewed && ctype_digit($age)) {
            $years = (int) $age;
            if ($years >= 6 && $years <= 14) {
                $items[] = 'OSC';
            } elseif ($years >= 15 && $years <= 24) {
                $items[] = 'OSY';
            }
        } elseif ($schoolReview !== 'confirmed') {
            $items[] = 'Out of school: '.$this->reviewLabel($schoolReview);
        }

        return implode('; ', $items);
    }

    /** @param array<string, string> $values */
    private function describeRow(array $values): string
    {
        return collect(self::FORM_A_COLUMNS)->map(fn (array $column): string => $column[1].': '.($values[$column[0]] ?? ''))
            ->filter(fn (string $value): bool => ! str_ends_with($value, ': '))->implode(' | ');
    }

    private function placeFormBValue(?string $value, float $x, float $y, float $width, float $height, float $font, string $key, HouseholdMember $member, string $label, ?string $alternate = null): void
    {
        // Optional identity/profile fields (for example, a suffix) may be null.
        // Treat those as blank rather than failing the entire PDF response.
        $display = $alternate ?? $value ?? '';
        if ($display !== '' && ! $this->writeCell($x, $y, $width, $height, $display, $font, 'C')) {
            $this->writeCell($x, $y, $width, $height, '*', $font, 'C');
            $this->continuation[] = ['member' => $member->id, 'field' => $label, 'value' => $display];
        }
    }

    private function writeEducationMarks(HouseholdMember $member, array $review): void
    {
        $level = $this->confirmedValue($review, 'education_level', $member->education_level);
        $education = [
            'Elementary' => [64.7, 146.4], 'High School' => [90.1, 146.4], 'College' => [118.0, 146.4],
            'Post Grad' => [140.1, 146.4], 'Vocational' => [165.9, 146.4],
        ];
        if ($level === null) {
            $this->continuation[] = ['member' => $member->id, 'field' => 'Highest educational attainment', 'value' => $this->reviewLabel($review['education_level'] ?? null)];
        } elseif (isset($education[$level])) {
            [$x, $y] = $education[$level];
            $this->writeCell($x, $y, 4.8, 4.8, 'X', 7, 'C');
        } elseif ($level === 'Other') {
            $this->continuation[] = ['member' => $member->id, 'field' => 'Highest educational attainment', 'value' => 'Other'];
        }

        $status = $this->confirmedValue($review, 'education_status', $member->education_status);
        $statuses = ['Graduate' => [101.0, 154.2], 'Undergraduate' => [131.7, 154.2]];
        if (isset($statuses[$status])) {
            [$x, $y] = $statuses[$status];
            $this->writeCell($x, $y, 6.3, 4.8, 'X', 7, 'C');
        } elseif ($status === null) {
            $this->continuation[] = ['member' => $member->id, 'field' => 'Educational attainment status', 'value' => $this->reviewLabel($review['education_status'] ?? null)];
        }
    }

    private function writeFormBDate(): void
    {
        $this->writeCell(22, 192.2, 49, 6, now()->format('m/d/Y'), 7.5, 'C');
        // The form's person, Barangay Secretary, and thumbmark fields remain blank.
    }

    private function appendFormBSystemFields(HouseholdMember $member, array $review): void
    {
        $fields = [
            'Household relationship' => (string) $member->relationship,
            'Occupation category' => $this->reviewedDisplay($review, 'occupation_category', $member->occupation_category, RbiReviewLabels::occupationCategory(...)),
            'Employment status' => $this->reviewedDisplay($review, 'employment_status', $member->employment_status),
            'School status' => $this->reviewedDisplay($review, 'school_status', $member->school_status),
            'Person with disability (PWD)' => $this->sectorDisplay($review, 'is_pwd', $member->is_pwd),
            'Overseas Filipino Worker (OFW)' => $this->sectorDisplay($review, 'is_ofw', $member->is_ofw),
            'Solo parent' => $this->sectorDisplay($review, 'is_solo_parent', $member->is_solo_parent),
            'Indigenous Peoples' => $this->sectorDisplay($review, 'is_indigenous', $member->is_indigenous),
        ];

        foreach ($fields as $field => $value) {
            $this->continuation[] = ['member' => $member->id, 'field' => $field, 'value' => $value];
        }

        foreach (RbiPopulationReport::REVIEW_FIELDS as $field) {
            $this->continuation[] = [
                'member' => $member->id,
                'field' => 'Review outcome - '.str_replace('_', ' ', $field),
                'value' => $this->reviewLabel($review[$field] ?? null),
            ];
        }
    }

    private function writeFormCPeriodAndTotals(array $report, RbiReportSnapshot $snapshot): void
    {
        $this->writeCell(86, 19.8, 6, 5.5, (string) $snapshot->semester, 8, 'L');
        $this->writeCell(114, 19.8, 24, 5.5, (string) $snapshot->year, 8, 'L');
        $this->writeCell(67, 44.5, 27, 4.2, (string) ($report['total_population'] ?? 0), 8, 'L');
        $this->writeCell(67, 49.6, 27, 4.2, (string) ($report['total_households'] ?? 0), 8, 'L');
        $families = $report['total_families'] ?? null;
        $this->writeCell(67, 54.5, 27, 4.2, $families === null ? __('Review required') : (string) $families, 8, 'L');
    }

    private function writeFormCAgeRows(array $report): void
    {
        $rows = [
            '0-4' => [281, 307], '5-9' => [307, 334], '10-14' => [334, 361], '15-19' => [361, 387],
            '20-24' => [387, 414], '25-29' => [414, 441], '30-34' => [441, 467], '35-39' => [467, 494],
            '40-44' => [494, 521], '45-49' => [521, 547], '50-54' => [547, 574], '55-59' => [574, 601],
            '60-64' => [601, 627], '65-69' => [627, 654], '70-74' => [654, 681], '75-79' => [681, 707], '80+' => [707, 727],
        ];
        foreach ($rows as $key => [$top, $bottom]) {
            $ageKey = $key === '0-4' ? '0-4' : $key;
            $counts = $report['age_brackets'][$ageKey] ?? [];
            $y = $top * 0.254;
            $height = ($bottom - $top) * 0.254;
            $hasSexSplit = array_key_exists('male', $counts) || array_key_exists('female', $counts);
            $this->writeCell(277 * 0.254, $y, 73 * 0.254, $height, $hasSexSplit ? (string) ($counts['male'] ?? 0) : '-', 7, 'C');
            $this->writeCell(350 * 0.254, $y, 72 * 0.254, $height, $hasSexSplit ? (string) ($counts['female'] ?? 0) : '-', 7, 'C');
            $this->writeCell(422 * 0.254, $y, 97 * 0.254, $height, array_key_exists('total', $counts) ? (string) $counts['total'] : '-', 7, 'C');
            if (! $hasSexSplit) {
                $this->continuation[] = ['member' => 'Form C', 'field' => $key.' - remarks', 'value' => 'Sex split not captured in this saved snapshot'];
            }
            if (($counts['unknown'] ?? 0) > 0) {
                $this->writeCell(519 * 0.254, $y, 227 * 0.254, $height, 'Unknown sex: '.$counts['unknown'], 6, 'C');
            }
        }
    }

    private function writeFormCSectorRows(array $report): void
    {
        $rows = [
            ['labor_force', 'Labor force', 752, 782, 'employment_status'],
            ['unemployed', 'Unemployed', 782, 812, 'employment_status'],
            ['out_of_school_children_6_14', 'Out of School Children (OSC) (6-14 years old)', 812, 856, 'school_status'],
            ['out_of_school_youth_15_24', 'Out of School Youth (OSY) (15-24 years old)', 856, 899, 'school_status'],
            ['pwd', 'Person with Disabilities (PWDs)', 899, 919, 'is_pwd'],
            ['ofw', 'Overseas Filipino Workers (OFWs)', 919, 955, 'is_ofw'],
            ['solo_parent', 'Solo Parents', 955, 980, 'is_solo_parent'],
            ['indigenous', 'Indigenous Peoples (IPs)', 980, 1002, 'is_indigenous'],
        ];
        foreach ($rows as [$key, $label, $top, $bottom, $field]) {
            $this->writeFormCCountRow($report, 'sectors', 'sectors_by_sex', $key, $label, $top, $bottom, $field);
        }

        foreach ([['single', 'Civil Status : Single', 1002, 1034], ['married', 'Civil Status : Married', 1034, 1062]] as [$key, $label, $top, $bottom]) {
            $this->writeFormCCountRow($report, 'civil_status', 'civil_status_by_sex', $key, $label, $top, $bottom, 'civil_status');
        }
    }

    private function writeFormCCitizenshipRows(array $report, RbiReportSnapshot $snapshot): void
    {
        $this->writeFormCCountRow($report, 'citizenship', 'citizenship_by_sex', 'filipino', 'Citizenship : Filipino', 39, 66, 'citizenship', true);
        $this->writeFormCCountRow($report, 'citizenship', 'citizenship_by_sex', 'foreigner', 'Citizenship : Foreigner', 66, 93, 'citizenship', true);
        $this->writeCell(18, 56, 70, 4, $snapshot->snapshot_at->format('Y-m-d'), 7, 'L');
    }

    private function writeFormCCountRow(array $report, string $totalKey, string $sexKey, string $key, string $label, int $top, int $bottom, string $reviewField, bool $pageTwo = false): void
    {
        $counts = $report[$sexKey][$key] ?? null;
        $totals = $report[$totalKey] ?? [];
        $total = (int) ($totals[$key] ?? 0);
        $xScale = 0.254;
        $y = $top * $xScale;
        $height = ($bottom - $top) * $xScale;
        $hasSexSplit = $counts !== null && (array_key_exists('male', $counts) || array_key_exists('female', $counts));
        $this->writeCell(277 * $xScale, $y, 73 * $xScale, $height, $hasSexSplit ? (string) ($counts['male'] ?? 0) : '-', 7, 'C');
        $this->writeCell(350 * $xScale, $y, 72 * $xScale, $height, $hasSexSplit ? (string) ($counts['female'] ?? 0) : '-', 7, 'C');
        $this->writeCell(422 * $xScale, $y, 97 * $xScale, $height, array_key_exists($key, $totals) ? (string) $total : '-', 7, 'C');

        $remarks = [];
        if (! $hasSexSplit) {
            $remarks[] = 'Sex split not captured in this saved snapshot';
        } elseif (($counts['unknown'] ?? 0) > 0) {
            $remarks[] = 'Unknown sex: '.$counts['unknown'];
        }
        $outcomeKey = match ($reviewField) {
            'employment_status' => 'employment_status', 'school_status' => 'school_status',
            'is_pwd' => 'is_pwd', 'is_ofw' => 'is_ofw', 'is_solo_parent' => 'is_solo_parent',
            'is_indigenous' => 'is_indigenous', 'civil_status' => 'civil_status', 'citizenship' => 'citizenship',
            default => $reviewField,
        };
        foreach (['unknown' => 'Unknown', 'declined' => 'Declined', 'not_applicable' => 'N/A', 'not_reviewed' => 'Not reviewed'] as $disposition => $caption) {
            $count = (int) ($report['review_outcomes'][$outcomeKey][$disposition] ?? 0);
            if ($count > 0) {
                $remarks[] = $caption.': '.$count;
            }
        }
        if ($reviewField === 'civil_status') {
            $remarks[] = 'Other: '.(int) ($totals['other'] ?? 0).'; unknown: '.(int) ($totals['unknown'] ?? 0);
        } elseif ($reviewField === 'citizenship') {
            $remarks[] = 'Other: '.(int) ($totals['other'] ?? 0).'; unknown: '.(int) ($totals['unknown'] ?? 0);
        }

        $remarkX = 519 * $xScale;
        $remarkW = 227 * $xScale;
        $remark = implode('; ', array_unique($remarks));
        if ($remark !== '' && ! $this->writeCell($remarkX + 0.4, $y, $remarkW - 0.8, $height, $remark, 5.1, 'C')) {
            $this->continuation[] = ['member' => $pageTwo ? 'Form C' : 'Form C', 'field' => $label.' - remarks', 'value' => $remark];
            $this->writeCell($remarkX + 0.4, $y, $remarkW - 0.8, $height, '*', 6, 'C');
        }
    }

    private function writeFormCAnnex(array $report, RbiReportSnapshot $snapshot): void
    {
        $rows = [];
        $rows[] = ['member' => 'Report status', 'field' => 'Use status', 'value' => 'HOA-generated review copy. No official signatures or certification have been applied.'];
        $rows[] = ['member' => 'Source fields', 'field' => 'Region / province / city / barangay', 'value' => 'Not populated; the HOA system does not keep verified values for these fields.'];
        $rows[] = ['member' => 'Snapshot', 'field' => 'Date and period', 'value' => 'Semester '.$snapshot->semester.' of '.$snapshot->year.'; captured '.$snapshot->snapshot_at->format('Y-m-d H:i')];
        $rows[] = ['member' => 'Population', 'field' => 'Unknown age', 'value' => (string) ($report['age_brackets']['unknown']['total'] ?? 0)];
        $rows[] = ['member' => 'Population', 'field' => 'Unknown sex', 'value' => (string) ($report['sex']['unknown'] ?? 0)];

        foreach (($report['occupations'] ?? []) as $category => $count) {
            $label = $report['occupation_labels'][$category] ?? $category;
            $rows[] = ['member' => 'Occupation', 'field' => (string) $label, 'value' => (string) $count];
        }
        if (($report['occupations'] ?? []) === []) {
            $rows[] = ['member' => 'Occupation', 'field' => 'No occupation categories recorded', 'value' => '0'];
        }

        foreach (($report['civil_status'] ?? []) as $key => $count) {
            if (in_array($key, ['other', 'unknown'], true)) {
                $rows[] = ['member' => 'Civil status', 'field' => ucfirst($key), 'value' => (string) $count];
            }
        }
        foreach (($report['citizenship'] ?? []) as $key => $count) {
            if (in_array($key, ['other', 'unknown'], true)) {
                $rows[] = ['member' => 'Citizenship', 'field' => ucfirst($key), 'value' => (string) $count];
            }
        }
        foreach (($report['review_dispositions'] ?? []) as $disposition => $count) {
            $rows[] = ['member' => 'Form B review', 'field' => ucfirst(str_replace('_', ' ', $disposition)), 'value' => (string) $count];
        }
        foreach (($report['missing'] ?? []) as $field => $count) {
            if ((int) $count > 0) {
                $rows[] = ['member' => 'Data quality', 'field' => ucfirst(str_replace('_', ' ', $field)), 'value' => (string) $count];
            }
        }

        $this->writeContinuationPages('RBI Form C - Occupation and data-quality annex', [215.9, 279.4, 'orientation' => 'P'], $rows);
    }

    private function writeContinuationPages(string $title, array $size, array $rows): void
    {
        $width = (float) $size[0];
        $height = (float) $size[1];
        $landscape = ($size['orientation'] ?? '') === 'L';
        $left = 14.0;
        $right = $width - 14.0;
        $top = 17.0;
        $lineHeight = 5.5;
        $currentPage = 0;

        foreach ($rows as $row) {
            $value = trim((string) ($row['value'] ?? ''));
            $label = trim((string) ($row['field'] ?? ''));
            $member = trim((string) ($row['member'] ?? ''));
            $this->pdf->SetFont('dejavusans', '', 7.4);
            $valueLines = max(1, $this->pdf->getNumLines($value, $landscape ? 177 : 90));
            $labelLines = max(1, $this->pdf->getNumLines($label, $landscape ? 68 : 43));
            $rowHeight = max($lineHeight, max($valueLines, $labelLines) * 4.0 + 1.4);

            if ($currentPage === 0 || ($top + $rowHeight) > ($height - 16)) {
                $this->pdf->AddPage($landscape ? 'L' : 'P', [$width, $height]);
                $currentPage++;
                $top = 15.0;
                $this->pdf->SetFont('dejavusans', 'B', 10);
                $this->pdf->SetXY($left, $top);
                $this->pdf->Cell($right - $left, 7, $title.' ('.$currentPage.')', 0, 1, 'L');
                $this->pdf->SetFont('dejavusans', '', 7.2);
                $this->pdf->SetXY($left, $top + 8);
                $this->pdf->Cell(22, 6, 'Record', 0, 0, 'L');
                $this->pdf->Cell($landscape ? 68 : 43, 6, 'Field', 0, 0, 'L');
                $this->pdf->Cell($right - $left - 22 - ($landscape ? 68 : 43), 6, 'Value as recorded', 0, 1, 'L');
                $this->pdf->Line($left, $top + 14, $right, $top + 14);
                $top += 15;
            }

            $recordWidth = 22.0;
            $fieldWidth = $landscape ? 68.0 : 43.0;
            $valueWidth = $right - $left - $recordWidth - $fieldWidth;
            $this->pdf->SetFont('dejavusans', '', 7.4);
            $this->pdf->MultiCell($recordWidth, $rowHeight, $member, 0, 'L', false, 0, $left, $top, true, 0, false, true, $rowHeight, 'T');
            $this->pdf->MultiCell($fieldWidth, $rowHeight, $label, 0, 'L', false, 0, $left + $recordWidth, $top, true, 0, false, true, $rowHeight, 'T');
            $this->pdf->MultiCell($valueWidth, $rowHeight, $value, 0, 'L', false, 0, $left + $recordWidth + $fieldWidth, $top, true, 0, false, true, $rowHeight, 'T');
            $this->pdf->Line($left, $top + $rowHeight, $right, $top + $rowHeight);
            $top += $rowHeight;
        }
    }

    private function writeCell(float $x, float $y, float $width, float $height, string $text, float $fontSize, string $align): bool
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($text === '') {
            return true;
        }

        $this->pdf->SetFont('dejavusans', '', $fontSize);
        if ($this->pdf->GetStringWidth($text) > max(0, $width - 0.8)) {
            return false;
        }

        $this->pdf->SetXY($x, $y);
        $this->pdf->Cell($width, $height, $text, 0, 0, $align, false, '', 0, false, 'T', 'M');

        return true;
    }

    private function reviewedDisplay(array $review, string $field, mixed $value, ?callable $format = null): string
    {
        if (($review[$field] ?? null) !== 'confirmed') {
            return $this->reviewLabel($review[$field] ?? null);
        }

        if ($value === null || $value === '') {
            return __('Not recorded');
        }

        return $format ? (string) $format($value) : (string) $value;
    }

    private function confirmedValue(array $review, string $field, mixed $value): ?string
    {
        return ($review[$field] ?? null) === 'confirmed' && filled($value) ? (string) $value : null;
    }

    private function sectorDisplay(array $review, string $field, ?bool $value): string
    {
        if (($review[$field] ?? null) !== 'confirmed') {
            return $this->reviewLabel($review[$field] ?? null);
        }

        return $value === true ? __('Yes') : __('No');
    }

    private function reviewLabel(?string $disposition): string
    {
        return RbiReviewLabels::disposition($disposition);
    }

    private function verifiedProfile(HouseholdMember $member): ?User
    {
        $profile = $member->currentHomeowner?->user;

        return $profile && $profile->hasVerifiedEmail() && ! $profile->trashed() ? $profile : null;
    }

    private function date(mixed $value, string $format): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format($format);
        }

        return $value ? date($format, strtotime((string) $value)) : '';
    }

    private function finish(): string
    {
        return $this->pdf->Output('rbi.pdf', 'S');
    }
}
