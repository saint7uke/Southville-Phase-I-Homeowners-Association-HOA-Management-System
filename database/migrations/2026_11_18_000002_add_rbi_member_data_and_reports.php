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
            $table->unsignedSmallInteger('family_count')->nullable();
        });

        Schema::table('household_members', function (Blueprint $table): void {
            $table->string('birthplace', 255)->nullable();
            $table->string('rbi_contact_number', 11)->nullable();
            $table->string('rbi_email', 255)->nullable();
            $table->string('occupation', 255)->nullable();
            $table->string('citizenship', 40)->nullable();
            $table->string('civil_status', 40)->nullable();
            $table->string('education_level', 40)->nullable();
            $table->string('education_status', 40)->nullable();
            $table->string('employment_status', 40)->nullable();
            $table->string('school_status', 40)->nullable();
            $table->boolean('is_pwd')->nullable();
            $table->boolean('is_ofw')->nullable();
            $table->boolean('is_solo_parent')->nullable();
            $table->boolean('is_indigenous')->nullable();
        });

        Schema::create('rbi_report_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('semester');
            $table->timestamp('snapshot_at');
            $table->json('report_data');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['year', 'semester', 'snapshot_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rbi_report_snapshots');
        Schema::table('household_members', function (Blueprint $table): void {
            $table->dropColumn(['birthplace', 'rbi_contact_number', 'rbi_email', 'occupation', 'citizenship', 'civil_status', 'education_level', 'education_status', 'employment_status', 'school_status', 'is_pwd', 'is_ofw', 'is_solo_parent', 'is_indigenous']);
        });
        Schema::table('households', fn (Blueprint $table) => $table->dropColumn('family_count'));
    }
};
