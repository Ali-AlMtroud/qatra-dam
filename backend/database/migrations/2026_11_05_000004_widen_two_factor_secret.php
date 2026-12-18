<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The secret is stored encrypted (Laravel's 'encrypted' cast), which is longer than 255 characters.
    public function up(): void
    {
        Schema::table('staff', fn (Blueprint $t) => $t->text('Two_Factor_Secret')->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('staff', fn (Blueprint $t) => $t->string('Two_Factor_Secret', 255)->nullable()->change());
    }
};
