<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Facility table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('facility', function (Blueprint $table) {
            $table->increments('Facility_ID');
            $table->string('Name', 150);
            $table->enum('Type', ['Hospital', 'Blood Bank', 'Collection Center', 'Mobile Unit']);
            $table->unsignedInteger('Location_ID');
            $table->decimal('Latitude', 9, 6)->nullable();
            $table->decimal('Longitude', 9, 6)->nullable();
            $table->integer('Bed_Count');
            $table->enum('Status', ['Active', 'Frozen']);
            $table->json('Config_Settings')->nullable();
            $table->timestamp('Created_At')->useCurrent();
            $table->foreign('Location_ID')->references('Location_ID')->on('location')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility');
    }
};
