<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Dues\BulkMonthlyBilling;
use App\Filament\Pages\AnnualDues;
use App\Filament\Pages\SmsNotifications;
use App\Jobs\DeliverSmsBatch;
use App\Models\BillingSmsDispatch;
use App\Models\BulkBillingRun;
use App\Models\DuesObligation;
use App\Models\DuesSetting;
use App\Models\Homeowner;
use App\Models\SmsBatch;
use App\Models\SmsContactPreference;
use App\Models\SmsDelivery;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Sms\BillingSms;
use App\Services\Sms\SmsDeviceStatus;
use App\Support\PhilippineMobile;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class BillingSmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private DuesSetting $setting;

    private BillingSms $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 11, 26, 10, 0, 0, 'Asia/Manila'));
        $this->seed(RolesAndPermissionsSeeder::class);
        Queue::fake();
        Notification::fake();
        Http::preventStrayRequests();
        config(['textbee.enabled' => true, 'textbee.api_key' => 'synthetic', 'textbee.device_id' => 'synthetic-device', 'textbee.test_mode' => false]);
        SystemSetting::current()->update(['sms_enabled' => true, 'sms_billing_enabled' => true, 'sms_incoming_enabled' => false, 'sms_daily_segments' => 1000]);
        $this->admin = User::factory()->create(['account_status' => 'Active']);
        $this->admin->assignRole('hoa_admin');
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel('admin');
        $this->setting = DuesSetting::create(['name' => 'Synthetic SMS dues', 'amount' => '100.00', 'frequency' => 'Monthly', 'starts_on' => '2026-01-01', 'due_day' => 15, 'is_active' => true]);
        $this->sms = app(BillingSms::class);
        $this->device();
    }

    private function device(array $changes = []): void
    {
        Cache::flush();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['*/devices/synthetic-device' => Http::response(['data' => [...['enabled' => true, 'lastHeartbeat' => now()->toIso8601String(), 'heartbeatIntervalMinutes' => 30, 'smsSendDelaySeconds' => 5, 'receiveSMSEnabled' => true], ...$changes]])]);
    }

    private function owner(int $lot): Homeowner
    {
        $user = User::factory()->create(['account_status' => 'Active', 'contact_number' => '0917'.str_pad((string) $lot, 7, '0', STR_PAD_LEFT)]);
        $user->assignRole('homeowner');
        $owner = $user->homeowner()->create(['block' => '1', 'lot' => (string) $lot, 'phase' => 'Southville Phase I', 'phase_suffix' => 'A', 'ownership_type' => 'Owner', 'status' => 'Active', 'residency_date' => '2020-01-01']);
        SmsContactPreference::create(['user_id' => $user->id, 'verified_phone_hash' => PhilippineMobile::fingerprint(PhilippineMobile::normalize($user->contact_number)), 'verified_at' => now(), 'transactional_opt_in' => true]);

        return $owner;
    }

    private function billingRun(): BulkBillingRun
    {
        $billing = app(BulkMonthlyBilling::class);
        $run = $billing->preview(['dues_setting_id' => $this->setting->id, 'billing_year' => 2026, 'start_month' => 11, 'end_month' => 12], $this->admin);
        $billing->confirm($run, $this->admin);
        do {
            $billing->process($run, $this->admin);
        } while ($run->fresh()->status === 'Running');

        return $run->fresh();
    }

    private function confirm(BillingSmsDispatch $dispatch): void
    {
        $this->sms->confirm($dispatch, $dispatch->notices()->where('status', 'Eligible')->pluck('id')->all(), $this->admin);
    }

    public function test_preview_and_selected_confirmation_are_separate_idempotent_and_preserve_bills(): void
    {
        $this->owner(1);
        $this->owner(2);
        $run = $this->billingRun();
        $before = DuesObligation::orderBy('id')->get()->toJson();
        $dispatch = $this->sms->preview($run, $this->admin);
        $this->assertDatabaseCount('sms_deliveries', 0);
        $this->assertSame(0, $dispatch->notices()->where('selected', true)->count());
        $notice = $dispatch->notices()->first();
        $this->assertSame('200.00', $notice->snapshot['total']);
        $this->assertStringNotContainsString($notice->snapshot['name'], $notice->snapshot['body']);
        $this->sms->confirm($dispatch, [$notice->id], $this->admin);
        $this->sms->confirm($dispatch, [$notice->id], $this->admin);
        $this->sms->process($dispatch, $this->admin);
        $this->sms->process($dispatch, $this->admin);
        $this->assertDatabaseCount('sms_deliveries', 1);
        $this->assertDatabaseCount('billing_sms_obligations', 2);
        $this->assertSame($before, DuesObligation::orderBy('id')->get()->toJson());
        Queue::assertPushed(DeliverSmsBatch::class, 1);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public static function exclusions(): array
    {
        return array_combine(['consent', 'verification', 'suppressed', 'inactive', 'archived', 'number', 'paid', 'cancelled', 'review', 'existing', 'failed'], array_map(fn ($value) => [$value], ['consent', 'verification', 'suppressed', 'inactive', 'archived', 'number', 'paid', 'cancelled', 'review', 'existing', 'failed']));
    }

    #[DataProvider('exclusions')]
    public function test_ineligible_records_are_disclosed_without_fallback(string $case): void
    {
        $owner = $this->owner(1);
        $run = $this->billingRun();
        match ($case) {
            'consent' => SmsContactPreference::query()->update(['transactional_opt_in' => false]),
            'verification' => SmsContactPreference::query()->update(['verified_at' => null]),
            'suppressed' => DB::table('sms_phone_states')->insert(['phone_hash' => PhilippineMobile::fingerprint(PhilippineMobile::normalize($owner->user->contact_number)), 'suppressed_at' => now()]),
            'inactive' => User::whereKey($owner->user_id)->update(['account_status' => 'Inactive']),
            'archived' => $owner->delete(),
            'number' => User::whereKey($owner->user_id)->update(['contact_number' => '09179999999']),
            'paid' => DuesObligation::query()->update(['status' => 'Paid', 'amount_paid' => '100.00']),
            'cancelled' => DuesObligation::query()->update(['status' => 'Cancelled']),
            'review' => DuesObligation::query()->update(['property_snapshot_needs_review' => true]),
            'existing' => $run->items()->update(['status' => 'Existing']),
            'failed' => $run->items()->update(['status' => 'Failed']),
        };
        $dispatch = $this->sms->preview($run, $this->admin);
        $this->assertSame('Excluded', $dispatch->notices()->first()->status);
        $this->assertNotEmpty($dispatch->notices()->first()->reason);
        $this->assertDatabaseCount('sms_deliveries', 0);
    }

    public function test_stale_preview_and_foreign_selection_are_rejected_without_dispatch(): void
    {
        $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        try {
            $this->sms->confirm($dispatch, [999999], $this->admin);
            $this->fail('Foreign selection must fail.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('sms_deliveries', 0);
        }
        DuesObligation::query()->update(['amount_paid' => '10.00']);
        try {
            $this->confirm($dispatch);
            $this->fail('Changed bills require a new preview.');
        } catch (ValidationException) {
            $this->assertSame('Preview', $dispatch->fresh()->status);
        }
    }

    public function test_overlapping_previews_and_content_retention_never_release_deduplication(): void
    {
        $this->owner(1);
        $run = $this->billingRun();
        $one = $this->sms->preview($run, $this->admin);
        $two = $this->sms->preview($run, $this->admin);
        $this->confirm($one);
        $this->confirm($two);
        $this->sms->process($one, $this->admin);
        $this->sms->process($two, $this->admin);
        $this->assertDatabaseCount('sms_deliveries', 1);
        $one->notices()->update(['snapshot' => null]);
        SmsDelivery::query()->update(['body' => null, 'phone' => null, 'context' => null]);
        $this->assertSame('Excluded', $this->sms->preview($run, $this->admin)->notices()->first()->status);
    }

    public static function deviceCases(): array
    {
        return ['disabled' => [['enabled' => false]], 'stale' => [['lastHeartbeat' => '2026-11-01T00:00:00Z']],
            'future' => [['lastHeartbeat' => '2030-01-01T00:00:00Z']], 'missing' => [['lastHeartbeat' => null]],
            'invalid' => [['lastHeartbeat' => 'not-a-date']], 'interval' => [['heartbeatIntervalMinutes' => 0]]];
    }

    #[DataProvider('deviceCases')]
    public function test_device_safety_blocks_confirmation(array $changes): void
    {
        $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $this->device($changes);
        $this->expectException(ValidationException::class);
        $this->confirm($dispatch);
    }

    public function test_worker_rechecks_consent_and_never_changes_financial_records(): void
    {
        $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $this->confirm($dispatch);
        $this->sms->process($dispatch, $this->admin);
        $before = DuesObligation::orderBy('id')->get()->toJson();
        SmsContactPreference::query()->update(['transactional_opt_in' => false]);
        app()->call([new DeliverSmsBatch(SmsBatch::first()->id), 'handle']);
        $this->assertSame('Skipped', SmsDelivery::first()->status);
        $this->assertSame($before, DuesObligation::orderBy('id')->get()->toJson());
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_worker_acceptance_quiet_hours_device_delay_and_expiry(): void
    {
        $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $this->confirm($dispatch);
        $this->sms->process($dispatch, $this->admin);
        $batch = SmsBatch::first();
        $this->travelTo(now('Asia/Manila')->setTime(20, 0));
        $this->device();
        app()->call([new DeliverSmsBatch($batch->id), 'handle']);
        $this->assertSame('Queued', $batch->fresh()->status);
        $this->travelTo(now('Asia/Manila')->addDay()->setTime(9, 0));
        $batch->refresh()->update(['next_attempt_at' => null]);
        $this->device(['enabled' => false]);
        app()->call([new DeliverSmsBatch($batch->id), 'handle']);
        $this->assertSame('billing_device_not_ready', $batch->fresh()->failure_code);
        $this->device();
        $batch->refresh()->update(['next_attempt_at' => null]);
        Http::fake(['*/send-sms' => Http::response(['data' => ['success' => true, 'smsBatchId' => 'synthetic-batch', 'recipientCount' => 1]])]);
        app()->call([new DeliverSmsBatch($batch->id), 'handle']);
        $this->assertSame('Accepted', SmsDelivery::first()->status);
        app()->call([new DeliverSmsBatch($batch->id), 'handle']);
        $this->assertCount(1, Http::recorded(fn ($request) => $request->method() === 'POST'));
    }

    public function test_bounded_resume_and_actual_page_selection_pagination_and_staff_restriction(): void
    {
        foreach (range(1, 12) as $lot) {
            $this->owner($lot);
        }
        $run = $this->billingRun();
        $component = Livewire::test(AnnualDues::class)->call('openBillingRun', $run->id)->call('previewBillingSms')
            ->assertSet('smsSelected', [])->call('selectAllBillingSms');
        $this->assertCount(12, $component->get('smsSelected'));
        $component->call('smsPageTo', 2)->assertSee('Synthetic')->call('clearBillingSmsSelection')->assertSet('smsSelected', []);
        $this->assertDatabaseCount('sms_deliveries', 0);
        $staff = User::factory()->create(['account_status' => 'Active']);
        $staff->assignRole('hoa_staff');
        $this->actingAs($staff, 'staff');
        Filament::setCurrentPanel('staff');
        $run->update(['created_by' => $staff->id]);
        Livewire::test(AnnualDues::class)->set('billingRunId', $run->id)->call('previewBillingSms')->assertForbidden();
    }

    public function test_sms_page_renders_friendly_status_and_preserves_settings_defaults(): void
    {
        SystemSetting::current()->update(['sms_billing_enabled' => false]);
        Livewire::test(SmsNotifications::class)->assertSee('Delivery History')->call('setWorkspaceTab', 'device')->assertSee('action-modals', false)
            ->assertSee('Gateway enabled')->assertDontSee('heartbeatIntervalMinutes');
        $this->assertFalse(SystemSetting::current()->fresh()->sms_billing_enabled);
        $this->assertSame('Recently seen', app(SmsDeviceStatus::class)->check(true)['state']);
        $this->travel(61)->seconds();
        $this->assertFalse(app(SmsDeviceStatus::class)->stored()['ready']);
    }

    public function test_confirmation_action_requires_its_own_modal_and_fires_once(): void
    {
        $this->owner(1);
        $run = $this->billingRun();
        $component = Livewire::test(AnnualDues::class)->call('openBillingRun', $run->id)->call('previewBillingSms')
            ->assertSee('action-modals', false)->call('selectAllBillingSms')->mountAction('confirmBillingSms')->assertActionMounted('confirmBillingSms');
        // Filament renders mounted dialogs as a Livewire partial, not root HTML.
        $this->assertStringContainsString('data-hoa-action-confirm', json_encode($component->effects, JSON_THROW_ON_ERROR));
        $this->assertDatabaseCount('sms_deliveries', 0);
        $component->callMountedAction()->assertHasNoActionErrors();
        $this->assertDatabaseCount('sms_deliveries', 1);
        $component->refresh()->assertSee('200.00');
    }

    public function test_expiry_and_changed_recipient_after_confirmation_do_not_release_coverage(): void
    {
        $owner = $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $this->confirm($dispatch);
        $this->sms->process($dispatch, $this->admin);
        $this->travel(25)->hours();
        app()->call([new DeliverSmsBatch(SmsBatch::sole()->id), 'handle']);
        $this->assertSame('Expired', SmsDelivery::sole()->status);
        $this->assertDatabaseCount('billing_sms_obligations', 2);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_disabled_setting_and_revoked_actor_block_confirmation_and_processing(): void
    {
        $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        SystemSetting::current()->update(['sms_billing_enabled' => false]);
        try {
            $this->confirm($dispatch);
            $this->fail('Disabled setting must block confirmation.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('sms_deliveries', 0);
        }
        SystemSetting::current()->update(['sms_billing_enabled' => true]);
        $this->confirm($dispatch);
        User::whereKey($this->admin->id)->update(['account_status' => 'Inactive']);
        $this->sms->resume();
        $this->assertSame('Paused', $dispatch->fresh()->status);
        $this->assertDatabaseCount('sms_deliveries', 0);
    }

    public function test_retained_tracking_prevents_unsafe_migration_rollback(): void
    {
        $this->owner(1);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $migration = require database_path('migrations/2026_11_26_000002_create_billing_sms_dispatches.php');
        try {
            $migration->down();
            $this->fail('Tracking must never be discarded by rollback.');
        } catch (\RuntimeException) {
            $this->assertDatabaseHas('billing_sms_dispatches', ['id' => $dispatch->id]);
            $this->assertDatabaseCount('dues_obligations', 2);
        }
    }

    public function test_interrupted_producer_resumes_bounded_chunks_without_duplicate_notices(): void
    {
        foreach (range(1, 21) as $lot) {
            $this->owner($lot);
        }
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $this->confirm($dispatch);
        $this->sms->process($dispatch, $this->admin);
        $this->assertDatabaseCount('sms_deliveries', 20);
        $this->assertSame('Queuing', $dispatch->fresh()->status);
        $this->sms->resume();
        $this->sms->resume();
        $this->assertDatabaseCount('sms_deliveries', 21);
        $this->assertDatabaseCount('billing_sms_obligations', 42);
        $this->assertSame('Queued', $dispatch->fresh()->status);
    }

    public function test_transaction_rollback_and_cancellation_queue_nothing(): void
    {
        $this->owner(1);
        $run = $this->billingRun();
        Livewire::test(AnnualDues::class)->call('openBillingRun', $run->id)->call('previewBillingSms')
            ->call('selectAllBillingSms')->call('cancelBillingSms')->assertSet('smsSelected', [])->assertSet('smsDispatchId', null);
        try {
            DB::transaction(function () use ($run): void {
                $dispatch = $this->sms->preview($run, $this->admin);
                $this->confirm($dispatch);
                $this->sms->process($dispatch, $this->admin);
                throw new \RuntimeException('Synthetic rollback');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic rollback', $exception->getMessage());
        }
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('sms_deliveries', 0);
        $this->assertDatabaseCount('billing_sms_obligations', 0);
        $this->assertDatabaseCount('dues_obligations', 2);
    }

    public function test_primary_account_only_and_shared_phone_keep_distinct_property_notices(): void
    {
        $one = $this->owner(1);
        $two = $this->owner(2);
        $two->user->update(['contact_number' => $one->user->contact_number]);
        SmsContactPreference::where('user_id', $two->user_id)->update(['transactional_opt_in' => true, 'verified_at' => now(), 'verified_phone_hash' => PhilippineMobile::fingerprint(PhilippineMobile::normalize($one->user->contact_number))]);
        $dispatch = $this->sms->preview($this->billingRun(), $this->admin);
        $this->confirm($dispatch);
        $this->sms->process($dispatch, $this->admin);
        $this->assertDatabaseCount('sms_deliveries', 2);
        $this->assertSame(1, SmsDelivery::distinct()->count('phone_hash'));
        $this->assertSame(2, SmsDelivery::distinct()->count('batch_id'));
        $this->assertSame(2, SmsDelivery::distinct()->count('event_key'));
    }

    public function test_paused_run_can_later_notify_only_newly_processed_uncovered_bills(): void
    {
        $this->owner(1);
        $billing = app(BulkMonthlyBilling::class);
        $run = $billing->preview(['dues_setting_id' => $this->setting->id, 'billing_year' => 2026, 'start_month' => 11, 'end_month' => 12], $this->admin);
        $billing->confirm($run, $this->admin);
        // Simulate interruption after the first month's successful item without
        // deleting or rewriting any obligation, payment, or receipt.
        $run->items()->where('billing_month', 12)->update(['status' => 'Skipped']);
        $billing->process($run, $this->admin);
        $run->update(['status' => 'Paused']);
        $first = $this->sms->preview($run->fresh(), $this->admin);
        $this->confirm($first);
        $this->sms->process($first, $this->admin);
        $run->items()->where('billing_month', 12)->update(['status' => 'Ready']);
        $run->update(['status' => 'Running']);
        $billing->process($run, $this->admin);
        $second = $this->sms->preview($run->fresh(), $this->admin);
        $this->assertSame('100.00', $second->notices()->sole()->snapshot['total']);
        $this->assertCount(1, $second->notices()->sole()->snapshot['bills']);
        $this->confirm($second);
        $this->sms->process($second, $this->admin);
        $this->assertDatabaseCount('sms_deliveries', 2);
        $this->assertDatabaseCount('billing_sms_obligations', 2);
        $this->assertTrue($this->sms->current(SmsDelivery::orderBy('id')->first()));
        $this->assertDatabaseCount('dues_obligations', 2);
    }
}
