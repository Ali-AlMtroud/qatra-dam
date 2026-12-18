<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Deferral_Record table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('deferral_record', function (Blueprint $table) {
            $table->increments('Deferral_ID');
            $table->unsignedInteger('Donor_ID');
            $table->unsignedInteger('Facility_ID');
            $table->unsignedInteger('Created_By');
            $table->enum('Type', ['Temporary', 'Permanent']);
            $table->string('Reason', 255);
            $table->date('Start_Date');
            $table->date('End_Date')->nullable();
            $table->foreign('Donor_ID')->references('Donor_ID')->on('donor')->restrictOnDelete();
            $table->foreign('Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
            $table->foreign('Created_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deferral_record');
    }
};
