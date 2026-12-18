<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Emergency_Call table (Emergency & Notification module, no foreign keys to the core); generated from the ERD definitions.
    public function up(): void
    {
        Schema::create('emergency_call', function (Blueprint $table) {
            $table->increments('Emergency_ID');
            $table->enum('Scope', ['Hospital', 'Regional', 'National']);
            $table->unsignedInteger('Facility_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module). NULL for regional and national broadcasts.');
            $table->unsignedInteger('Location_ID')->nullable()->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module). Target region of a regional broadcast.');
            $table->unsignedInteger('Created_By')->comment('Plain ID column without a foreign key (crosses the boundary of the Emergency & Notification module).');
            $table->enum('Blood_Type', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']);
            $table->enum('Product_Type', ['Whole Blood', 'Plasma', 'Platelets', 'RBC', 'Cryoprecipitate']);
            $table->enum('Urgency_Level', ['Low', 'Medium', 'High', 'Critical']);
            $table->integer('Target_Donors');
            $table->integer('Radius_KM');
            $table->integer('Accepted_Count');
            $table->integer('Current_Batch');
            $table->enum('Status', ['Open', 'In Progress', 'Fulfilled', 'Closed', 'Cancelled']);
            $table->timestamp('Created_At')->useCurrent();
            $table->timestamp('Closed_At')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_call');
    }
};
