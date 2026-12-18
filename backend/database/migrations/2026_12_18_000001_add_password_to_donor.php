<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donors sign in with phone + password (requirements, donor login). Existing donors have no password yet:
 * they set one with "Forgot password", which verifies the phone by OTP first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('donor', function (Blueprint $table) {
            $table->string('Password_Hash', 255)->nullable()->after('Phone');
        });
    }

    public function down(): void
    {
        Schema::table('donor', function (Blueprint $table) {
            $table->dropColumn('Password_Hash');
        });
    }
};
