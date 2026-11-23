<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Foundation\Application;
use RuntimeException;

final class IsolatedAuditEnvironment
{
    public static function configure(Application $application, string $directory): void
    {
        $resolved = realpath($directory);
        $temporary = realpath(sys_get_temp_dir());
        $run = $resolved === false ? '' : dirname($resolved);
        if (! in_array(PHP_SAPI, ['cli', 'cli-server'], true)
            || ! in_array(getenv('APP_ENV'), ['testing', 'local'], true)
            || ! $resolved || ! $temporary || basename($resolved) !== 'environment'
            || dirname($run) !== $temporary
            || preg_match('/^hoa-(?:native-audit|alert-browser-interface)-[A-Za-z0-9]+$/', basename($run)) !== 1
            || is_link($directory) || is_link($run)) {
            throw new RuntimeException('Refusing an environment directory outside a disposable diagnostic runtime.');
        }

        $application->useEnvironmentPath($resolved);
        // Laravel's default absolute-cache prefixes omit Windows drive paths.
        // Scope the extra prefix to this validated, disposable runtime only.
        if (preg_match('/^([A-Za-z]:)[\\\\\/]/', $resolved, $drive) === 1) {
            $application->addAbsoluteCachePathPrefix($drive[1]);
        }
    }
}
