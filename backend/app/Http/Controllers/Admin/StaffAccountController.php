<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Models\SystemLog;
use App\Services\Auth\StaffAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Staff accounts: creation with a temporary password, and account recovery when a staff member loses the phone with the authenticator app.
 * A blood bank manager resets the nurses, lab technicians and inventory supervisors of their own facility;
 * the system admin resets any account (for example a manager who lost their own phone).
 */
class StaffAccountController extends Controller
{
    /** Roles a blood bank manager may reset, always inside their own facility. */
    private const MANAGER_SCOPE = ['nurse', 'lab', 'inventory'];

    public function index(Request $request)
    {
        $actor = $request->user();
        $query = Staff::with(['role', 'facility'])->where('Staff_ID', '!=', $actor->Staff_ID)->orderBy('Full_Name');

        if ($actor->hasRole('manager')) {
            $query->where('Facility_ID', $actor->Facility_ID)
                ->whereHas('role', fn ($q) => $q->whereIn('Role_Name', array_map(fn ($k) => Staff::ROLES[$k], self::MANAGER_SCOPE)));
        } elseif ($q = trim((string) $request->query('q'))) {   // system admin: search across all facilities
            $query->where(fn ($w) => $w->where('Full_Name', 'like', "%{$q}%")->orWhere('Username', 'like', "%{$q}%"));
        }

        return response()->json($query->limit(100)->get()->map(fn (Staff $s) => [
            'id' => $s->Staff_ID,
            'name' => $s->Full_Name,
            'username' => $s->Username,
            'role' => $s->roleKey(),
            'facility' => $s->facility?->Name,
            'active' => $s->Is_Active,
            'two_factor_enabled' => $s->Two_Factor_Enabled,
            'pending_setup' => $s->Is_Default_Password,
            'last_login' => $s->Last_Login?->format('Y-m-d H:i'),
        ]));
    }

    /** Roles the system admin creates; the facility roles need a facility (a new hospital's manager, for example). */
    private const ADMIN_SCOPE = ['manager', 'nurse', 'lab', 'inventory', 'ministry', 'admin'];

    private const FACILITY_ROLES = ['manager', 'nurse', 'lab', 'inventory'];

    /** New account with a one-time temporary password, given to the employee in person. */
    public function store(Request $request, StaffAccounts $accounts)
    {
        $actor = $request->user();
        $manager = $actor->hasRole('manager');
        $data = $request->validate(StaffAccounts::rules() + [
            'role' => ['required', Rule::in($manager ? self::MANAGER_SCOPE : self::ADMIN_SCOPE)],
            'facility_id' => $manager ? 'prohibited' : [
                Rule::requiredIf(in_array($request->input('role'), self::FACILITY_ROLES, true)),
                Rule::prohibitedIf(! in_array($request->input('role'), self::FACILITY_ROLES, true)),
                'nullable', 'integer', 'exists:facility,Facility_ID',
            ],
        ]);
        [$staff, $password] = $accounts->create($data, $data['role'], $manager ? $actor->Facility_ID : ($data['facility_id'] ?? null));

        return response()->json(StaffAccounts::present($staff, $password), 201);
    }

    /** Clears the authenticator secret, ends every session and issues a one-time temporary password. */
    public function resetTwoFactor(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $target = Staff::with('role')->findOrFail($id);

        abort_unless($this->mayReset($actor, $target), 403, __('You cannot reset this account.'));

        $password = Str::password(12, symbols: false);
        DB::transaction(function () use ($actor, $target, $password, $data) {
            $target->forceFill([
                'Password_Hash' => $password,          // hashed by the model cast
                'Is_Default_Password' => true,         // next login opens the setup screen again
                'Two_Factor_Enabled' => false,
                'Two_Factor_Secret' => null,           // the lost phone's codes stop working now
            ])->save();
            $target->tokens()->delete();               // sign out every device still logged in

            SystemLog::create([
                'Staff_ID' => $actor->Staff_ID,
                'Facility_ID' => $target->Facility_ID,
                'Action' => 'Reset two-factor authentication and password',
                'Entity_Affected' => 'staff',
                'Entity_ID' => $target->Staff_ID,
                'Timestamp' => now(),
                'Details' => ['username' => $target->Username, 'by_role' => $actor->roleKey(), 'reason' => $data['reason']],
            ]);
        });

        return response()->json([
            'message' => __('The account was reset. Give the temporary password to the employee in person.'),
            'username' => $target->Username,
            'temporary_password' => $password,   // shown once, never stored in plain text
        ]);
    }

    private function mayReset(Staff $actor, Staff $target): bool
    {
        if ($actor->is($target)) {
            return false;   // nobody resets their own account
        }
        if ($actor->hasRole('admin')) {
            return true;
        }

        return $actor->hasRole('manager')
            && $actor->Facility_ID !== null
            && $target->Facility_ID === $actor->Facility_ID
            && $target->hasRole(...self::MANAGER_SCOPE);
    }
}
