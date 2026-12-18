<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Recovery_Period_Rule table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('recovery_period_rule', function (Blueprint $table) {
            $table->increments('Rule_ID');
            $table->enum('Donation_Type', ['Whole Blood', 'Plasma', 'Platelets', 'Double Red Cells']);
            $table->enum('Gender', ['Male', 'Female', 'Other']);
            $table->integer('Days_Required');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recovery_period_rule');
    }
};
