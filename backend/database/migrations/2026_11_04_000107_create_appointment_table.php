<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Appointment table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('appointment', function (Blueprint $table) {
            $table->increments('Appointment_ID');
            $table->unsignedInteger('Donor_ID');
            $table->unsignedInteger('Facility_ID');
            $table->enum('Donation_Type', ['Whole Blood', 'Plasma', 'Platelets', 'Double Red Cells']);
            $table->dateTime('Scheduled_Time');
            $table->integer('Duration');
            $table->integer('Bed_Number')->nullable();
            $table->unsignedInteger('Nurse_ID')->nullable();
            $table->string('QR_Token', 100)->unique();
            $table->enum('Status', ['Scheduled', 'Checked In', 'In Progress', 'Completed', 'Cancelled', 'No Show']);
            $table->boolean('Is_Emergency');
            $table->unsignedInteger('Emergency_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->json('Self_Assessment')->nullable()->comment('Answers of the self-assessment before booking.');
            $table->string('Blood_Pressure', 20)->nullable();
            $table->decimal('Hemoglobin', 4, 2)->nullable();
            $table->integer('Pulse')->nullable();
            $table->decimal('Temperature', 4, 1)->nullable();
            $table->enum('Outcome', ['Completed', 'Clinical Deferral', 'Complication'])->nullable();
            $table->text('Complication_Notes')->nullable();
            $table->unsignedInteger('Recorded_By')->nullable();
            $table->timestamp('Created_At')->useCurrent();
            $table->foreign('Donor_ID')->references('Donor_ID')->on('donor')->restrictOnDelete();
            $table->foreign('Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
            $table->foreign('Nurse_ID')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('Recorded_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment');
    }
};
