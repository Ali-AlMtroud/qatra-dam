<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // System_Log table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('system_log', function (Blueprint $table) {
            $table->increments('Log_ID');
            $table->unsignedInteger('Staff_ID')->nullable();
            $table->unsignedInteger('Donor_ID')->nullable();
            $table->unsignedInteger('Facility_ID')->nullable();
            $table->string('Action', 255);
            $table->string('Entity_Affected', 100);
            $table->unsignedInteger('Entity_ID')->nullable();
            $table->timestamp('Timestamp')->useCurrent();
            $table->json('Details')->nullable();
            $table->foreign('Staff_ID')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('Donor_ID')->references('Donor_ID')->on('donor')->restrictOnDelete();
            $table->foreign('Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_log');
    }
};
