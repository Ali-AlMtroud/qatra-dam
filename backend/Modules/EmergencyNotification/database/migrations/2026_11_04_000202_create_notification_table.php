<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Notification table (Emergency & Notification module, no foreign keys to the core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('notification', function (Blueprint $table) {
            $table->increments('Notification_ID');
            $table->unsignedInteger('Donor_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->unsignedInteger('Staff_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->string('Phone', 20)->nullable()->comment('Used for SMS to people without an account (ambassador invitations).');
            $table->enum('Channel', ['Push', 'SMS']);
            $table->enum('Type', ['Reminder', 'Eligibility', 'Reward', 'Emergency', 'Life Saved', 'Ambassador Invitation', 'Transfer Alert', 'System']);
            $table->string('Title', 150);
            $table->text('Message');
            $table->enum('Status', ['Queued', 'Sent', 'Failed']);
            $table->timestamp('Sent_At')->nullable();
            $table->timestamp('Read_At')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification');
    }
};
