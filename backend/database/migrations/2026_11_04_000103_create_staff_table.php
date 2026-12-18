<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Staff table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->increments('Staff_ID');
            $table->unsignedInteger('Facility_ID')->nullable();
            $table->string('Full_Name', 150);
            $table->string('Email', 150)->unique();
            $table->string('Username', 50)->unique();
            $table->string('Password_Hash', 255);
            $table->unsignedInteger('Role_ID');
            $table->boolean('Is_Default_Password');
            $table->boolean('Is_Active');
            $table->boolean('Two_Factor_Enabled');
            $table->string('Two_Factor_Secret', 255)->nullable();
            $table->timestamp('Last_Login')->nullable();
            $table->time('Shift_Start')->nullable();
            $table->time('Shift_End')->nullable();
            $table->timestamp('Created_At')->useCurrent();
            $table->foreign('Facility_ID')->references('Facility_ID')->on('facility')->restrictOnDelete();
            $table->foreign('Role_ID')->references('Role_ID')->on('role')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff');
    }
};
