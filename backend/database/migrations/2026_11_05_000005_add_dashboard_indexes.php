<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Indexes for the dashboards: a facility's stock by status and expiry, bags by collection date (waste trend,
    // efficiency) and transfusions by date (Ministry and manager figures).
    public function up(): void
    {
        Schema::table('blood_unit', function (Blueprint $t) {
            $t->index(['Current_Facility_ID', 'Status', 'Expiration_Date'], 'idx_unit_facility_stock');
            $t->index('Collection_Date', 'idx_unit_collected');
        });
        Schema::table('allocation', fn (Blueprint $t) => $t->index('Transfused_At', 'idx_allocation_transfused'));
    }

    public function down(): void
    {
        Schema::table('blood_unit', function (Blueprint $t) {
            $t->dropIndex('idx_unit_facility_stock');
            $t->dropIndex('idx_unit_collected');
        });
        Schema::table('allocation', fn (Blueprint $t) => $t->dropIndex('idx_allocation_transfused'));
    }
};
