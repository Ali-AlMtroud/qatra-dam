<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Safety_Threshold table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('safety_threshold', function (Blueprint $table) {
            $table->increments('Threshold_ID');
            $table->unsignedInteger('Facility_ID');
            $table->enum('Blood_Type', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']);
            $table->enum('Product_Type', ['Whole Blood', 'Plasma', 'Platelets', 'RBC', 'Cryoprecipitate']);
            $table->integer('Min_Units');
            $table->unique(['Facility_ID', 'Blood_Type', 'Product_Type']);
            $table->foreign('Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_threshold');
    }
};
