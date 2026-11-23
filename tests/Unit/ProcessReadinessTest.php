<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Tests\Support\ProcessReadiness;

final class ProcessReadinessTest extends TestCase
{
    public function test_already_buffered_readiness_does_not_wait_for_another_chunk(): void
    {
        $worker = new Process([PHP_BINARY, '-r', 'fwrite(STDOUT, "READY\n"); sleep(10);'], timeout: 15);
        $worker->start();
        try {
            $deadline = microtime(true) + 5;
            while (! str_contains($worker->getOutput(), "READY\n") && microtime(true) < $deadline) {
                usleep(20000);
            }
            $this->assertStringContainsString("READY\n", $worker->getOutput());
            $this->assertTrue(ProcessReadiness::wait($worker, timeout: 0.2));
        } finally {
            $worker->stop(0);
        }
    }

    public function test_readiness_can_arrive_in_separate_chunks(): void
    {
        $worker = new Process([PHP_BINARY, '-r', 'fwrite(STDOUT, "REA"); usleep(100000); fwrite(STDOUT, "DY\n"); sleep(10);'], timeout: 15);
        $worker->start();
        try {
            $this->assertTrue(ProcessReadiness::wait($worker, timeout: 5));
        } finally {
            $worker->stop(0);
        }
    }

    public function test_worker_exit_or_stderr_does_not_signal_readiness(): void
    {
        $worker = new Process([PHP_BINARY, '-r', 'fwrite(STDERR, "READY\n");'], timeout: 5);
        $worker->start();
        try {
            $this->assertFalse(ProcessReadiness::wait($worker, timeout: 1));
        } finally {
            $worker->stop(0);
        }
    }
}
