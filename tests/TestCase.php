<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\ParallelTesting;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Any provider interaction must be explicitly faked by the test.
        Http::preventStrayRequests();

        // Storage::fake() cleans its root. Independent PHPUnit commands must
        // not erase each other's synthetic files while sharing this worktree.
        // Preserve the token supplied by an actual Laravel parallel runner.
        if (! ParallelTesting::token()) {
            ParallelTesting::resolveTokenUsing(fn (): string => 'process-'.getmypid());
        }

        // Tests which do not explicitly fake a disk must still never write to
        // the application's real private documents or public uploads.
        $root = storage_path('framework/testing/audit-process-'.getmypid());
        config()->set('filesystems.disks.local.root', $root.'/private');
        config()->set('filesystems.disks.public.root', $root.'/public');
    }
}
