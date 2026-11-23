<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ProductionReadinessTest extends TestCase
{
    public function test_local_configuration_fails_closed_without_operational_attestations(): void
    {
        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
        $output = Artisan::output();
        $this->assertStringContainsString('"ready": false', $output);
        $this->assertStringContainsString('"security_incident_closed": false', $output);
    }

    public function test_complete_production_configuration_passes_the_gate(): void
    {
        $this->configureProduction();

        $this->assertSame(0, Artisan::call('hoa:release-check', ['--json' => true]));
        $this->assertStringContainsString('"ready": true', Artisan::output());
    }

    #[DataProvider('unsafeStorageConfigurations')]
    public function test_unsafe_storage_cannot_pass_even_with_attestations(array $changes): void
    {
        $this->configureProduction();
        config()->set($changes);

        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
        $this->assertFalse(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR)['ready']);
    }

    public static function unsafeStorageConfigurations(): array
    {
        return [
            'undefined default disk' => [['filesystems.default' => 'missing']],
            'public default disk' => [['filesystems.default' => 'public']],
            'served local documents' => [['filesystems.disks.local.serve' => true]],
            'public local visibility' => [['filesystems.disks.local.visibility' => 'public']],
            'public local directory visibility' => [['filesystems.disks.local.directory_visibility' => 'public']],
            'relative local root' => [['filesystems.disks.local.root' => 'relative/private']],
            'missing local root' => [['filesystems.disks.local.root' => null]],
            'unknown disk driver' => [['filesystems.disks.local.driver' => 'unknown']],
            'public temporary uploads' => [['livewire.temporary_file_upload.disk' => 'public']],
            'undefined temporary disk' => [['livewire.temporary_file_upload.disk' => 'missing']],
        ];
    }

    public function test_a_private_named_disk_cannot_use_a_public_root(): void
    {
        $this->configureProduction();
        config()->set('filesystems.disks.local.root', public_path('private-documents'));

        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
    }

    public function test_private_documents_cannot_overlap_public_disk_or_link_targets(): void
    {
        $this->configureProduction();
        config()->set('filesystems.disks.public.root', config('filesystems.disks.local.root'));

        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
    }

    public function test_a_custom_public_alias_cannot_point_at_private_documents(): void
    {
        $this->configureProduction();
        config()->set('filesystems.links', [public_path('files') => config('filesystems.disks.local.root')]);

        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
    }

    public function test_diagnostics_are_read_only_and_do_not_expose_private_paths(): void
    {
        $this->configureProduction();
        $missingRoot = storage_path('framework/testing/read-only-storage-check-'.bin2hex(random_bytes(6)));
        $this->assertDirectoryDoesNotExist($missingRoot);
        config()->set('filesystems.disks.local.root', $missingRoot);

        $this->assertSame(0, Artisan::call('hoa:release-check', ['--json' => true]));
        $this->assertDirectoryDoesNotExist($missingRoot);
        $output = Artisan::output();
        $this->assertStringNotContainsString($missingRoot, $output);
        $this->assertStringNotContainsString('base64:', $output);
        $result = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($result['storage_configuration']['documents']['root_not_publicly_mapped']);
    }

    public function test_json_and_console_diagnostics_identify_the_failed_check(): void
    {
        $this->configureProduction();
        config()->set('filesystems.default', 'missing');

        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertFalse($result['storage_configuration']['default']['disk_defined']);
        $this->assertTrue($result['checks']['private_document_storage']);
        $this->assertSame(1, Artisan::call('hoa:release-check'));
        $this->assertStringContainsString('default.disk_defined failed', Artisan::output());
    }

    public function test_private_remote_default_does_not_hide_unsafe_local_documents(): void
    {
        $this->configureProduction();
        config()->set([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.visibility' => 'private',
            'filesystems.disks.local.serve' => true,
        ]);

        $this->assertSame(1, Artisan::call('hoa:release-check', ['--json' => true]));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($result['checks']['private_default_storage']);
        $this->assertFalse($result['checks']['private_document_storage']);
    }

    public function test_inherited_temporary_disk_is_checked_and_public_media_stays_public(): void
    {
        $this->configureProduction();
        config()->set('livewire.temporary_file_upload.disk', null);

        $this->assertSame(0, Artisan::call('hoa:release-check', ['--json' => true]));
        $result = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($result['checks']['private_temporary_uploads']);
        $this->assertSame('public', config('filesystems.disks.public.visibility'));
        $this->assertSame('private', config('filesystems.disks.local.visibility'));
    }

    private function configureProduction(): void
    {
        app()->detectEnvironment(fn (): string => 'production');
        config()->set([
            'app.debug' => false,
            'app.url' => 'https://hoa.example.test',
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'queue.default' => 'database',
            'mail.default' => 'smtp',
            'filesystems.default' => 'local',
            'database.default' => 'mysql',
            'hoa.release.queue_worker_verified' => true,
            'hoa.release.scheduler_verified' => true,
            'hoa.release.backup_restore_verified' => true,
            'hoa.release.mail_delivery_verified' => true,
            'hoa.release.private_storage_verified' => true,
            'hoa.release.security_incident_closed' => true,
        ]);
    }
}
