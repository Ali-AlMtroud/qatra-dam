<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Shift_Capacity table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('shift_capacity', function (Blueprint $table) {
            $table->increments('Capacity_ID');
            $table->unsignedInteger('Facility_ID');
            $table->date('Shift_Date');
            $table->time('Shift_Start');
            $table->time('Shift_End');
            $table->integer('Beds_Count');
            $table->integer('Nurses_Count');
            $table->foreign('Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_capacity');
    }
};
