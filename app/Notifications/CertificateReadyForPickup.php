<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Filament\Homeowner\Resources\ServiceRequests\ServiceRequestResource;
use App\Models\Certificate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class CertificateReadyForPickup extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $certificateId)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel = 'mail'): bool
    {
        if ($channel !== 'mail') {
            return false;
        }

        $certificate = Certificate::query()->find($this->certificateId);

        return $certificate !== null && $certificate->status === 'Issued'
            && ($certificate->expires_at === null || ! $certificate->expires_at->isPast())
            && $certificate->ready_for_pickup_at !== null && $certificate->collected_at === null
            && $certificate->homeowner?->user_id === $notifiable->id;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $certificate = Certificate::query()->with('homeowner')->findOrFail($this->certificateId);

        return (new MailMessage)
            ->subject(__('Your HOA certificate is ready for pickup'))
            ->greeting(__('Hello :name.', ['name' => $notifiable->full_name]))
            ->line(__(':type :number is ready for pickup at the HOA office.', ['type' => $certificate->type, 'number' => $certificate->certificate_number]))
            ->line(__('Please visit during posted office service hours. Bring any required identification for collection.'))
            ->action(__('Track certificate request'), ServiceRequestResource::getUrl('index', panel: 'homeowner'));
    }
}
