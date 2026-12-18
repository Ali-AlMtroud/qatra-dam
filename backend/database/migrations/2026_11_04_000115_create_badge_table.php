<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Badge table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('badge', function (Blueprint $table) {
            $table->increments('Badge_ID');
            $table->string('Code', 50)->unique();
            $table->string('Name', 100);
            $table->string('Criteria', 255);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('badge');
    }
};
