<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\StatusColor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StatusColorTest extends TestCase
{
    #[DataProvider('statuses')]
    public function test_statuses_use_the_consistent_semantic_palette(string $status, string $expected): void
    {
        self::assertSame($expected, StatusColor::filament($status));
    }

    public static function statuses(): array
    {
        return [
            'planned project' => ['Planned', 'warning'],
            'in progress project' => ['In Progress', 'info'],
            'completed project' => ['Completed', 'success'],
            'published' => ['Published', 'success'],
            'unpublished' => ['Unpublished', 'gray'],
            'pending' => ['Pending', 'warning'],
            'partial payment' => ['Partial', 'warning'],
            'processing' => ['Processing', 'info'],
            'approved' => ['Approved', 'success'],
            'overdue' => ['Overdue', 'danger'],
            'archived' => ['Archived', 'gray'],
            'unknown fallback' => ['Unexpected state', 'gray'],
            'Filipino project state' => ['Isinasagawa', 'info'],
            'Filipino publication state' => ['Hindi nailathala', 'gray'],
            'Filipino pickup state' => ['Nakuha na', 'success'],
        ];
    }

    public function test_custom_status_class_matches_filament_color(): void
    {
        self::assertSame('hoa-status-chip--warning', StatusColor::cssClass('Planned'));
        self::assertSame('hoa-status-chip--success', StatusColor::cssClass('Collected'));
        self::assertSame('hoa-status-chip--neutral', StatusColor::cssClass('Unrecognized'));
    }

    #[DataProvider('priorities')]
    public function test_complaint_priorities_use_the_semantic_palette(string $priority, string $filament, string $cssClass): void
    {
        self::assertSame($filament, StatusColor::priorityFilament($priority));
        self::assertSame($cssClass, StatusColor::priorityCssClass($priority));
    }

    public static function priorities(): array
    {
        return [
            'low is neutral' => ['Low', 'gray', 'hoa-status-chip--neutral'],
            'medium is blue' => ['Medium', 'info', 'hoa-status-chip--info'],
            'high is amber' => ['High', 'warning', 'hoa-status-chip--warning'],
            'urgent is red' => ['Urgent', 'danger', 'hoa-status-chip--danger'],
            'unknown priority is neutral' => ['Other', 'gray', 'hoa-status-chip--neutral'],
        ];
    }

    public function test_complaint_categories_use_neutral_filament_badges(): void
    {
        self::assertSame('gray', StatusColor::categoryFilament('Noise'));
        self::assertSame('gray', StatusColor::categoryFilament('Others'));
    }
}
