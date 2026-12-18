<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Location table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('location', function (Blueprint $table) {
            $table->increments('Location_ID');
            $table->string('Name', 150);
            $table->enum('Level', ['Country', 'Region', 'City', 'District', 'Area']);
            $table->unsignedInteger('Parent_ID')->nullable();
            $table->decimal('Latitude', 9, 6)->nullable();
            $table->decimal('Longitude', 9, 6)->nullable();
            $table->foreign('Parent_ID')->references('Location_ID')->on('location')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location');
    }
};
