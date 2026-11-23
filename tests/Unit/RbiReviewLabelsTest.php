<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\RbiReviewLabels;
use Tests\TestCase;

final class RbiReviewLabelsTest extends TestCase
{
    public function test_reviewed_outcomes_and_occupation_categories_are_readable_in_both_languages(): void
    {
        foreach (['en', 'fil'] as $locale) {
            app()->setLocale($locale);
            foreach (['confirmed' => 'Confirmed', 'unknown' => 'Unknown', 'declined' => 'Declined', 'not_applicable' => 'Not applicable', 'not_reviewed' => 'Not reviewed'] as $value => $label) {
                $this->assertSame(__($label), RbiReviewLabels::disposition($value));
                $this->assertNotSame('', RbiReviewLabels::disposition($value));
            }
            $this->assertSame(__('Not reviewed'), RbiReviewLabels::disposition(null));
            $this->assertCount(12, RbiReviewLabels::occupationOptions());
            $this->assertSame(__('Private employee'), RbiReviewLabels::occupationCategory('private_employee'));
            $this->assertSame(__('Self-employed / employer'), RbiReviewLabels::occupationCategory('self_employed_employer'));
            $this->assertSame(__('Unknown'), RbiReviewLabels::occupationCategory('unrecognized_legacy_value'));
        }
    }
}
