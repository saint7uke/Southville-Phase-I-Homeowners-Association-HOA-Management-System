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
        Schema::create('bulk_billing_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('dues_setting_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('billing_year');
            $table->unsignedTinyInteger('start_month');
            $table->unsignedTinyInteger('end_month');
            $table->string('status', 20)->default('Preview');
            $table->json('schedule_snapshot');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['created_by', 'status', 'id']);
        });
        Schema::create('bulk_billing_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bulk_billing_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('homeowner_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('property_key', 64);
            $table->string('property_label', 255);
            $table->unsignedTinyInteger('billing_month');
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);
            $table->string('reason', 255)->nullable();
            $table->json('property_snapshot');
            $table->foreignId('dues_obligation_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['bulk_billing_run_id', 'property_key', 'billing_month'], 'bulk_billing_property_month_unique');
            $table->index(['bulk_billing_run_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('bulk_billing_runs')->exists()) {
            throw new RuntimeException('Billing tracking is in use; retain financial history.');
        }
        Schema::dropIfExists('bulk_billing_items');
        Schema::dropIfExists('bulk_billing_runs');
    }
};
