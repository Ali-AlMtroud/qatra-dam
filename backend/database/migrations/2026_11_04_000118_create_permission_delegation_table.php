<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Permission_Delegation table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('permission_delegation', function (Blueprint $table) {
            $table->increments('Delegation_ID');
            $table->unsignedInteger('From_Staff_ID');
            $table->unsignedInteger('To_Staff_ID');
            $table->string('Permission', 100);
            $table->timestamp('Start_At')->useCurrent();
            $table->timestamp('End_At')->useCurrent();
            $table->timestamp('Created_At')->useCurrent();
            $table->foreign('From_Staff_ID')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('To_Staff_ID')->references('Staff_ID')->on('staff')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_delegation');
    }
};
