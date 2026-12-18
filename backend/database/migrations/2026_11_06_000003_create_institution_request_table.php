<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Institution_Request table: an institution registers itself; the system admin approves it (the institution and
    // its admin account are created then) or rejects it.
    public function up(): void
    {
        Schema::create('institution_request', function (Blueprint $table) {
            $table->increments('Request_ID');
            $table->string('Name', 150);
            $table->enum('Type', ['University', 'Company', 'School', 'NGO', 'Government']);
            $table->integer('Member_Size');
            $table->unsignedInteger('Location_ID');
            $table->string('Contact_Name', 150);
            $table->string('Contact_Email', 150);
            $table->string('Username', 50);
            $table->enum('Status', ['Pending', 'Approved', 'Rejected']);
            $table->string('Review_Note', 255)->nullable();
            $table->unsignedInteger('Reviewed_By')->nullable();
            $table->unsignedInteger('Institution_ID')->nullable();
            $table->timestamp('Created_At')->useCurrent();
            $table->timestamp('Reviewed_At')->nullable();
            $table->foreign('Location_ID')->references('Location_ID')->on('location')->restrictOnDelete();
            $table->foreign('Reviewed_By')->references('Staff_ID')->on('staff')->restrictOnDelete();
            $table->foreign('Institution_ID')->references('Institution_ID')->on('institution')->restrictOnDelete();
            $table->index('Status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_request');
    }
};
