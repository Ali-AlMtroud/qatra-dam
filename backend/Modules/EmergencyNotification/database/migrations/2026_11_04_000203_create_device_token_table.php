<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Device_Token table (Emergency & Notification module, no foreign keys to the core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('device_token', function (Blueprint $table) {
            $table->increments('Token_ID');
            $table->unsignedInteger('Donor_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->unsignedInteger('Staff_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->string('Token', 255)->unique()->comment('Firebase Cloud Messaging registration token.');
            $table->enum('Platform', ['Web', 'Android', 'iOS']);
            $table->json('Topics')->nullable();
            $table->timestamp('Last_Seen_At')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_token');
    }
};
