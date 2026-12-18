<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Indexes found by measuring the services on the five-year data: completed donations per donor (service 3),
    // and the reliability and real travel time of each facility's past transfers (service 2).
    public function up(): void
    {
        Schema::table('appointment', fn (Blueprint $t) => $t->index(['Donor_ID', 'Outcome'], 'idx_appointment_donor_outcome'));
        Schema::table('transfer', function (Blueprint $t) {
            $t->index(['From_Facility_ID', 'Status'], 'idx_transfer_outgoing');
            $t->index(['From_Facility_ID', 'To_Facility_ID', 'Status', 'Confirmed_At'], 'idx_transfer_route');
        });
    }

    public function down(): void
    {
        Schema::table('appointment', fn (Blueprint $t) => $t->dropIndex('idx_appointment_donor_outcome'));
        Schema::table('transfer', function (Blueprint $t) {
            $t->dropIndex('idx_transfer_outgoing');
            $t->dropIndex('idx_transfer_route');
        });
    }
};
