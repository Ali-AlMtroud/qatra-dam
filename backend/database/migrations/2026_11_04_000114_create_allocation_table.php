<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Allocation table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('allocation', function (Blueprint $table) {
            $table->increments('Allocation_ID');
            $table->unsignedInteger('Blood_Unit_ID')->unique();
            $table->string('Patient_National_ID', 255)->comment('Stored encrypted.');
            $table->string('Patient_Phone', 20);
            $table->boolean('Ambassador_Consent')->comment('The patient agreed to be invited to the ambassador program.');
            $table->unsignedInteger('Allocated_By');
            $table->text('Override_Reason')->nullable();
            $table->timestamp('Allocated_At')->useCurrent();
            $table->timestamp('Transfused_At')->nullable();
            $table->foreign('Blood_Unit_ID')->references('Blood_Unit_ID')->on('blood_unit')->restrictOnDelete();
            $table->foreign('Allocated_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allocation');
    }
};
