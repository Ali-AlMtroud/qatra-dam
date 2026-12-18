<?php

namespace App\Http\Controllers\Auth;

use App\Contracts\PhoneVerifier;
use App\Exceptions\InvalidPhoneToken;
use App\Http\Controllers\Controller;
use App\Models\Donor;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Donor registration, login and password reset (Tables 3-1 and 3-2).
 * Login: phone + password. The phone is proven by OTP (Firebase ID token) when the account is created and when the
 * password is reset; the server trusts only the phone number inside the verified token.
 */
class DonorAuthController extends Controller
{
    public function __construct(private PhoneVerifier $verifier) {}

    public function register(Request $request)
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:150',
            'national_id' => 'required|string|max:50|unique:donor,National_ID',
            'gender' => 'required|in:Male,Female,Other',
            'dob' => 'required|date|before_or_equal:-18 years|after:-65 years',
            'blood_type' => ['required', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'])],
            'location_id' => 'required|integer|exists:location,Location_ID',
            'join_code' => 'nullable|string|exists:institution,Join_Code',
            'id_token' => 'required|string',
            'password' => ['required', 'confirmed', self::passwordRule()],
        ], [
            'national_id.unique' => __('This national ID is already registered. Please log in.'),
            'dob.before_or_equal' => __('Donors must be at least 18 years old.'),
        ]);
        $phone = $this->verifiedPhone($data['id_token']);
        if (Donor::where('Phone', $phone)->exists()) {
            throw ValidationException::withMessages(['phone' => __('This phone number is already registered. Please log in.')]);
        }

        $donor = Donor::create([
            'National_ID' => $data['national_id'],
            'Full_Name' => $data['full_name'],
            'Phone' => $phone,
            'Password_Hash' => $data['password'],   // hashed by the model cast
            'Blood_Type' => $data['blood_type'],
            'Gender' => $data['gender'],
            'DOB' => $data['dob'],
            'Location_ID' => $data['location_id'],
            'Medical_Status' => 'Eligible',
            'Consent_Flag' => true,
            'Is_Ambassador' => false,
            'Points_Balance' => 0,
            'Level' => 'Bronze',
            'Institution_ID' => empty($data['join_code']) ? null : Institution::where('Join_Code', $data['join_code'])->value('Institution_ID'),
        ]);

        return response()->json($this->session($donor), 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['phone' => 'required|string|max:20', 'password' => 'required|string']);
        $phone = self::normalizePhone($data['phone']);
        $key = 'donor-login:'.$phone.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['phone' => __('Too many attempts. Try again in a minute.')]);
        }

        $donor = $phone ? Donor::where('Phone', $phone)->first() : null;
        if ($donor && ! $donor->Password_Hash) {
            // accounts created before passwords existed: the phone must be verified once to set one
            throw ValidationException::withMessages(['password' => __('This account has no password yet. Use "Forgot password" to set one.')]);
        }
        if (! $donor || ! Hash::check($data['password'], $donor->Password_Hash)) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['phone' => __('The phone number or password is wrong.')]);
        }
        RateLimiter::clear($key);

        return response()->json($this->session($donor));
    }

    /** Forgot password: the OTP proves the phone, then the new password replaces the old one and old sessions end. */
    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'id_token' => 'required|string',
            'password' => ['required', 'confirmed', self::passwordRule()],
        ]);
        $donor = Donor::where('Phone', $this->verifiedPhone($data['id_token']))->first();
        if (! $donor) {
            throw ValidationException::withMessages(['phone' => __('No donor account uses this phone number. Please register.')]);
        }
        $donor->forceFill(['Password_Hash' => $data['password']])->save();
        $donor->tokens()->delete();

        return response()->json($this->session($donor) + ['message' => __('Your password was changed.')]);
    }

    private static function passwordRule(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    /** 0936512408, 936512408 and +963936512408 are the same number; anything else returns null. */
    private static function normalizePhone(string $input): ?string
    {
        $digits = preg_replace('/\D/', '', $input);
        $digits = preg_replace('/^(00963|963)/', '', $digits);
        $digits = ltrim($digits, '0');

        return preg_match('/^9\d{8}$/', $digits) ? '+963'.$digits : null;
    }

    public function me(Request $request)
    {
        $donor = $request->user();

        return response()->json($this->profile($donor) + [
            'gender' => $donor->Gender,
            'medical_status' => $donor->Medical_Status,
            'eligible' => $donor->isEligible(),
            'remaining_days' => $donor->remainingDays(),
            'points' => $donor->Points_Balance,
            'level' => $donor->Level,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function verifiedPhone(string $idToken): string
    {
        try {
            return $this->verifier->verify($idToken);
        } catch (InvalidPhoneToken $e) {
            throw ValidationException::withMessages(['id_token' => $e->getMessage()]);
        }
    }

    private function session(Donor $donor): array
    {
        return [
            'token' => $donor->createToken('donor', ['*'], now()->addDays(30))->plainTextToken,
            'user' => $this->profile($donor),
        ];
    }

    private function profile(Donor $donor): array
    {
        return [
            'type' => 'donor',
            'id' => $donor->Donor_ID,
            'name' => $donor->Full_Name,
            'blood_type' => $donor->Blood_Type,
            'role' => 'donor',
        ];
    }
}
