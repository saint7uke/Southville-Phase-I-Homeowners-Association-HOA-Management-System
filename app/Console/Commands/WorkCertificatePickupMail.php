<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\CertificatePickupMailQueue;
use App\Services\WorkflowMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

final class WorkCertificatePickupMail extends Command
{
    protected $signature = 'hoa:work-certificate-pickup-mail {--check : Read-only activation and eligible-queue check; do not recover or send}';

    protected $description = 'Recover and process only post-activation certificate pickup emails, never the default backlog';

    public function handle(CertificatePickupMailQueue $pickups, WorkflowMail $mail): int
    {
        $afterId = $pickups->afterId();
        if ($afterId === null) {
            $this->error('Pickup email processing is disabled: CERTIFICATE_PICKUP_MAIL_AFTER_ID must be a non-negative integer.');

            return self::FAILURE;
        }
        if ((int) config('queue.connections.database.retry_after') <= 60) {
            $this->error('The database queue retry_after must exceed the 60-second pickup worker timeout.');

            return self::FAILURE;
        }
        $this->info('Pickup queue: certificate-mail; delivery IDs above '.$afterId.'; eligible queued: '.$pickups->deliveries()->where('status', 'Queued')->count().'.');
        if ($this->option('check')) {
            return self::SUCCESS;
        }

        // Also protect direct Artisan runs. The private cron wrapper adds an OS process lock.
        $lock = Cache::lock('certificate-mail-worker', 180);
        if (! $lock->get()) {
            $this->info('Another pickup email worker is already running.');

            return self::SUCCESS;
        }

        try {
            $pickups->deliveries()->where('status', 'Sending')->where('started_at', '<', now()->subMinutes(15))
                ->update(['status' => 'Uncertain', 'failure_code' => 'worker_interrupted', 'updated_at' => now()]);

            foreach ($pickups->deliveries()->where('status', 'Queued')->orderBy('id')->limit(100)->get(['id']) as $delivery) {
                $mail->dispatch($delivery->id);
            }

            return $this->call('queue:work', [
                'connection' => 'database', '--queue' => CertificatePickupMailQueue::QUEUE,
                '--stop-when-empty' => true, '--tries' => 1, '--timeout' => 60,
                '--max-time' => 45, '--max-jobs' => 100, '--sleep' => 1,
            ]);
        } finally {
            $lock->release();
        }
    }
}
