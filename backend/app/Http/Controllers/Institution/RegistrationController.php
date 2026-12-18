<?php

namespace App\Http\Controllers\Institution;

use App\Http\Controllers\Controller;
use App\Models\InstitutionRequest;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Register Institution: a university, company, school, NGO or government body asks to join the platform with its
 * declared size (used for the points-per-member ranking). The system admin reviews the request.
 */
class RegistrationController extends Controller
{
    public function store(Request $request)
    {
        $pending = fn (string $column) => Rule::unique('institution_request', $column)->where('Status', 'Pending');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', 'unique:institution,Name', $pending('Name')],
            'type' => 'required|in:University,Company,School,NGO,Government',
            'member_size' => 'required|integer|min:1|max:1000000',
            'location_id' => 'required|integer|exists:location,Location_ID',
            'contact_name' => 'required|string|max:150',
            'contact_email' => ['required', 'email', 'max:150', 'unique:staff,Email', $pending('Contact_Email')],
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]+$/', 'min:4', 'max:50', 'unique:staff,Username', $pending('Username')],
        ]);
        // the leaderboard ranks institutions by governorate: a city is stored as its governorate
        $location = Location::find($data['location_id']);
        $region = $location->Level === 'City' && $location->Parent_ID ? $location->Parent_ID : $location->Location_ID;

        InstitutionRequest::create([
            'Name' => $data['name'], 'Type' => $data['type'], 'Member_Size' => $data['member_size'], 'Location_ID' => $region,
            'Contact_Name' => $data['contact_name'], 'Contact_Email' => $data['contact_email'], 'Username' => $data['username'],
            'Status' => 'Pending',
        ]);

        return response()->json(['message' => __('Your request was sent. The system administrator will review it and give you your account.')], 201);
    }
}
