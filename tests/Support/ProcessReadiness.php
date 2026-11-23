<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Process\Process;

final class ProcessReadiness
{
    public static function wait(Process $process, string $token = "READY\n", float $timeout = 20): bool
    {
        $deadline = microtime(true) + $timeout;
        do {
            // waitUntil() can consume READY during its initial Windows status
            // update before installing the callback. Also tolerate split reads.
            if (str_contains($process->getOutput(), $token)) {
                return $process->isRunning();
            }
            if (! $process->isRunning()) {
                return false;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);

        return false;
    }
}
