<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Facility;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * System admin: the facilities of the platform. A frozen facility takes no bookings, is never proposed by the services
 * and its staff cannot sign in (their open sessions end when it is frozen).
 */
class FacilityController extends Controller
{
    public function index()
    {
        $staff = DB::table('staff')->where('Is_Active', true)->groupBy('Facility_ID')->pluck(DB::raw('COUNT(*)'), 'Facility_ID');

        return Facility::with('location:Location_ID,Name')->orderBy('Name')->get()->map(fn (Facility $f) => [
            'id' => $f->Facility_ID, 'name' => $f->Name, 'type' => $f->Type, 'city' => $f->location?->Name,
            'beds' => $f->Bed_Count, 'status' => $f->Status, 'staff' => (int) ($staff[$f->Facility_ID] ?? 0),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:150|unique:facility,Name',
            'type' => 'required|in:Hospital,Blood Bank,Collection Center,Mobile Unit',
            'location_id' => 'required|integer|exists:location,Location_ID',
            'latitude' => 'required|numeric|between:32,37.5',     // Syria
            'longitude' => 'required|numeric|between:35.5,42.5',
            'beds' => 'required|integer|min:1|max:2000',
        ]);
        $facility = Facility::create([
            'Name' => $data['name'], 'Type' => $data['type'], 'Location_ID' => $data['location_id'],
            'Latitude' => $data['latitude'], 'Longitude' => $data['longitude'], 'Bed_Count' => $data['beds'], 'Status' => 'Active',
        ]);

        return response()->json(['id' => $facility->Facility_ID, 'name' => $facility->Name, 'status' => $facility->Status], 201);
    }

    public function setStatus(Request $request, int $id)
    {
        $data = $request->validate(['status' => 'required|in:Active,Frozen']);
        $facility = Facility::findOrFail($id);
        $facility->update(['Status' => $data['status']]);
        if ($data['status'] === 'Frozen') {
            Staff::where('Facility_ID', $facility->Facility_ID)->get()->each(fn (Staff $s) => $s->tokens()->delete());
        }

        return ['id' => $facility->Facility_ID, 'status' => $facility->Status];
    }
}
