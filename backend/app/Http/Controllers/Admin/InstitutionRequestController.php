<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\InstitutionRequest;
use App\Services\Auth\StaffAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** System admin: institution registrations. Approving creates the institution, its join code and its admin account. */
class InstitutionRequestController extends Controller
{
    public function index()
    {
        return InstitutionRequest::with('location:Location_ID,Name')
            ->orderByRaw("Status = 'Pending' DESC")->orderByDesc('Request_ID')->limit(100)->get()
            ->map(fn (InstitutionRequest $r) => [
                'id' => $r->Request_ID, 'name' => $r->Name, 'type' => $r->Type, 'member_size' => $r->Member_Size,
                'city' => $r->location?->Name, 'contact_name' => $r->Contact_Name, 'contact_email' => $r->Contact_Email,
                'username' => $r->Username, 'status' => $r->Status, 'note' => $r->Review_Note,
                'created_at' => $r->Created_At?->format('Y-m-d H:i'),
            ]);
    }

    public function approve(Request $request, StaffAccounts $accounts, int $id)
    {
        $req = $this->pending($id);
        [$staff, $password, $institution] = DB::transaction(function () use ($req, $accounts, $request) {
            [$staff, $password] = $accounts->create(
                ['full_name' => $req->Contact_Name, 'email' => $req->Contact_Email, 'username' => $req->Username], 'institution', null,
            );
            $institution = Institution::create([
                'Name' => $req->Name, 'Type' => $req->Type, 'Location_ID' => $req->Location_ID, 'Member_Size' => $req->Member_Size,
                'Join_Code' => Institution::newJoinCode(), 'Admin_ID' => $staff->Staff_ID, 'Total_Points' => 0, 'Total_Donations' => 0,
            ]);
            $req->update(['Status' => 'Approved', 'Reviewed_By' => $request->user()->Staff_ID, 'Reviewed_At' => now(),
                'Institution_ID' => $institution->Institution_ID]);

            return [$staff, $password, $institution];
        });

        return StaffAccounts::present($staff, $password) + ['institution' => $institution->Name, 'join_code' => $institution->Join_Code];
    }

    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['note' => 'required|string|max:255']);
        $req = $this->pending($id);
        $req->update(['Status' => 'Rejected', 'Review_Note' => $data['note'], 'Reviewed_By' => $request->user()->Staff_ID, 'Reviewed_At' => now()]);

        return ['id' => $req->Request_ID, 'status' => $req->Status];
    }

    private function pending(int $id): InstitutionRequest
    {
        $req = InstitutionRequest::findOrFail($id);
        if ($req->Status !== 'Pending') {
            throw ValidationException::withMessages(['request' => __('This request was already reviewed.')]);
        }

        return $req;
    }
}
