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
        Schema::table('system_settings', fn (Blueprint $table) => $table->boolean('sms_billing_enabled')->default(false));
        Schema::create('billing_sms_dispatches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bulk_billing_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('Preview');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Schema::create('billing_sms_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_sms_dispatch_id')->constrained()->restrictOnDelete();
            $table->string('property_key', 64);
            $table->string('status', 20);
            $table->string('reason')->nullable();
            $table->text('snapshot')->nullable();
            $table->string('fingerprint', 64);
            $table->boolean('selected')->default(false);
            $table->foreignId('sms_delivery_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['billing_sms_dispatch_id', 'property_key'], 'billing_sms_property_unique');
            $table->index(['billing_sms_dispatch_id', 'status', 'id'], 'billing_sms_pending_index');
        });
        Schema::create('billing_sms_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_sms_notice_id')->constrained()->restrictOnDelete();
            $table->foreignId('dues_obligation_id')->unique()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('billing_sms_dispatches')->exists()) {
            throw new RuntimeException('Billing SMS tracking is in use; retain deduplication history.');
        }
        Schema::dropIfExists('billing_sms_obligations');
        Schema::dropIfExists('billing_sms_notices');
        Schema::dropIfExists('billing_sms_dispatches');
        Schema::table('system_settings', fn (Blueprint $table) => $table->dropColumn('sms_billing_enabled'));
    }
};
