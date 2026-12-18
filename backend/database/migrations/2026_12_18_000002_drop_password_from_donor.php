<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Donors sign in with a one-time code only (national ID or phone -> code to the account's phone), so the donor
 * password added by 2026_12_18_000001 is removed again, with any hashes already stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('donor', 'Password_Hash')) {
            Schema::table('donor', function (Blueprint $table) {
                $table->dropColumn('Password_Hash');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('donor', 'Password_Hash')) {
            Schema::table('donor', function (Blueprint $table) {
                $table->string('Password_Hash', 255)->nullable()->after('Phone');
            });
        }
    }
};
