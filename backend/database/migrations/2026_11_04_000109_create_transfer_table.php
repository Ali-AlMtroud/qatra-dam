<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Transfer table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('transfer', function (Blueprint $table) {
            $table->increments('Transfer_ID');
            $table->unsignedInteger('Blood_Unit_ID');
            $table->unsignedInteger('From_Facility_ID');
            $table->unsignedInteger('To_Facility_ID');
            $table->unsignedInteger('Requested_By')->nullable();
            $table->unsignedInteger('Sent_By')->nullable();
            $table->unsignedInteger('Received_By')->nullable();
            $table->enum('Status', ['Requested', 'Initiated', 'In Transit', 'Confirmed', 'Cancelled', 'Damaged']);
            $table->timestamp('Initiated_At')->nullable();
            $table->timestamp('Confirmed_At')->nullable();
            $table->timestamp('Cancelled_At')->nullable();
            $table->text('Damage_Note')->nullable();
            $table->foreign('Blood_Unit_ID')->references('Blood_Unit_ID')->on('blood_unit')->restrictOnDelete();
            $table->foreign('From_Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
            $table->foreign('To_Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
            $table->foreign('Requested_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('Sent_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('Received_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer');
    }
};
