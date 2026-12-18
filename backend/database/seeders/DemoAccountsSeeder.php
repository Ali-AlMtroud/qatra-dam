<?php

namespace Database\Seeders;

use App\Models\Donor;
use App\Models\Role;
use App\Models\Staff;
use Illuminate\Database\Seeder;

/**
 * Gives one active staff member of each role a known password so the team can log in during development.
 * The generated data only has placeholder hashes. Run: php artisan db:seed --class=DemoAccountsSeeder
 */
class DemoAccountsSeeder extends Seeder
{
    public const PASSWORD = 'Qatra2026demo';

    public function run(): void
    {
        $rows = [];
        foreach (Role::orderBy('Role_ID')->get() as $role) {
            $staff = Staff::where('Role_ID', $role->Role_ID)->where('Is_Active', true)->orderBy('Staff_ID')->first();
            if (! $staff) {
                continue;
            }
            $staff->forceFill([
                'Password_Hash' => self::PASSWORD,   // hashed by the model cast
                'Is_Default_Password' => true,   // like a real new account: change it at the first login, then link 2FA
                'Two_Factor_Enabled' => false,
                'Two_Factor_Secret' => null,
            ])->save();
            $rows[] = [$role->Role_Name, $staff->Username, $staff->Facility_ID ? $staff->facility->Name : '-'];
        }
        $this->command?->table(['Role', 'Username', 'Facility'], $rows);
        $this->command?->info('Temporary staff password: '.self::PASSWORD.'  (the first login asks for a new password and 2FA)');

        $donor = Donor::where('Medical_Status', 'Eligible')->orderBy('Donor_ID')->first();
        $this->command?->info("Donor login: id_token = local:{$donor->Phone}  ({$donor->Full_Name}, {$donor->Blood_Type})");
    }
}
