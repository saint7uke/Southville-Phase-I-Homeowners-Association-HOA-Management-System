<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\DeliverCertificatePickupMail;
use App\Jobs\DeliverWorkflowMail;
use App\Models\Certificate;
use App\Models\EmailDelivery;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\CertificateReadyForPickup;
use App\Notifications\RegistrationReceived;
use App\Services\CertificatePickupMailQueue;
use App\Services\WorkflowMail;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

// Real queue:work checks must not inherit a full PHPUnit process already above
// the production worker's 128 MB memory limit (Laravel exit code 12).
#[RunClassInSeparateProcess]
#[PreserveGlobalState(false)]
final class CertificatePickupWorkerTest extends TestCase
{
    use RefreshDatabase;

    private User $resident;

    private Certificate $certificate;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'certificate-mail.after_id' => 0]);
        Notification::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        SystemSetting::current()->update(['certificate_notifications' => true, 'sms_enabled' => false]);
        $this->resident = User::factory()->create(['account_status' => 'Active']);
        $this->resident->assignRole('homeowner');
        $homeowner = $this->resident->homeowner()->create([
            'house_number' => '1', 'street' => 'Worker Test', 'block' => '1', 'lot' => '1',
            'phase' => 'Southville Phase I', 'ownership_type' => 'Owner', 'residency_date' => '2020-01-01', 'status' => 'Active',
        ]);
        $this->certificate = Certificate::withoutEvents(fn (): Certificate => Certificate::create([
            'homeowner_id' => $homeowner->id, 'certificate_number' => 'CERT-WORKER-1',
            'type' => 'Certificate of Residency', 'status' => 'Issued',
            'issued_at' => now(), 'issued_by' => $this->resident->id,
        ]));
        $this->certificate->forceFill(['ready_for_pickup_at' => now()])->saveQuietly();
    }

    public static function invalidBoundaries(): array
    {
        return [[null], [''], [false], [true], [-1], ['-1'], ['1.5'], ['abc'], [' 1'], ['01'], ['999999999999999999999999999'], [[]]];
    }

    #[DataProvider('invalidBoundaries')]
    public function test_invalid_activation_fails_closed_without_queue_or_ledger_changes(mixed $boundary): void
    {
        config(['certificate-mail.after_id' => $boundary]);
        $delivery = $this->queuePickup();
        $this->assertNull(app(CertificatePickupMailQueue::class)->afterId());
        $this->assertDatabaseCount('jobs', 0);
        $this->artisan('hoa:work-certificate-pickup-mail')->assertFailed();
        (new DeliverCertificatePickupMail($delivery->id))->handle(app(WorkflowMail::class), app(CertificatePickupMailQueue::class));
        $this->assertSame('Queued', $delivery->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_old_pickup_and_other_queues_remain_unchanged_while_new_pickup_is_sent_once(): void
    {
        config(['certificate-mail.after_id' => null]);
        $old = $this->queuePickup('old');
        DeliverWorkflowMail::dispatch($old->id);
        $ordinary = app(WorkflowMail::class)->queue($this->resident, new RegistrationReceived, 'ordinary');
        DB::table('jobs')->insert(['queue' => 'sms', 'payload' => 'untouched-sms', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
        $baseline = DB::table('jobs')->orderBy('id')->get()->toJson();
        $oldAttributes = $old->fresh()->getAttributes();

        config(['certificate-mail.after_id' => (string) $ordinary->id]);
        app(WorkflowMail::class)->dispatch($old->id);
        $new = $this->queuePickup('new');
        $queued = DB::table('jobs')->where('queue', 'certificate-mail')->sole();
        $this->assertStringContainsString(DeliverCertificatePickupMail::class, json_decode($queued->payload)->displayName);
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();

        $this->assertSame($baseline, DB::table('jobs')->orderBy('id')->get()->toJson());
        $this->assertSame($oldAttributes, $old->fresh()->getAttributes());
        $this->assertSame('Queued', $ordinary->fresh()->status);
        $this->assertSame('Accepted', $new->fresh()->status);
        $this->assertSame(1, $new->fresh()->attempts);
        Notification::assertSentToTimes($this->resident, CertificateReadyForPickup::class, 1);
        Notification::assertNotSentTo($this->resident, RegistrationReceived::class);
    }

    public function test_dispatch_is_unique_after_commit_and_rollback_leaves_no_work(): void
    {
        DB::beginTransaction();
        $delivery = $this->queuePickup('commit');
        $this->assertDatabaseCount('jobs', 0);
        DB::commit();
        app(WorkflowMail::class)->dispatch($delivery->id);
        app(WorkflowMail::class)->dispatch($delivery->id);
        $this->assertDatabaseCount('jobs', 1);

        DB::beginTransaction();
        $rolledBack = $this->queuePickup('rollback');
        DB::rollBack();
        $this->assertDatabaseMissing('email_deliveries', ['id' => $rolledBack->id]);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        Notification::assertSentToTimes($this->resident, CertificateReadyForPickup::class, 1);
    }

    public function test_worker_recovers_only_scoped_queued_and_interrupted_deliveries(): void
    {
        config(['certificate-mail.after_id' => null]);
        $old = $this->queuePickup('old');
        $old->update(['status' => 'Sending', 'started_at' => now()->subMinutes(20)]);
        config(['certificate-mail.after_id' => $old->id]);
        // Simulate durable intents committed while dispatch was unavailable.
        config(['certificate-mail.after_id' => null]);
        $queued = $this->queuePickup('recover');
        $interrupted = $this->queuePickup('interrupted');
        $interrupted->update(['status' => 'Sending', 'started_at' => now()->subMinutes(16)]);
        $recent = $this->queuePickup('recent');
        $recent->update(['status' => 'Sending', 'started_at' => now()]);
        $failed = $this->queuePickup('failed');
        $failed->update(['status' => 'Failed']);
        $uncertain = $this->queuePickup('uncertain');
        $uncertain->update(['status' => 'Uncertain']);
        config(['certificate-mail.after_id' => $old->id]);

        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->assertSame('Sending', $old->fresh()->status);
        $this->assertSame('Accepted', $queued->fresh()->status);
        $this->assertSame('Uncertain', $interrupted->fresh()->status);
        $this->assertSame('worker_interrupted', $interrupted->fresh()->failure_code);
        $this->assertSame('Sending', $recent->fresh()->status);
        $this->assertSame('Failed', $failed->fresh()->status);
        $this->assertSame('Uncertain', $uncertain->fresh()->status);
        Notification::assertSentToTimes($this->resident, CertificateReadyForPickup::class, 1);
    }

    public static function ineligibleStates(): array
    {
        return [['disabled'], ['unverified'], ['inactive'], ['invalid-email'], ['collected'], ['revoked']];
    }

    #[DataProvider('ineligibleStates')]
    public function test_current_eligibility_is_rechecked_without_sending(string $state): void
    {
        $delivery = $this->queuePickup();
        match ($state) {
            'disabled' => SystemSetting::current()->update(['certificate_notifications' => false]),
            'unverified' => $this->resident->forceFill(['email_verified_at' => null])->saveQuietly(),
            'inactive' => $this->resident->forceFill(['account_status' => 'Inactive'])->saveQuietly(),
            'invalid-email' => $this->resident->forceFill(['email' => 'invalid'])->saveQuietly(),
            'collected' => $this->certificate->forceFill(['collected_at' => now()])->saveQuietly(),
            'revoked' => $this->certificate->forceFill(['status' => 'Revoked'])->saveQuietly(),
        };
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->assertSame('Skipped', $delivery->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_read_only_check_and_overlapping_worker_do_not_process_deliveries(): void
    {
        $delivery = $this->queuePickup();
        $baseline = DB::table('jobs')->get()->toJson();
        $this->artisan('hoa:work-certificate-pickup-mail', ['--check' => true])->assertSuccessful();
        $this->assertSame($baseline, DB::table('jobs')->get()->toJson());
        $lock = Cache::lock('certificate-mail-worker', 180);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('hoa:work-certificate-pickup-mail')->expectsOutput('Another pickup email worker is already running.')->assertSuccessful();
        } finally {
            $lock->release();
        }
        $this->assertSame('Queued', $delivery->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_timeout_configuration_is_validated_before_processing(): void
    {
        $this->queuePickup();
        config(['queue.connections.database.retry_after' => 60]);
        $this->artisan('hoa:work-certificate-pickup-mail')->assertFailed();
        $this->assertDatabaseCount('jobs', 1);
        Notification::assertNothingSent();
    }

    public function test_worker_passes_only_the_approved_queue_and_runtime_limits(): void
    {
        $worker = \Mockery::mock(Worker::class);
        $worker->shouldReceive('setName')->once()->andReturnSelf();
        $worker->shouldReceive('setCache')->once()->andReturnSelf();
        $worker->shouldReceive('daemon')->once()->with('database', 'certificate-mail', \Mockery::on(
            fn (WorkerOptions $options): bool => $options->stopWhenEmpty
                && $options->maxTries === 1 && $options->timeout === 60
                && $options->maxTime === 45 && $options->maxJobs === 100 && $options->sleep === 1
        ))->andReturn(0);
        $this->app->instance('queue.worker', $worker);
        $this->app->instance(Worker::class, $worker);
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
    }

    public function test_interrupted_job_is_uncertain_and_cannot_be_replayed(): void
    {
        $delivery = $this->queuePickup();
        $delivery->update(['status' => 'Sending', 'started_at' => now()]);
        $job = new DeliverCertificatePickupMail($delivery->id);
        $job->failed(new \RuntimeException('Synthetic interruption'));
        $this->assertSame('Uncertain', $delivery->fresh()->status);
        $this->assertSame('worker_interrupted', $delivery->fresh()->failure_code);
        $job->handle(app(WorkflowMail::class), app(CertificatePickupMailQueue::class));
        Notification::assertNothingSent();
    }

    public static function transportFailures(): array
    {
        return [[UnexpectedResponseException::class, 'Failed'], [\RuntimeException::class, 'Uncertain']];
    }

    #[DataProvider('transportFailures')]
    public function test_rejection_and_uncertain_results_are_not_automatically_retried(string $exception, string $status): void
    {
        $delivery = $this->queuePickup('transport-failure');
        Notification::shouldReceive('sendNow')->once()->andThrow(new $exception('Synthetic transport failure'));
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->assertSame($status, $delivery->fresh()->status);
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->assertSame(1, $delivery->fresh()->attempts);
    }

    public function test_dispatch_outage_keeps_intent_and_it_recovers_after_unique_lock_expiry(): void
    {
        config(['certificate-mail.after_id' => null]);
        $delivery = $this->queuePickup();
        config(['certificate-mail.after_id' => 0]);
        $bus = Bus::getFacadeRoot();
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('Synthetic queue outage'));
        app(WorkflowMail::class)->dispatch($delivery->id);
        $this->assertSame('Queued', $delivery->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
        Bus::swap($bus);
        $this->travel(16)->minutes();
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->assertSame('Accepted', $delivery->fresh()->status);
    }

    public function test_worker_obeys_job_limit_and_pickup_job_guards_other_types(): void
    {
        $ordinary = app(WorkflowMail::class)->queue($this->resident, new RegistrationReceived, 'not-pickup');
        (new DeliverCertificatePickupMail($ordinary->id))->handle(app(WorkflowMail::class), app(CertificatePickupMailQueue::class));
        $this->assertSame('Queued', $ordinary->fresh()->status);
        for ($i = 0; $i < 102; $i++) {
            $this->queuePickup('limit-'.$i);
        }
        $this->artisan('hoa:work-certificate-pickup-mail')->assertSuccessful();
        $this->assertSame(100, EmailDelivery::where('status', 'Accepted')->count());
        $this->assertSame(2, DB::table('jobs')->where('queue', 'certificate-mail')->count());
        $this->assertSame(1, DB::table('jobs')->where('queue', 'default')->count());
        $this->assertSame(60, (new DeliverCertificatePickupMail(1))->timeout);
        $this->assertSame(900, (new DeliverCertificatePickupMail(1))->uniqueFor);
        $this->assertSame(1, (new DeliverCertificatePickupMail(1))->tries);
    }

    private function queuePickup(string $event = 'one'): EmailDelivery
    {
        return app(WorkflowMail::class)->queue($this->resident, new CertificateReadyForPickup($this->certificate->id), 'pickup-worker:'.$event);
    }
}
