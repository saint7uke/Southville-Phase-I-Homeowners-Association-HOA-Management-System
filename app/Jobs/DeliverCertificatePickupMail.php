<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\CertificatePickupMailQueue;
use App\Services\WorkflowMail;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverCertificatePickupMail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $deliveryId)
    {
        $this->onConnection('database');
        $this->onQueue(CertificatePickupMailQueue::QUEUE);
    }

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(WorkflowMail $mail, CertificatePickupMailQueue $pickups): void
    {
        if (! $pickups->deliveries()->whereKey($this->deliveryId)->where('status', 'Queued')->exists()) {
            return;
        }

        (new DeliverWorkflowMail($this->deliveryId))->handle($mail);
    }

    public function failed(?\Throwable $exception): void
    {
        if (app(CertificatePickupMailQueue::class)->deliveries()->whereKey($this->deliveryId)->exists()) {
            (new DeliverWorkflowMail($this->deliveryId))->failed($exception);
        }
    }
}
