<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Certificates\ManageCertificateCollection;
use App\Jobs\DeliverWorkflowMail;
use App\Models\Certificate;
use App\Models\EmailDelivery;
use App\Models\SmsContactPreference;
use App\Models\SmsDelivery;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\CertificateReadyForPickup;
use App\Services\Sms\SmsEligibility;
use App\Services\WorkflowMail;
use App\Support\PhilippineMobile;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CertificatePickupNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Queue::fake();
        Notification::fake();
        config(['textbee.enabled' => true, 'textbee.connection' => 'database']);
        SystemSetting::current()->update(['certificate_notifications' => true, 'sms_enabled' => true, 'sms_certificate_enabled' => true]);
        $this->admin = User::factory()->create(['account_status' => 'Active']);
        $this->admin->assignRole('hoa_admin');
    }

    public function test_ready_for_pickup_queues_email_and_consenting_sms_once(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);

        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);

        $email = EmailDelivery::query()->where('type', 'CertificateReadyForPickup')->sole();
        $sms = SmsDelivery::query()->where('type', 'certificate')->sole();
        $this->assertSame('Queued', $email->status);
        $this->assertSame('Queued', $sms->status);
        $this->assertSame([$resident->id], $sms->user_ids);

        app()->call([new DeliverWorkflowMail($email->id), 'handle'], ['mail' => app(WorkflowMail::class)]);
        Notification::assertSentTo($resident, CertificateReadyForPickup::class);

        try {
            app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);
            $this->fail('A repeated readiness transition must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(1, EmailDelivery::query()->where('type', 'CertificateReadyForPickup')->count());
            $this->assertSame(1, SmsDelivery::query()->where('type', 'certificate')->count());
        }
    }

    public function test_sms_opt_out_does_not_block_eligible_email(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(false);

        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);

        $this->assertDatabaseHas('email_deliveries', ['user_id' => $resident->id, 'type' => 'CertificateReadyForPickup', 'status' => 'Queued']);
        $this->assertDatabaseHas('sms_deliveries', ['type' => 'certificate', 'status' => 'Skipped', 'failure_code' => 'recipient_unverified_or_ineligible']);
    }

    public function test_sms_setting_and_certificate_eligibility_are_respected(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);
        SystemSetting::current()->update(['sms_certificate_enabled' => false]);

        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);

        $this->assertSame(0, SmsDelivery::query()->where('type', 'certificate')->count());
        $this->assertDatabaseHas('email_deliveries', ['user_id' => $resident->id, 'type' => 'CertificateReadyForPickup']);
    }

    public function test_disabled_email_does_not_block_sms_and_collection_does_not_queue_another_notice(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);
        SystemSetting::current()->update(['certificate_notifications' => false]);
        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);
        $sms = SmsDelivery::where('type', 'certificate')->sole();
        $this->assertTrue(app(SmsEligibility::class)->current($sms));
        $this->assertDatabaseCount('email_deliveries', 0);

        app(ManageCertificateCollection::class)->handle($certificate->id, 'collect', $this->admin);
        $this->assertSame(1, SmsDelivery::where('type', 'certificate')->count());
        $this->assertFalse(app(SmsEligibility::class)->current($sms));
        $this->assertFalse((new CertificateReadyForPickup($certificate->id))->shouldSend($resident));
    }

    public function test_suppressed_sms_still_allows_email_and_queued_events_are_rechecked(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);
        DB::table('sms_phone_states')->insert([
            'phone_hash' => PhilippineMobile::fingerprint(PhilippineMobile::normalize($resident->contact_number)),
            'suppressed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);
        $this->assertDatabaseHas('sms_deliveries', ['type' => 'certificate', 'status' => 'Skipped']);
        $this->assertDatabaseHas('email_deliveries', ['type' => 'CertificateReadyForPickup', 'status' => 'Queued']);

        $certificate->refresh()->update(['status' => 'Revoked']);
        $email = EmailDelivery::where('type', 'CertificateReadyForPickup')->sole();
        (new DeliverWorkflowMail($email->id))->handle(app(WorkflowMail::class));
        $this->assertSame('Skipped', $email->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_invalid_and_unauthorized_transitions_create_no_delivery_intents(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);
        try {
            app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $resident);
            $this->fail('Residents must not mark certificates ready.');
        } catch (AuthorizationException) {
            $this->assertNull($certificate->fresh()->ready_for_pickup_at);
        }
        $certificate->update(['status' => 'Revoked']);
        try {
            app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);
            $this->fail('A revoked certificate must not be marked ready.');
        } catch (ValidationException) {
            $this->assertNull($certificate->fresh()->ready_for_pickup_at);
        }
        $this->assertDatabaseCount('email_deliveries', 0);
        $this->assertDatabaseCount('sms_deliveries', 0);
    }

    public function test_pickup_copy_is_localized_and_contains_only_the_portal_tracking_link(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);
        $resident->forceFill(['preferred_locale' => 'fil'])->save();
        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);
        $this->assertStringContainsString('Handa nang kunin', SmsDelivery::where('type', 'certificate')->sole()->body);
        app()->setLocale('fil');
        $mail = (new CertificateReadyForPickup($certificate->id))->toMail($resident);
        $this->assertSame('Handa nang kunin ang iyong sertipiko mula sa HOA', $mail->subject);
        $this->assertStringContainsString('/homeowner/service-requests', $mail->actionUrl);
    }

    public function test_unverified_email_and_smtp_failure_do_not_block_the_sms_channel(): void
    {
        [$resident, $certificate] = $this->residentAndCertificate(true);
        $resident->forceFill(['email_verified_at' => null])->save();
        app(ManageCertificateCollection::class)->handle($certificate->id, 'ready', $this->admin);
        $email = EmailDelivery::where('type', 'CertificateReadyForPickup')->sole();
        (new DeliverWorkflowMail($email->id))->handle(app(WorkflowMail::class));
        $this->assertSame('Skipped', $email->fresh()->status);
        $this->assertTrue(app(SmsEligibility::class)->current(SmsDelivery::where('type', 'certificate')->sole()));

        $resident->forceFill(['email_verified_at' => now()])->save();
        // Exercise the worker's SMTP failure path without calling an external transport.
        $email->refresh()->update(['status' => 'Queued']);
        Notification::shouldReceive('sendNow')->once()->andThrow(new \RuntimeException('Synthetic SMTP connection failure'));
        (new DeliverWorkflowMail($email->id))->handle(app(WorkflowMail::class));
        $this->assertSame('Uncertain', $email->fresh()->status);
        $this->assertDatabaseHas('sms_deliveries', ['type' => 'certificate', 'status' => 'Queued']);
        $this->assertNotNull($certificate->fresh()->ready_for_pickup_at);
    }

    /** @return array{User, Certificate} */
    private function residentAndCertificate(bool $consent): array
    {
        $resident = User::factory()->create(['account_status' => 'Active', 'contact_number' => '09171234567']);
        $resident->assignRole('homeowner');
        $homeowner = $resident->homeowner()->create([
            'house_number' => '10', 'street' => 'Notify Street', 'block' => '10', 'lot' => '10', 'phase' => 'Southville Phase I',
            'residency_date' => '2021-01-01', 'ownership_type' => 'Owner', 'status' => 'Active',
        ]);
        if ($consent) {
            SmsContactPreference::query()->create([
                'user_id' => $resident->id,
                'verified_phone_hash' => PhilippineMobile::fingerprint(PhilippineMobile::normalize($resident->contact_number)),
                'verified_at' => now(), 'transactional_opt_in' => true, 'announcement_opt_in' => false, 'consented_at' => now(),
                'consent_version' => 'test-v1',
            ]);
        }
        $certificate = Certificate::withoutEvents(fn (): Certificate => Certificate::query()->create([
            'homeowner_id' => $homeowner->id, 'certificate_number' => 'CERT-TEST-'.$resident->id,
            'type' => 'Certificate of Residency', 'status' => 'Issued', 'issued_at' => now(), 'issued_by' => $this->admin->id,
        ]));

        return [$resident->fresh(), $certificate];
    }
}
