<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Dues\BulkMonthlyBilling;
use App\Actions\Dues\DeleteDuesSetting;
use App\Actions\Dues\GenerateSettingObligations;
use App\Actions\Dues\PrepareMonthlyAssessment;
use App\Filament\Pages\AnnualDues;
use App\Models\AuditLog;
use App\Models\BulkBillingRun;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\Homeowner;
use App\Models\User;
use App\Services\AnnualDuesSummary;
use App\Services\CertificateDuesEligibility;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BulkMonthlyBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private DuesSetting $setting;

    private BulkMonthlyBilling $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 11, 26, 10, 0, 0, 'Asia/Manila'));
        $this->seed(RolesAndPermissionsSeeder::class);
        Notification::fake();
        Http::preventStrayRequests();
        $this->admin = User::factory()->create(['account_status' => 'Active']);
        $this->admin->assignRole('hoa_admin');
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');
        $this->setting = DuesSetting::create(['name' => 'Synthetic monthly', 'amount' => '100.00', 'frequency' => 'Monthly',
            'due_day' => 31, 'starts_on' => '2026-01-01', 'is_active' => true]);
        $this->billing = app(BulkMonthlyBilling::class);
    }

    public function test_preview_is_read_only_for_finance_and_year_range_creates_twelve_monthly_bills_once(): void
    {
        $owner = $this->owner(1);
        $this->owner(1, 'Co-owner');
        $this->owner(1, 'Tenant');
        $run = $this->preview(1, 12);
        $this->assertSame(12, $run->items()->where('status', 'Ready')->count());
        $this->assertDatabaseCount('dues_obligations', 0);
        $this->assertSame('protected', app(DeleteDuesSetting::class)->handle($this->setting, $this->admin));
        $this->assertFalse($this->admin->can('delete', $this->setting));
        $this->assertSame('2026-02-28', $run->items()->where('billing_month', 2)->first()->due_date->toDateString());
        $this->billing->confirm($run, $this->admin);
        $this->billing->confirm($run, $this->admin);
        $this->billing->process($run, $this->admin);
        $this->assertSame('Completed', $run->fresh()->status);
        $this->assertDatabaseCount('dues_obligations', 12);
        $this->assertSame('1200.00', app(AnnualDuesSummary::class)->forResident($owner, 2026)['totals']['charges']);
        $again = $this->preview(1, 12);
        $this->assertSame(12, $again->items()->where('status', 'Existing')->count());
        $this->billing->confirm($again, $this->admin);
        $this->billing->process($again, $this->admin);
        $this->assertDatabaseCount('dues_obligations', 12);
        $this->assertSame(1, AuditLog::where('action', 'Dues.bulk_billing_started')->where('auditable_id', $run->id)->count());
        $this->assertSame(1, AuditLog::where('action', 'Dues.bulk_billing_completed')->where('auditable_id', $run->id)->count());
        Notification::assertNothingSent();
    }

    public function test_chunks_resume_and_overlapping_runs_skip_already_created_bills(): void
    {
        $this->owner(1);
        $this->owner(2);
        $first = $this->preview(1, 12);
        $second = $this->preview(1, 12);
        $this->billing->confirm($first, $this->admin);
        $this->billing->confirm($second, $this->admin);
        $this->billing->process($first, $this->admin);
        $this->assertSame(20, $first->items()->where('status', 'Created')->count());
        $this->assertSame('Running', $first->fresh()->status);
        $this->billing->process($second, $this->admin);
        $this->billing->process($second, $this->admin);
        $this->billing->process($first->fresh(), $this->admin);
        $this->assertDatabaseCount('dues_obligations', 24);
        $this->assertSame('Completed', $first->fresh()->status);
        $this->assertSame('Completed', $second->fresh()->status);
    }

    public function test_exclusions_and_schedule_boundaries_are_disclosed(): void
    {
        $this->owner(1);
        $this->owner(2, status: 'Inactive');
        $this->owner(3, 'Tenant');
        $archived = $this->owner(4);
        $archived->delete();
        $this->setting->update(['starts_on' => '2026-03-01', 'ends_on' => '2026-10-31']);
        $run = $this->preview(1, 12);
        $this->assertSame(8, $run->items()->where('status', 'Ready')->count());
        $this->assertSame(40, $run->items()->where('status', 'Skipped')->count());
        $this->assertSame(4, $run->items()->distinct()->count('property_key'));
    }

    public function test_changed_schedule_pauses_remaining_items_without_repricing(): void
    {
        $this->owner(1);
        $this->owner(2);
        $run = $this->preview(1, 12);
        $this->billing->confirm($run, $this->admin);
        $this->billing->process($run, $this->admin);
        $this->setting->update(['amount' => '200.00']);
        $this->billing->process($run, $this->admin);
        $this->assertSame('Paused', $run->fresh()->status);
        $this->assertSame(20, DuesObligation::count());
        $this->assertSame(['100.00'], DuesObligation::distinct()->pluck('amount_due')->all());
    }

    public function test_changed_property_is_skipped_and_cancelled_obligations_remain_intact(): void
    {
        $owner = $this->owner(1);
        $bill = app(PrepareMonthlyAssessment::class)->handle(['homeowner_id' => $owner->id, 'dues_setting_id' => $this->setting->id,
            'billing_year' => 2026, 'billing_month' => 11], $this->admin);
        $bill->update(['status' => 'Cancelled']);
        $before = $bill->fresh()->getAttributes();
        $run = $this->preview(11, 12);
        $this->billing->confirm($run, $this->admin);
        $owner->update(['status' => 'Inactive']);
        $this->billing->process($run, $this->admin);
        $this->assertSame(1, $run->items()->where('status', 'Existing')->count());
        $this->assertSame(1, $run->items()->where('status', 'Skipped')->count());
        $this->assertSame($before, $bill->fresh()->getAttributes());
        $this->assertDatabaseCount('dues_obligations', 1);
    }

    public function test_existing_manual_and_scheduled_generation_are_idempotent_with_bulk(): void
    {
        $owner = $this->owner(1);
        $run = $this->preview(11, 11);
        $this->billing->confirm($run, $this->admin);
        $this->assertSame(1, app(GenerateSettingObligations::class)->handle($this->setting, CarbonImmutable::create(2026, 11, 1)));
        $this->billing->process($run, $this->admin);
        $this->assertSame(1, $run->items()->where('status', 'Existing')->count());
        app(PrepareMonthlyAssessment::class)->handle(['homeowner_id' => $owner->id, 'dues_setting_id' => $this->setting->id,
            'billing_year' => 2026, 'billing_month' => 11], $this->admin);
        $this->assertDatabaseCount('dues_obligations', 1);
    }

    public function test_invalid_periods_and_revoked_permissions_are_rejected(): void
    {
        foreach ([['billing_year' => 2025], ['start_month' => 12, 'end_month' => 1], ['start_month' => 0]] as $override) {
            try {
                $this->billing->preview([...$this->input(1, 12), ...$override], $this->admin);
                $this->fail('Invalid period must fail.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('bulk_billing_runs', 0);
            }
        }
        $this->owner(1);
        $run = $this->preview(11, 11);
        $staff = User::factory()->create(['account_status' => 'Active']);
        $staff->assignRole('hoa_staff');
        $this->billing->authorize($staff);
        try {
            $this->billing->confirm($run, $staff);
            $this->fail('Another staff member cannot confirm this run.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
        $this->billing->confirm($run, $this->admin);
        $this->admin->forceFill(['account_status' => 'Inactive'])->save();
        try {
            $this->billing->process($run, $this->admin);
            $this->fail('Inactive user must be denied.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('dues_obligations', 0);
        }
    }

    public function test_actual_page_actions_preview_confirm_search_and_resume(): void
    {
        $this->owner(1);
        $page = Livewire::test(AnnualDues::class)
            ->callAction('previewBulkBilling', $this->input(11, 12))->assertHasNoActionErrors();
        $run = BulkBillingRun::sole();
        $page->assertSet('billingRunId', $run->id)->assertSee('Confirm and issue monthly bills')
            ->callAction('confirmBulkBilling')->assertHasNoActionErrors();
        $this->assertDatabaseCount('dues_obligations', 2);
        $page->set('billingSearch', 'no matching property')->assertSee('No matching billing properties.');
        Livewire::test(AnnualDues::class)->call('openBillingRun', $run->id)->assertSet('billingRunId', $run->id);
    }

    public function test_failed_item_rolls_back_and_is_reported_without_losing_other_items(): void
    {
        $this->owner(1);
        $run = $this->preview(11, 12);
        DuesObligation::creating(function ($bill): void {
            if ((int) $bill->billing_month === 11) {
                throw new \RuntimeException('Synthetic write failure');
            }
        });
        $this->billing->confirm($run, $this->admin);
        $this->billing->process($run, $this->admin);
        $this->assertSame(1, $run->items()->where('status', 'Failed')->count());
        $this->assertSame(1, $run->items()->where('status', 'Created')->count());
        $this->assertDatabaseCount('dues_obligations', 1);
    }

    public function test_future_month_does_not_invent_overdue_eligibility_or_notify_and_resident_cannot_issue(): void
    {
        $owner = $this->owner(1);
        $run = $this->preview(12, 12);
        $this->billing->confirm($run, $this->admin);
        $this->billing->process($run, $this->admin);
        $this->assertSame('eligible', app(CertificateDuesEligibility::class)->inspect($owner)['state']);
        try {
            $this->billing->preview($this->input(12, 12), $owner->user);
            $this->fail('Residents cannot issue billing.');
        } catch (AuthorizationException) {
            $this->assertDatabaseCount('bulk_billing_runs', 1);
        }
        Notification::assertNothingSent();
    }

    public function test_staff_can_issue_their_own_preview_and_used_tracking_refuses_schema_rollback(): void
    {
        $this->owner(1);
        $staff = User::factory()->create(['account_status' => 'Active']);
        $staff->assignRole('hoa_staff');
        $run = $this->billing->preview($this->input(11, 11), $staff);
        $this->billing->confirm($run, $staff);
        $this->billing->process($run, $staff);
        $this->assertSame('Completed', $run->fresh()->status);
        $migration = require database_path('migrations/2026_11_26_000001_create_bulk_billing_runs.php');
        try {
            $migration->down();
            $this->fail('Used tracking must not be removed.');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('bulk_billing_runs', 1);
            $this->assertDatabaseCount('dues_obligations', 1);
        }
    }

    public function test_additive_tracking_upgrade_preserves_existing_obligations(): void
    {
        $owner = $this->owner(1);
        $bill = app(PrepareMonthlyAssessment::class)->handle(['homeowner_id' => $owner->id, 'dues_setting_id' => $this->setting->id,
            'billing_year' => 2026, 'billing_month' => 11], $this->admin);
        $before = $bill->fresh()->getAttributes();
        $migration = require database_path('migrations/2026_11_26_000001_create_bulk_billing_runs.php');
        $migration->down();
        $migration->up();
        $this->assertSame($before, $bill->fresh()->getAttributes());
        $this->assertModelExists($this->setting);
        $this->assertDatabaseCount('bulk_billing_runs', 0);
        $this->assertDatabaseCount('bulk_billing_items', 0);
    }

    public function test_rate_change_before_confirmation_requires_new_preview(): void
    {
        $this->owner(1);
        $run = $this->preview(11, 12);
        $this->setting->update(['amount' => '150.00']);
        try {
            $this->billing->confirm($run, $this->admin);
            $this->fail('A stale preview must not be confirmed.');
        } catch (ValidationException) {
            $this->assertSame('Preview', $run->fresh()->status);
            $this->assertDatabaseCount('dues_obligations', 0);
            $this->assertSame('100.00', $run->items()->first()->amount);
        }
    }

    public function test_account_revoked_while_loading_locked_liability_cannot_issue_a_bill(): void
    {
        $this->owner(1);
        $run = $this->preview(11, 11);
        $this->billing->confirm($run, $this->admin);
        $revoked = false;
        Homeowner::retrieved(function () use (&$revoked): void {
            if (! $revoked) {
                $revoked = true;
                User::whereKey($this->admin->id)->update(['account_status' => 'Inactive']);
            }
        });
        try {
            $this->billing->process($run, $this->admin);
            $this->fail('Revoked access must abort the item transaction.');
        } catch (AuthorizationException) {
            $this->assertTrue($revoked);
            $this->assertDatabaseCount('dues_obligations', 0);
            $this->assertSame('Ready', $run->items()->first()->status);
        }
    }

    private function owner(int $lot, string $type = 'Owner', string $status = 'Active'): Homeowner
    {
        $user = User::factory()->create(['account_status' => 'Active']);
        $user->assignRole('homeowner');

        return Homeowner::create(['user_id' => $user->id, 'block' => '1', 'lot' => (string) $lot, 'phase' => 'Southville Phase I',
            'phase_suffix' => 'A', 'street' => 'Synthetic Street', 'residency_date' => '2020-01-01', 'ownership_type' => $type, 'status' => $status]);
    }

    private function input(int $start, int $end): array
    {
        return ['dues_setting_id' => $this->setting->id, 'billing_year' => 2026, 'start_month' => $start, 'end_month' => $end];
    }

    private function preview(int $start, int $end): BulkBillingRun
    {
        return $this->billing->preview($this->input($start, $end), $this->admin);
    }
}
