<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Reward table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('reward', function (Blueprint $table) {
            $table->increments('Reward_ID');
            $table->unsignedInteger('Donor_ID');
            $table->unsignedInteger('Institution_ID')->nullable();
            $table->integer('Points');
            $table->integer('Multiplier');
            $table->string('Reason', 255);
            $table->string('Source_Type', 50)->comment('Unique together with Source_ID (prevents awarding points twice).');
            $table->unsignedInteger('Source_ID')->comment('Unique together with Source_Type.');
            $table->timestamp('Created_At')->useCurrent();
            $table->unique(['Source_Type', 'Source_ID']);
            $table->foreign('Donor_ID')->references('Donor_ID')->on('donor')->restrictOnDelete();
            $table->foreign('Institution_ID')->references('Institution_ID')->on('institution')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward');
    }
};
