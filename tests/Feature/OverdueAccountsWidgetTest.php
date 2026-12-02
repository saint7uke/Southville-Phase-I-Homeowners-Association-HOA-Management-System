<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Widgets\OverdueAccounts;
use App\Models\AuditLog;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OverdueAccountsWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['account_status' => 'Active']);
        $admin->assignRole('hoa_admin');
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin, 'admin');
    }

    public static function calendarDates(): array
    {
        return [
            'one day' => ['2026-11-27 16:20:00', '2026-11-26', 1],
            'several days' => ['2026-11-27 23:59:59', '2026-11-01', 26],
            'month boundary' => ['2026-12-01 00:01:00', '2026-11-30', 1],
            'year boundary' => ['2027-01-01 12:00:00', '2026-12-31', 1],
            'leap day' => ['2024-03-01 12:00:00', '2024-02-28', 2],
            'today' => ['2026-11-27 16:20:00', '2026-11-27', 0],
            'future' => ['2026-11-27 16:20:00', '2026-11-28', 0],
        ];
    }

    #[DataProvider('calendarDates')]
    public function test_widget_renders_whole_non_negative_calendar_days_without_writes(string $clock, string $due, int $days): void
    {
        $this->travelTo(CarbonImmutable::parse($clock, config('app.timezone')));
        $record = $this->obligation($due);
        $before = $record->fresh()->getAttributes();
        $auditCount = AuditLog::query()->count();

        $widget = Livewire::withoutLazyLoading()->test(OverdueAccounts::class)
            ->assertSuccessful()->assertCanSeeTableRecords([$record])
            ->assertTableColumnStateSet('overdue_days', $days, $record);
        $value = $widget->instance()->getTable()->getColumn('overdue_days')->record($record)->getState();
        $this->assertIsInt($value);
        $widget->call('$refresh')->assertSuccessful();

        $this->assertSame($before, $record->fresh()->getAttributes());
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame($auditCount, AuditLog::query()->count());
        Notification::assertNothingSent();
    }

    public function test_empty_widget_and_overdue_filter_order_and_limit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-27 12:00:00', config('app.timezone')));
        Livewire::withoutLazyLoading()->test(OverdueAccounts::class)->assertSuccessful()->assertCountTableRecords(0);
        $rows = collect(range(1, 12))->map(fn (int $days) => $this->obligation(today()->subDays($days)->toDateString()));
        $paid = $this->obligation('2026-01-01', 'Paid');
        $pending = $this->obligation('2026-01-02', 'Pending');
        $expected = $rows->sortBy('due_date')->values()->take(10);

        $widget = Livewire::withoutLazyLoading()->test(OverdueAccounts::class)->assertSuccessful()
            ->assertCanSeeTableRecords($expected, inOrder: true)
            ->assertCanNotSeeTableRecords([$paid, $pending, ...$rows->sortBy('due_date')->values()->skip(10)]);
        $this->assertCount(10, $widget->instance()->getTableRecords());
    }

    private function obligation(string $due, string $status = 'Overdue'): DuesObligation
    {
        $resident = User::factory()->create(['account_status' => 'Active']);
        $resident->assignRole('homeowner');
        $owner = $resident->homeowner()->create([
            'phase' => 'Southville Phase I', 'phase_suffix' => 'A', 'block' => '1', 'lot' => (string) $resident->id,
            'ownership_type' => 'Owner', 'residency_date' => '2020-01-01', 'status' => 'Active',
        ]);
        $setting = DuesSetting::query()->create(['name' => 'Synthetic overdue dues', 'amount' => '100.00',
            'frequency' => 'Monthly', 'starts_on' => '2024-01-01', 'is_active' => true]);

        return DuesObligation::query()->create([
            'homeowner_id' => $owner->id, 'dues_setting_id' => $setting->id,
            'billing_year' => (int) substr($due, 0, 4), 'billing_month' => (int) substr($due, 5, 2),
            'due_date' => $due, 'amount_due' => '100.00', 'penalty_amount' => '0.00', 'amount_paid' => '0.00', 'status' => $status,
        ]);
    }
}
