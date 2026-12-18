<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Stores the ranking score used when the donor was notified, to analyse the model later.
    public function up(): void
    {
        Schema::table('emergency_response', function (Blueprint $table) {
            $table->decimal('Rank_Score', 6, 4)->nullable()->after('Batch_No');
        });
    }

    public function down(): void
    {
        Schema::table('emergency_response', fn (Blueprint $table) => $table->dropColumn('Rank_Score'));
    }
};
