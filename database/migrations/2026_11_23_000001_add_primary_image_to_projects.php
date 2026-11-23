<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->foreignId('primary_image_id')->nullable()->constrained('project_images')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('projects')->whereNotNull('primary_image_id')->exists()) {
            throw new RuntimeException('Primary project images are in use; retain the additive column.');
        }
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('primary_image_id');
        });
    }
};
