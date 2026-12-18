<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Institution table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('institution', function (Blueprint $table) {
            $table->increments('Institution_ID');
            $table->string('Name', 150);
            $table->enum('Type', ['University', 'Company', 'School', 'NGO', 'Government']);
            $table->string('Join_Code', 20)->unique();
            $table->integer('Member_Size');
            $table->unsignedInteger('Admin_ID')->nullable();
            $table->integer('Total_Points');
            $table->integer('Total_Donations');
            $table->integer('Rank')->nullable();
            $table->timestamp('Updated_At')->useCurrent();
            $table->foreign('Admin_ID')->references('Staff_ID')->on('staff')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution');
    }
};
