<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\IsolatedAuditEnvironment;
use RuntimeException;
use Tests\TestCase;

final class IsolatedAuditEnvironmentTest extends TestCase
{
    public function test_private_environment_directory_is_used_instead_of_the_workspace(): void
    {
        $directory = $this->directory();
        $application = $this->app;
        IsolatedAuditEnvironment::configure($application, $directory);
        $this->assertSame(realpath($directory), $application->environmentPath());
        $this->assertNotSame(base_path(), $application->environmentPath());
    }

    public function test_broad_or_unrelated_environment_paths_are_rejected(): void
    {
        foreach ([base_path(), sys_get_temp_dir(), $this->directory().'/missing'] as $directory) {
            try {
                IsolatedAuditEnvironment::configure($this->app, $directory);
                $this->fail('An unrelated environment path was accepted.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('Refusing', $exception->getMessage());
            }
        }
    }

    public function test_production_cannot_opt_in_to_a_diagnostic_environment(): void
    {
        $original = getenv('APP_ENV');
        $directory = $this->directory();
        putenv('APP_ENV=production');
        try {
            $this->expectException(RuntimeException::class);
            IsolatedAuditEnvironment::configure($this->app, $directory);
        } finally {
            $original === false ? putenv('APP_ENV') : putenv('APP_ENV='.$original);
        }
    }

    private function directory(): string
    {
        $directory = sys_get_temp_dir().'/hoa-native-audit-'.bin2hex(random_bytes(8)).'/environment';
        mkdir($directory, 0700, true);

        return $directory;
    }
}
