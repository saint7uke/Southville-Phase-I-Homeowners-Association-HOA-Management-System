<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\ManageProject;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MySqlProjectImageConcurrencyTest extends TestCase
{
    use DatabaseTruncation {
        truncateDatabaseTables as private truncateDisposableTables;
    }

    protected function truncateDatabaseTables(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Project replacement row locks require the guarded disposable native MySQL database.');
        }
        $this->truncateDisposableTables();
        $this->beforeApplicationDestroyed(static function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public function test_concurrent_replacements_keep_both_files_and_one_current_picture(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create(['account_status' => 'Active']);
        $admin->assignRole('hoa_admin');
        $data = ['title' => 'Concurrent fixture', 'description' => 'Synthetic description', 'project_date' => today()->toDateString(), 'completion_status' => 'Planned', 'publish' => false];
        $project = app(ManageProject::class)->save(null, $data, [], $admin);
        $root = var_export(Storage::disk('local')->path(''), true);
        $processes = [];
        for ($i = 0; $i < 2; $i++) {
            $script = 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; '
                .'$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); '
                .'config(["filesystems.disks.local.root" => '.$root.']); '
                .'Illuminate\\Support\\Facades\\Notification::fake(); usleep(200000); '
                .'$project = app(App\\Actions\\Projects\\ManageProject::class)->save('.$project->id.', '.var_export($data, true).', '
                .'[Illuminate\\Http\\UploadedFile::fake()->image("fixture.png", 150, 150)], App\\Models\\User::findOrFail('.$admin->id.')); '
                .'echo json_encode(["id" => $project->primary_image_id]);';
            $process = new Process([PHP_BINARY, '-r', $script], base_path(), timeout: 120);
            $process->start();
            $processes[] = $process;
        }
        $ids = [];
        foreach ($processes as $process) {
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $ids[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)['id'];
        }
        $project = Project::findOrFail($project->id);
        $this->assertCount(2, array_unique($ids));
        $this->assertSame(2, $project->images()->count());
        $this->assertContains($project->effectivePrimaryImage()->id, $ids);
        foreach ($project->images as $image) {
            $this->assertTrue(Storage::disk('local')->exists($image->path));
        }
    }
}
