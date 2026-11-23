<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Projects\ManageProject;
use App\Filament\Pages\Projects;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class ProjectSinglePictureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        $this->admin = User::factory()->create(['account_status' => 'Active']);
        $this->admin->assignRole('hoa_admin');
    }

    private function data(): array
    {
        return ['title' => 'Single picture fixture', 'description' => 'A valid description.', 'project_date' => today()->toDateString(), 'completion_status' => 'Completed', 'publish' => true];
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->image('project.png', 150, 150);
    }

    public function test_replacement_keeps_history_private_and_unrelated_edits_keep_the_picture(): void
    {
        $action = app(ManageProject::class);
        $project = $action->save(null, $this->data(), [$this->image()], $this->admin);
        $old = $project->effectivePrimaryImage();
        $project = $action->save($project->id, $this->data(), [$this->image()], $this->admin);
        $new = $project->effectivePrimaryImage();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame(2, $project->images()->count());
        Storage::disk('local')->assertExists([$old->path, $new->path]);
        $this->get(route('projects.image', $old))->assertNotFound();
        $this->get(route('projects.image', $new))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/')->assertViewHas('projects', fn (array $projects): bool => count($projects[0]['images']) === 1 && $projects[0]['images'][0]['url'] === route('projects.image', $new));
        $this->actingAs($this->admin, 'admin')->get(route('projects.image', $old))->assertOk();
        $updated = $action->save($project->id, [...$this->data(), 'title' => 'Changed title only'], [], $this->admin);
        $this->assertSame($new->id, $updated->effectivePrimaryImage()->id);
    }

    public function test_multiple_uploads_and_forged_primary_reference_do_not_write(): void
    {
        foreach ([[$this->data(), [$this->image(), $this->image()], 'images'],
            [[...$this->data(), 'primary_image_id' => 123], [], 'primary_image_id']] as [$data, $images, $field]) {
            try {
                app(ManageProject::class)->save(null, $data, $images, $this->admin);
                $this->fail('Invalid input must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
            $this->assertDatabaseCount('projects', 0);
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_failed_replacement_keeps_existing_state_and_file(): void
    {
        $project = app(ManageProject::class)->save(null, $this->data(), [$this->image()], $this->admin);
        $before = $project->fresh()->getAttributes();
        Storage::shouldReceive('disk')->with('local')->andReturn($disk = \Mockery::mock());
        $disk->shouldReceive('put')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        try {
            app(ManageProject::class)->save($project->id, [...$this->data(), 'title' => 'Must not save'], [$this->image()], $this->admin);
            $this->fail('Storage failure must roll back.');
        } catch (ValidationException) {
            $this->assertSame($before, $project->fresh()->getAttributes());
            $this->assertSame(1, $project->images()->count());
        }
    }

    public function test_legacy_gallery_uses_oldest_and_foreign_project_pointer_cannot_leak(): void
    {
        $project = app(ManageProject::class)->save(null, $this->data(), [], $this->admin);
        $this->assertNull($project->effectivePrimaryImage());
        $first = $project->images()->create(['path' => 'old/first.png', 'mime_type' => 'image/png', 'alt_text' => 'First']);
        $second = $project->images()->create(['path' => 'old/second.png', 'mime_type' => 'image/png', 'alt_text' => 'Second']);
        Storage::disk('local')->put($first->path, 'synthetic image');
        Storage::disk('local')->put($second->path, 'synthetic image');
        $this->assertSame($first->id, $project->fresh()->effectivePrimaryImage()->id);
        $this->get(route('projects.image', $second))->assertNotFound();
        $other = app(ManageProject::class)->save(null, [...$this->data(), 'publish' => false], [$this->image()], $this->admin);
        $project->forceFill(['primary_image_id' => $other->primary_image_id])->save();
        $this->assertSame($first->id, $project->fresh()->effectivePrimaryImage()->id);
        $this->get('/')->assertViewHas('projects', fn (array $projects): bool => $projects[0]['images'][0]['url'] === route('projects.image', $first));
        $this->get(route('projects.image', $other->effectivePrimaryImage()))->assertNotFound();
        $this->assertSame(2, $project->images()->count());
    }

    public function test_description_unicode_boundaries_and_unchanged_legacy_value(): void
    {
        $action = app(ManageProject::class);
        $project = $action->save(null, [...$this->data(), 'description' => str_repeat('😀', 255)], [], $this->admin);
        $this->assertSame(255, mb_strlen($project->description));
        $project->forceFill(['description' => str_repeat('Legacy ', 45)])->save();
        $legacy = $project->description;
        $action->save($project->id, [...$this->data(), 'description' => $legacy], [], $this->admin);
        $this->actingAs($this->admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(Projects::class)
            ->callAction(TestAction::make('edit')->table($project), data: [...$this->data(), 'description' => $legacy])
            ->assertHasNoActionErrors();
        foreach ([str_repeat('😀', 256), $legacy.' changed'] as $description) {
            try {
                $action->save($project->id, [...$this->data(), 'description' => $description], [], $this->admin);
                $this->fail('Changed over-limit text must fail.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('description', $exception->errors());
            }
        }
        $this->assertSame($legacy, $project->fresh()->description);
    }

    public function test_additive_migration_preserves_legacy_rows_and_refuses_used_column_rollback(): void
    {
        $migration = require database_path('migrations/2026_11_23_000001_add_primary_image_to_projects.php');
        $project = app(ManageProject::class)->save(null, $this->data(), [], $this->admin);
        $migration->down();
        $this->assertFalse(Schema::hasColumn('projects', 'primary_image_id'));
        $migration->up();
        $this->assertNull($project->fresh()->primary_image_id);
        $this->assertSame('Single picture fixture', $project->fresh()->title);
        app(ManageProject::class)->save($project->id, $this->data(), [$this->image()], $this->admin);
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }
}
