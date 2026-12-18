<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Indexes for the queries run on every booking screen: recent use (service 1), incoming transfers,
    // a facility's appointments of one day, and the shifts of one day.
    public function up(): void
    {
        Schema::table('allocation', fn (Blueprint $t) => $t->index('Allocated_At', 'idx_allocation_time'));
        Schema::table('transfer', fn (Blueprint $t) => $t->index(['To_Facility_ID', 'Status'], 'idx_transfer_incoming'));
        Schema::table('appointment', fn (Blueprint $t) => $t->index(['Facility_ID', 'Scheduled_Time', 'Status'], 'idx_appointment_day'));
        Schema::table('shift_capacity', fn (Blueprint $t) => $t->index(['Facility_ID', 'Shift_Date'], 'idx_shift_day'));
    }

    public function down(): void
    {
        Schema::table('allocation', fn (Blueprint $t) => $t->dropIndex('idx_allocation_time'));
        Schema::table('transfer', fn (Blueprint $t) => $t->dropIndex('idx_transfer_incoming'));
        Schema::table('appointment', fn (Blueprint $t) => $t->dropIndex('idx_appointment_day'));
        Schema::table('shift_capacity', fn (Blueprint $t) => $t->dropIndex('idx_shift_day'));
    }
};
