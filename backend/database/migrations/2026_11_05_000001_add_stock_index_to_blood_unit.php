<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Counting the available stock of a facility is the most frequent query of services 1 and 2.
    public function up(): void
    {
        Schema::table('blood_unit', function (Blueprint $table) {
            $table->index(['Current_Facility_ID', 'Blood_Type', 'Product_Type', 'Status'], 'idx_unit_stock');
            $table->index(['Status', 'Expiration_Date'], 'idx_unit_expiry');
        });
    }

    public function down(): void
    {
        Schema::table('blood_unit', function (Blueprint $table) {
            $table->dropIndex('idx_unit_stock');
            $table->dropIndex('idx_unit_expiry');
        });
    }
};
