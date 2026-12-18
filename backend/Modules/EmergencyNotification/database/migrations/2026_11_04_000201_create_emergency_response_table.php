<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Emergency_Response table (Emergency & Notification module, no foreign keys to the core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('emergency_response', function (Blueprint $table) {
            $table->increments('Response_ID');
            $table->unsignedInteger('Emergency_ID');
            $table->unsignedInteger('Donor_ID')->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->integer('Batch_No');
            $table->enum('Response', ['Pending', 'Accepted', 'Declined', 'No Response']);
            $table->timestamp('Notified_At')->useCurrent();
            $table->timestamp('Responded_At')->nullable();
            $table->foreign('Emergency_ID')->references('Emergency_ID')->on('emergency_call')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_response');
    }
};
