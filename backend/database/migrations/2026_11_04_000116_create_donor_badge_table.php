<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Donor_Badge table (core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('donor_badge', function (Blueprint $table) {
            $table->increments('Donor_Badge_ID');
            $table->unsignedInteger('Donor_ID');
            $table->unsignedInteger('Badge_ID');
            $table->timestamp('Awarded_At')->useCurrent();
            $table->foreign('Donor_ID')->references('Donor_ID')->on('donor')->restrictOnDelete();
            $table->foreign('Badge_ID')->references('Badge_ID')->on('badge')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('donor_badge');
    }
};
