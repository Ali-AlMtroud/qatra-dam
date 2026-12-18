<?php

namespace App\Services\Emergency;

use App\Support\Geo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\EmergencyNotification\Contracts\DonorDirectory;
use Modules\EmergencyNotification\Contracts\FacilityDirectory;

/**
 * The core's answers to the Emergency & Notification module: eligible donors around a point and where a facility is.
 * Only plain values cross the boundary, never models.
 */
class CoreDonorDirectory implements DonorDirectory, FacilityDirectory
{
    public function findEligible(string $bloodType, float $lat, float $lon, float $radiusKm): Collection
    {
        // a bounding box first (uses the city coordinates), then the exact distance
        $dLat = $radiusKm / 111;
        $dLon = $radiusKm / (111 * max(0.2, cos(deg2rad($lat))));

        $donors = DB::table('donor as d')
            ->join('location as l', 'l.Location_ID', '=', 'd.Location_ID')
            ->where('d.Blood_Type', $bloodType)
            ->where('d.Medical_Status', 'Eligible')
            ->where(fn ($q) => $q->whereNull('d.Next_Eligibility_Date')->orWhere('d.Next_Eligibility_Date', '<=', today()))
            ->whereBetween('l.Latitude', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('l.Longitude', [$lon - $dLon, $lon + $dLon])
            ->whereNotExists(fn ($q) => $q->from('appointment')   // already on their way to donate
                ->whereColumn('appointment.Donor_ID', 'd.Donor_ID')
                ->whereIn('appointment.Status', ['Checked In', 'In Progress']))
            ->get(['d.Donor_ID as donor_id', 'l.Latitude as latitude', 'l.Longitude as longitude', 'd.Last_Donation_Date as last_donation_date',
                'd.Is_Ambassador as is_ambassador', 'd.Institution_ID'])
            ->filter(fn ($d) => Geo::km($lat, $lon, (float) $d->latitude, (float) $d->longitude) <= $radiusKm)
            ->values();

        $totals = DB::table('appointment')
            ->whereIn('Donor_ID', $donors->pluck('donor_id'))
            ->whereIn('Outcome', ['Completed', 'Complication'])
            ->groupBy('Donor_ID')
            ->selectRaw('Donor_ID AS k, COUNT(*) AS n')
            ->pluck('n', 'k');

        return $donors->map(fn ($d) => (object) [
            'donor_id' => (int) $d->donor_id,
            'latitude' => (float) $d->latitude,
            'longitude' => (float) $d->longitude,
            'last_donation_date' => $d->last_donation_date,
            'total_donations' => (int) ($totals[$d->donor_id] ?? 0),
            'is_ambassador' => (bool) $d->is_ambassador,
            'has_institution' => $d->Institution_ID !== null,
        ]);
    }

    public function find(int $facilityId): ?object
    {
        $f = DB::table('facility')->where('Facility_ID', $facilityId)->first();

        return $f ? (object) [
            'facility_id' => (int) $f->Facility_ID,
            'name' => $f->Name,
            'latitude' => (float) $f->Latitude,
            'longitude' => (float) $f->Longitude,
            'location_id' => (int) $f->Location_ID,
        ] : null;
    }
}
