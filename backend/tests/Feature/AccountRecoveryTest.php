<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\Location;
use App\Models\Role;
use App\Models\Staff;
use App\Models\SystemLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lost phone: the blood bank manager (own facility) or the system admin resets a staff account. */
class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private Facility $bank;

    private Facility $other;

    protected function setUp(): void
    {
        parent::setUp();
        $city = Location::forceCreate(['Name' => 'Al-Mazzeh', 'Level' => 'City']);
        foreach (['bank' => 'Damascus Blood Bank', 'other' => 'Daraa Hospital'] as $key => $name) {
            $this->{$key} = Facility::forceCreate(['Name' => $name, 'Type' => 'Hospital', 'Location_ID' => $city->Location_ID,
                'Bed_Count' => 50, 'Status' => 'Active']);
        }
    }

    private function staff(string $role, ?Facility $facility): Staff
    {
        static $n = 0;
        $n++;

        return Staff::forceCreate([
            'Facility_ID' => $facility?->Facility_ID, 'Full_Name' => "{$role} {$n}", 'Email' => "s{$n}@test.sy", 'Username' => "staff{$n}",
            'Password_Hash' => 'Secret123456', 'Role_ID' => Role::firstOrCreate(['Role_Name' => $role])->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => true, 'Two_Factor_Secret' => 'JBSWY3DPEHPK3PXP',
        ]);
    }

    private function as(Staff $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('t', ['*'])->plainTextToken);
    }

    public function test_manager_resets_a_nurse_of_their_facility_and_the_nurse_starts_setup_again(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $nurse = $this->staff('Nurse', $this->bank);
        $nurse->createToken('lost phone', ['*']);

        $this->as($manager)->getJson('/api/accounts/staff')->assertOk()->assertJsonCount(1)->assertJsonPath('0.username', $nurse->Username);

        $res = $this->as($manager)->postJson("/api/accounts/staff/{$nurse->Staff_ID}/reset-2fa", ['reason' => 'Lost phone'])->assertOk();
        $temporary = $res->json('temporary_password');

        $nurse->refresh();
        $this->assertTrue($nurse->Is_Default_Password);
        $this->assertFalse($nurse->Two_Factor_Enabled);
        $this->assertNull($nurse->Two_Factor_Secret);
        $this->assertSame(0, $nurse->tokens()->count());   // the old sessions are gone
        $this->assertSame('Lost phone', SystemLog::where(['Entity_ID' => $nurse->Staff_ID, 'Action' => 'Reset two-factor authentication and password'])->value('Details')['reason']);
        $this->assertTrue(SystemLog::where(['Entity_ID' => $nurse->Staff_ID, 'Action' => 'staff.updated'])->exists());   // and the observer's trail
        $this->assertStringNotContainsString('Password_Hash', json_encode(SystemLog::pluck('Details')));   // secrets never copied

        // the temporary password works without a code and opens the setup screen
        $this->app['auth']->forgetGuards();
        $this->withToken('')->postJson('/api/auth/staff/login', ['username' => $nurse->Username, 'password' => $temporary])
            ->assertOk()->assertJsonPath('setup_required', true)->assertJsonPath('user.must_change_password', true);
    }

    public function test_manager_cannot_reset_staff_of_another_facility_or_another_manager(): void
    {
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $otherNurse = $this->staff('Nurse', $this->other);
        $colleague = $this->staff('Blood Bank Manager', $this->bank);

        $this->as($manager)->getJson('/api/accounts/staff')->assertOk()->assertJsonCount(0);
        foreach ([$otherNurse, $colleague, $manager] as $target) {
            $this->as($manager)->postJson("/api/accounts/staff/{$target->Staff_ID}/reset-2fa", ['reason' => 'Lost phone'])->assertForbidden();
            $this->assertTrue($target->refresh()->Two_Factor_Enabled);
        }
        $this->assertSame(0, SystemLog::count());
    }

    public function test_system_admin_resets_a_manager_and_other_roles_are_refused(): void
    {
        $admin = $this->staff('System Admin', null);
        $manager = $this->staff('Blood Bank Manager', $this->bank);
        $nurse = $this->staff('Nurse', $this->bank);

        $this->as($admin)->postJson("/api/accounts/staff/{$manager->Staff_ID}/reset-2fa", ['reason' => 'Lost phone'])->assertOk();
        $this->assertTrue($manager->refresh()->Is_Default_Password);

        $this->as($nurse)->getJson('/api/accounts/staff')->assertForbidden();
        $this->as($admin)->postJson("/api/accounts/staff/{$nurse->Staff_ID}/reset-2fa", [])->assertStatus(422);   // a reason is required
    }
}
