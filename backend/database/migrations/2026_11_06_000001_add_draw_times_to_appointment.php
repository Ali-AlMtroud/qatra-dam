<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When the blood draw started and when the bed was released (the sterilization interval is counted from it).
    public function up(): void
    {
        Schema::table('appointment', function (Blueprint $t) {
            $t->dateTime('Draw_Started_At')->nullable()->after('Bed_Number');
            $t->dateTime('Bed_Released_At')->nullable()->after('Draw_Started_At');
            $t->index(['Facility_ID', 'Bed_Number', 'Bed_Released_At'], 'idx_appointment_bed');
        });
    }

    public function down(): void
    {
        Schema::table('appointment', function (Blueprint $t) {
            $t->dropIndex('idx_appointment_bed');
            $t->dropColumn(['Draw_Started_At', 'Bed_Released_At']);
        });
    }
};
