<?php

namespace Tests\Feature;

use App\Models\Donor;
use App\Models\Location;
use App\Models\Role;
use App\Models\Staff;
use App\Services\Auth\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $attributes = []): Staff
    {
        $role = Role::firstOrCreate(['Role_Name' => 'Nurse']);

        return Staff::forceCreate($attributes + [
            'Full_Name' => 'Test Nurse', 'Email' => 'nurse@test.sy', 'Username' => 'tnurse',
            'Password_Hash' => 'Secret123456', 'Role_ID' => $role->Role_ID,
            'Is_Default_Password' => false, 'Is_Active' => true, 'Two_Factor_Enabled' => false,
        ]);
    }

    private function location(): Location
    {
        $country = Location::forceCreate(['Name' => 'Syria', 'Level' => 'Country']);

        return Location::forceCreate(['Name' => 'Al-Mazzeh', 'Level' => 'City', 'Parent_ID' => $country->Location_ID]);
    }

    public function test_staff_with_wrong_password_is_rejected(): void
    {
        $this->staff();
        $this->postJson('/api/auth/staff/login', ['username' => 'tnurse', 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('username');
    }

    public function test_deactivated_staff_cannot_log_in(): void
    {
        $this->staff(['Is_Active' => false]);
        $this->postJson('/api/auth/staff/login', ['username' => 'tnurse', 'password' => 'Secret123456'])->assertStatus(403);
    }

    public function test_first_login_gets_a_setup_token_that_cannot_open_staff_screens(): void
    {
        $this->staff(['Is_Default_Password' => true]);
        $res = $this->postJson('/api/auth/staff/login', ['username' => 'tnurse', 'password' => 'Secret123456'])
            ->assertOk()->assertJson(['setup_required' => true]);
        $this->withToken($res['token'])->getJson('/api/staff/me')->assertStatus(403);
    }

    public function test_first_login_flow_change_password_then_enable_2fa(): void
    {
        $this->staff(['Is_Default_Password' => true]);
        $token = $this->postJson('/api/auth/staff/login', ['username' => 'tnurse', 'password' => 'Secret123456'])['token'];

        $this->withToken($token)->postJson('/api/auth/staff/password', [
            'current_password' => 'Secret123456', 'password' => 'NewPass2026x', 'password_confirmation' => 'NewPass2026x',
        ])->assertOk();
        $secret = $this->withToken($token)->postJson('/api/auth/staff/2fa/setup')->assertOk()['secret'];
        $full = $this->withToken($token)->postJson('/api/auth/staff/2fa/confirm', [
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertOk()['token'];

        $this->app['auth']->forgetGuards();
        $this->withToken($full)->getJson('/api/staff/me')->assertOk()->assertJson(['role' => 'nurse']);
    }

    public function test_staff_with_2fa_must_send_a_valid_code(): void
    {
        $secret = (new TwoFactor)->newSecret();
        $this->staff(['Two_Factor_Enabled' => true, 'Two_Factor_Secret' => $secret]);
        $login = ['username' => 'tnurse', 'password' => 'Secret123456'];

        $this->postJson('/api/auth/staff/login', $login)->assertOk()->assertJson(['requires_2fa' => true]);
        $this->postJson('/api/auth/staff/login', $login + ['code' => '000000'])->assertStatus(422);
        $this->postJson('/api/auth/staff/login', $login + ['code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertOk()->assertJson(['setup_required' => false]);
    }

    public function test_donor_registers_with_verified_phone_and_cannot_register_twice(): void
    {
        $city = $this->location();
        $body = [
            'full_name' => 'Sara Haddad', 'national_id' => '01234567890', 'gender' => 'Female', 'dob' => '1998-03-10',
            'blood_type' => 'O+', 'location_id' => $city->Location_ID, 'id_token' => 'local:+963933123456',
        ];
        $this->postJson('/api/auth/donor/register', $body)->assertCreated()->assertJsonPath('user.blood_type', 'O+');
        $this->assertSame('+963933123456', Donor::first()->Phone);

        $this->postJson('/api/auth/donor/register', $body)->assertStatus(422)->assertJsonValidationErrors('national_id');
    }

    public function test_registration_needs_every_field_an_adult_donor_and_a_verified_phone(): void
    {
        $city = $this->location();
        $body = [
            'full_name' => 'Rami Saleh', 'national_id' => '01122334455', 'gender' => 'Male', 'dob' => '1995-06-01',
            'blood_type' => 'A+', 'location_id' => $city->Location_ID, 'id_token' => 'local:+963955111222',
        ];

        $this->postJson('/api/auth/donor/register', array_diff_key($body, ['national_id' => 0]))
            ->assertStatus(422)->assertJsonValidationErrors('national_id');
        $this->postJson('/api/auth/donor/register', ['dob' => now()->subYears(16)->toDateString()] + $body)
            ->assertStatus(422)->assertJsonValidationErrors('dob');   // younger than 18
        $this->postJson('/api/auth/donor/register', ['id_token' => 'forged'] + $body)
            ->assertStatus(422)->assertJsonValidationErrors('id_token');   // the OTP was not verified
        $this->assertSame(0, Donor::count());
    }

    public function test_donor_login_rejects_a_bad_token_and_role_middleware_blocks_staff_routes(): void
    {
        $city = $this->location();
        $this->postJson('/api/auth/donor/register', [
            'full_name' => 'Ali Omar', 'national_id' => '09876543210', 'gender' => 'Male', 'dob' => '1990-01-01',
            'blood_type' => 'Unknown', 'location_id' => $city->Location_ID, 'id_token' => 'local:+963944000111',
        ])->assertCreated();

        $this->postJson('/api/auth/donor/login', ['id_token' => 'forged'])->assertStatus(422);
        $token = $this->postJson('/api/auth/donor/login', ['id_token' => 'local:+963944000111'])->assertOk()['token'];

        $this->withToken($token)->getJson('/api/donor/me')->assertOk()->assertJson(['eligible' => true]);
        $this->withToken($token)->getJson('/api/staff/me')->assertStatus(403);
    }
}
