<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class LegacyContactNumberMigrationTest extends TestCase
{
    use DatabaseTruncation {
        truncateDatabaseTables as private truncateDisposableTables;
    }

    protected function truncateDatabaseTables(): void
    {
        RefreshDatabaseState::$migrated = false;
        $this->truncateDisposableTables();
        $this->beforeApplicationDestroyed(static function (): void {
            RefreshDatabaseState::$migrated = false;
        });
    }

    public function test_populated_upgrade_preserves_contacts_and_blocks_unsafe_narrowing(): void
    {
        $user = User::factory()->create(['contact_number' => '09171234567']);
        $before = DB::table('users')->where('id', $user->id)->first();
        // Rehearse the populated original schema outside a fixture transaction.
        Schema::table('users', fn (Blueprint $table) => $table->string('contact_number', 11)->change());
        $migration = require database_path('migrations/2026_11_20_000001_preserve_legacy_international_contact_numbers.php');
        $migration->up();
        $this->assertEquals($before, DB::table('users')->where('id', $user->id)->first());

        $user->update(['contact_number' => '+639171234567']);
        $this->assertSame('+639171234567', $user->fresh()->contact_number);
        try {
            $migration->down();
            $this->fail('A rollback must never truncate a saved contact.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('narrowing is unsafe', $exception->getMessage());
        }
        $this->assertSame('+639171234567', $user->fresh()->contact_number);
    }
}
