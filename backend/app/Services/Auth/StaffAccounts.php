<?php

namespace App\Services\Auth;

use App\Models\Role;
use App\Models\Staff;
use Illuminate\Support\Str;

/**
 * Creates staff accounts with a one-time temporary password. The first login then asks for a new password and the
 * 2FA setup (Table 3-2). The blood bank manager creates the staff of their facility; the system admin creates the
 * managers, Ministry officials and other admins. The audit trail records every account created (without secrets).
 */
class StaffAccounts
{
    /** Validation of the person's details, shared by both screens. */
    public static function rules(): array
    {
        return [
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:staff,Email',
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]+$/', 'min:4', 'max:50', 'unique:staff,Username'],
        ];
    }

    /** @return array{0: Staff, 1: string} the account and its temporary password (shown once, stored hashed) */
    public function create(array $data, string $role, ?int $facilityId): array
    {
        $password = Str::password(12, symbols: false);
        $staff = Staff::create([
            'Facility_ID' => $facilityId,
            'Full_Name' => $data['full_name'],
            'Email' => $data['email'],
            'Username' => $data['username'],
            'Password_Hash' => $password,          // hashed by the model cast
            'Role_ID' => Role::firstOrCreate(['Role_Name' => Staff::ROLES[$role]])->Role_ID,
            'Is_Default_Password' => true,         // the first login opens the setup screen
            'Is_Active' => true,
            'Two_Factor_Enabled' => false,
        ]);

        return [$staff->load(['role', 'facility']), $password];
    }

    public static function present(Staff $staff, string $password): array
    {
        return [
            'id' => $staff->Staff_ID,
            'name' => $staff->Full_Name,
            'username' => $staff->Username,
            'role' => $staff->roleKey(),
            'facility' => $staff->facility?->Name,
            'temporary_password' => $password,
            'message' => __('The account was created. Give the temporary password to the employee in person.'),
        ];
    }
}
