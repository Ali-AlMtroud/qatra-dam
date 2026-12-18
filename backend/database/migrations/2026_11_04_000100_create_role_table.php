<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Role table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('role', function (Blueprint $table) {
            $table->increments('Role_ID');
            $table->string('Role_Name', 150);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role');
    }
};
