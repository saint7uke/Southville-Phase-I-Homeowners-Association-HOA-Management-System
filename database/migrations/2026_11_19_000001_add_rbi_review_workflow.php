<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table): void {
            $table->foreignId('roster_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('roster_reviewed_at')->nullable();
            $table->foreignId('family_count_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('family_count_reviewed_at')->nullable();
        });

        Schema::table('household_members', function (Blueprint $table): void {
            $table->string('occupation_category', 40)->nullable();
            $table->json('rbi_field_review')->nullable();
            $table->json('rbi_reviewed_values')->nullable();
            $table->foreignId('rbi_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rbi_reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('household_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('rbi_reviewed_by');
            $table->dropColumn(['occupation_category', 'rbi_field_review', 'rbi_reviewed_values', 'rbi_reviewed_at']);
        });

        Schema::table('households', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('roster_reviewed_by');
            $table->dropConstrainedForeignId('family_count_reviewed_by');
            $table->dropColumn(['roster_reviewed_at', 'family_count_reviewed_at']);
        });
    }
};
