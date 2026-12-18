<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Donor table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('donor', function (Blueprint $table) {
            $table->increments('Donor_ID');
            $table->string('National_ID', 50)->unique();
            $table->string('Full_Name', 150);
            $table->string('Phone', 20)->unique();
            $table->enum('Blood_Type', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown']);
            $table->enum('Gender', ['Male', 'Female', 'Other']);
            $table->date('DOB');
            $table->unsignedInteger('Location_ID');
            $table->enum('Medical_Status', ['Eligible', 'Temporary Deferral', 'Permanent Deferral']);
            $table->date('Deferral_Expiry_Date')->nullable();
            $table->boolean('Consent_Flag');
            $table->boolean('Is_Ambassador');
            $table->integer('Points_Balance');
            $table->string('Level', 50);
            $table->unsignedInteger('Institution_ID')->nullable();
            $table->date('Last_Donation_Date')->nullable();
            $table->date('Next_Eligibility_Date')->nullable();
            $table->timestamp('Created_At')->useCurrent();
            $table->foreign('Location_ID')->references('Location_ID')->on('location')->restrictOnDelete();
            $table->foreign('Institution_ID')->references('Institution_ID')->on('institution')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donor');
    }
};
