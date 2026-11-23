<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\TestCase;

final class TemporaryUploadPrivacyTest extends TestCase
{
    public function test_sensitive_temporary_uploads_never_inherit_a_public_default_disk(): void
    {
        // Exercise Livewire's real disk choice, not its unit-test-only tmp-for-tests override.
        app()->detectEnvironment(fn (): string => 'local');
        config(['filesystems.default' => 'public']);
        Storage::fake('public');
        Storage::fake('local');
        $this->assertSame('local', FileUploadConfiguration::disk());
        $path = FileUploadConfiguration::path('synthetic-financial-proof.pdf');
        FileUploadConfiguration::storage()->put($path, '%PDF-synthetic-private-proof');
        $file = TemporaryUploadedFile::createFromLivewire('synthetic-financial-proof.pdf');
        $this->assertSame('%PDF-synthetic-private-proof', $file->get());
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
    }
}
