<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Blood_Unit table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('blood_unit', function (Blueprint $table) {
            $table->increments('Blood_Unit_ID');
            $table->string('Barcode', 100)->unique();
            $table->unsignedInteger('Appointment_ID');
            $table->unsignedInteger('Collected_At_Facility_ID');
            $table->enum('Blood_Type', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']);
            $table->enum('Product_Type', ['Whole Blood', 'Plasma', 'Platelets', 'RBC', 'Cryoprecipitate']);
            $table->dateTime('Collection_Date');
            $table->dateTime('Expiration_Date');
            $table->enum('Status', ['Collected', 'Under Testing', 'Available', 'Reserved', 'In Transit', 'Transfused', 'Expired', 'Discarded']);
            $table->enum('Confirmed_Blood_Type', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])->nullable();
            $table->enum('HIV_Result', ['Negative', 'Positive'])->nullable();
            $table->enum('HBV_Result', ['Negative', 'Positive'])->nullable();
            $table->enum('HCV_Result', ['Negative', 'Positive'])->nullable();
            $table->enum('Syphilis_Result', ['Negative', 'Positive'])->nullable();
            $table->enum('Test_Result', ['Pending', 'Passed', 'Failed', 'Inconclusive']);
            $table->dateTime('Test_Date')->nullable();
            $table->unsignedInteger('Tested_By')->nullable();
            $table->text('Rejection_Reason')->nullable();
            $table->unsignedInteger('Current_Facility_ID');
            $table->timestamp('Created_At')->useCurrent();
            $table->foreign('Appointment_ID')->references('Appointment_ID')->on('appointment')->restrictOnDelete();
            $table->foreign('Collected_At_Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
            $table->foreign('Tested_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('Current_Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blood_unit');
    }
};
