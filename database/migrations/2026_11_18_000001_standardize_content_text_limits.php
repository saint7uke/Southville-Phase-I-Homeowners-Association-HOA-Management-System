<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, array{column: string, previous: int, nullable: bool}> */
    private array $columns = [
        'announcements' => ['column' => 'title', 'previous' => 180, 'nullable' => false],
        'complaints' => ['column' => 'subject', 'previous' => 160, 'nullable' => false],
        'service_requests' => ['column' => 'subject', 'previous' => 160, 'nullable' => true],
        'contact_messages' => ['column' => 'subject', 'previous' => 160, 'nullable' => false],
        'contact_message_activities' => ['column' => 'subject', 'previous' => 200, 'nullable' => true],
        'projects' => ['column' => 'title', 'previous' => 160, 'nullable' => false],
    ];

    public function up(): void
    {
        foreach ($this->columns as $tableName => $definition) {
            Schema::table($tableName, function (Blueprint $table) use ($definition): void {
                $column = $table->string($definition['column'], 255);
                if ($definition['nullable']) {
                    $column->nullable()->change();
                } else {
                    $column->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $tableName => $definition) {
            if (DB::table($tableName)->whereRaw('LENGTH('.$definition['column'].') > ?', [$definition['previous']])->exists()) {
                throw new RuntimeException("Cannot narrow {$tableName}.{$definition['column']} without risking data loss.");
            }

            Schema::table($tableName, function (Blueprint $table) use ($definition): void {
                $column = $table->string($definition['column'], $definition['previous']);
                if ($definition['nullable']) {
                    $column->nullable()->change();
                } else {
                    $column->change();
                }
            });
        }
    }
};
