<?php

declare(strict_types=1);

namespace App\Support;

final class RbiReviewLabels
{
    public static function occupationOptions(): array
    {
        return [
            'government_employee' => __('Government employee'), 'private_employee' => __('Private employee'),
            'self_employed_employer' => __('Self-employed / employer'), 'professional' => __('Professional'),
            'skilled_service_labor' => __('Skilled / service / labor'), 'agriculture_fishing' => __('Agriculture / fishing'),
            'student' => __('Student'), 'homemaker' => __('Homemaker'), 'retired' => __('Retired'),
            'unemployed' => __('Unemployed'), 'not_in_labor_force' => __('Not in labor force'), 'other' => __('Other'),
        ];
    }

    public static function occupationCategory(string $category): string
    {
        return self::occupationOptions()[$category] ?? __('Unknown');
    }

    public static function disposition(?string $disposition): string
    {
        return match ($disposition) {
            'confirmed' => __('Confirmed'),
            'unknown' => __('Unknown'),
            'declined' => __('Declined'),
            'not_applicable' => __('Not applicable'),
            default => __('Not reviewed'),
        };
    }
}
