<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Notification_Preference (Emergency & Notification module): whether a donor wants emergency calls, and quiet hours.
    // A donor without a row gets the defaults (calls on, no quiet hours).
    public function up(): void
    {
        Schema::create('notification_preference', function (Blueprint $table) {
            $table->increments('Preference_ID');
            $table->unsignedInteger('Donor_ID')->unique()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->boolean('Emergency_Enabled')->default(true);
            $table->time('Quiet_Start')->nullable()->comment('No emergency calls from this time...');
            $table->time('Quiet_End')->nullable()->comment('...until this time (may pass midnight, e.g. 23:00 -> 07:00).');
            $table->timestamp('Updated_At')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preference');
    }
};
