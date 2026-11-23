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
        // New input still follows the existing local-mobile validation. This
        // preserves already-supported legacy international representations.
        Schema::table('users', fn (Blueprint $table) => $table->string('contact_number', 20)->change());
    }

    public function down(): void
    {
        $length = DB::connection()->getDriverName() === 'sqlite' ? 'LENGTH' : 'CHAR_LENGTH';
        if (DB::table('users')->whereRaw($length.'(contact_number) > 11')->exists()) {
            throw new RuntimeException('Contact numbers longer than 11 characters must be preserved; narrowing is unsafe.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->string('contact_number', 11)->change());
    }
};
