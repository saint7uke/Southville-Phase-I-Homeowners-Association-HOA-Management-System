<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Certificate;
use App\Models\Complaint;
use App\Models\ContactMessage;
use App\Models\ServiceRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Notifications\CertificateIssued;
use App\Notifications\CertificateReadyForPickup;
use App\Notifications\OperationalAlert;
use App\Notifications\WorkflowStatusChanged;
use App\Services\Sms\WorkflowSms;
use App\Services\WorkflowMail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class WorkflowNotificationObserver
{
    public function created(Model $model): void
    {
        $settings = SystemSetting::current();

        if ($model instanceof Certificate && $settings->certificate_notifications) {
            app(WorkflowMail::class)->queue($model->homeowner()->with('user')->firstOrFail()->user, new CertificateIssued($model->id), 'certificate-issued:'.$model->id);

            return;
        }

        $alert = match (true) {
            $model instanceof Complaint && $settings->complaint_notifications => new OperationalAlert('New homeowner complaint', 'Complaint :reference: :subject', url('/staff/complaints'), ['reference' => $model->ticket_number, 'subject' => $model->subject], 'manage_complaints'),
            $model instanceof ServiceRequest && $settings->request_notifications => new OperationalAlert('New homeowner service request', 'Request :reference: :type', url('/staff/service-requests'), ['reference' => $model->ticket_number, 'type' => $model->request_type], 'manage_requests'),
            $model instanceof ContactMessage && $settings->contact_notifications => new OperationalAlert('New HOA inquiry', ':name: :subject', url('/staff/contact-messages'), ['name' => $model->name, 'subject' => $model->subject], 'manage_contact_messages'),
            default => null,
        };

        if ($alert !== null) {
            User::query()
                ->whereHas('roles', fn ($query) => $query->where('name', 'hoa_staff')->where('guard_name', 'web'))
                ->where('account_status', 'Active')
                ->each(function (User $user) use ($alert, $model): void {
                    if ($alert->recipientCanReceive($user)) {
                        app(WorkflowMail::class)->queue($user, $alert, 'created:'.get_class($model).':'.$model->id);
                    }
                });
        }
    }

    public function updated(Model $model): void
    {
        if ($model instanceof Certificate && $model->wasChanged('ready_for_pickup_at') && $model->ready_for_pickup_at !== null) {
            $this->certificateReadyForPickup($model);
        }

        if (! $model->wasChanged('status')) {
            return;
        }

        $settings = SystemSetting::current();
        if ($model instanceof Complaint && $settings->complaint_notifications) {
            $remarks = $model->getOriginal('status') === 'Resolved' && $model->status === 'Under Review'
                ? null
                : $model->admin_remarks;
            app(WorkflowMail::class)->queue($model->homeowner()->with('user')->firstOrFail()->user, new WorkflowStatusChanged('complaint', $model->ticket_number, $model->status, $remarks), 'complaint-status:'.$model->id.':'.Str::uuid());
        }
        if ($model instanceof ServiceRequest && $settings->request_notifications) {
            app(WorkflowMail::class)->queue($model->homeowner()->with('user')->firstOrFail()->user, new WorkflowStatusChanged('request', $model->ticket_number, $model->status, $model->admin_remarks), 'request-status:'.$model->id.':'.Str::uuid());
        }
    }

    private function certificateReadyForPickup(Certificate $certificate): void
    {
        $recipient = $certificate->homeowner()->with('user')->first()?->user;
        if (! $recipient) {
            return;
        }

        $settings = SystemSetting::current();
        if ($settings->certificate_notifications) {
            app(WorkflowMail::class)->queue($recipient, new CertificateReadyForPickup($certificate->id), 'certificate-ready-for-pickup:'.$certificate->id);
        }

        app(WorkflowSms::class)->queue('certificate', 'certificate-ready-for-pickup:'.$certificate->id, [$recipient], [
            'certificate_id' => $certificate->id,
        ]);
    }
}
