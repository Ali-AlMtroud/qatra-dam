<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The governorate (city) of an institution, for the leaderboard of its own city. Existing institutions get the
    // governorate where most of their members live.
    public function up(): void
    {
        Schema::table('institution', function (Blueprint $t) {
            $t->unsignedInteger('Location_ID')->nullable()->after('Type');
            $t->foreign('Location_ID')->references('Location_ID')->on('location')->nullOnDelete();
        });

        $regions = DB::table('donor as d')->join('location as l', 'l.Location_ID', '=', 'd.Location_ID')
            ->whereNotNull('d.Institution_ID')
            ->selectRaw("d.Institution_ID AS i, CASE WHEN l.Level = 'City' THEN l.Parent_ID ELSE l.Location_ID END AS region, COUNT(*) AS n")
            ->groupBy('i', 'region')->orderByDesc('n')->get();
        foreach ($regions->unique('i') as $row) {
            DB::table('institution')->where('Institution_ID', $row->i)->update(['Location_ID' => $row->region]);
        }
    }

    public function down(): void
    {
        Schema::table('institution', function (Blueprint $t) {
            $t->dropForeign(['Location_ID']);
            $t->dropColumn('Location_ID');
        });
    }
};
