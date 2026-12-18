<?php

namespace App\Http\Controllers\Auth;

use App\Contracts\PhoneVerifier;
use App\Exceptions\InvalidPhoneToken;
use App\Http\Controllers\Controller;
use App\Models\Donor;
use App\Models\Institution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Donor registration and login (Tables 3-1 and 3-2). Donors have no password: they sign in with their national ID or
 * phone number and a one-time code. The browser sends the OTP through Firebase and posts the resulting ID token here;
 * the server verifies it and trusts only the phone number inside the token.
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

    /**
     * Login step 1: national ID or phone number -> the account's phone, where the code is sent. The screen shows the
     * number masked; lookups are rate-limited per address and per identifier so numbers cannot be harvested in bulk.
     */
    public function lookup(Request $request)
    {
        $identifier = trim($request->validate(['identifier' => 'required|string|max:50'])['identifier']);
        $key = 'donor-lookup:'.$request->ip();
        $idKey = 'donor-lookup-id:'.$identifier;
        if (RateLimiter::tooManyAttempts($key, 10) || RateLimiter::tooManyAttempts($idKey, 5)) {
            throw ValidationException::withMessages(['identifier' => __('Too many attempts. Try again in a minute.')]);
        }
        RateLimiter::hit($key);
        RateLimiter::hit($idKey);

        $phone = self::normalizePhone($identifier);
        $donor = $phone
            ? Donor::where('Phone', $phone)->first()
            : Donor::where('National_ID', preg_replace('/\s+/', '', $identifier))->first();
        if (! $donor) {
            throw ValidationException::withMessages(['identifier' => __('No donor account uses this national ID or phone number. Please register.')]);
        }

        return response()->json([
            'phone' => $donor->Phone,
            'masked' => str_repeat('•', strlen($donor->Phone) - 4).substr($donor->Phone, -4),
            'by' => $phone ? 'phone' : 'national_id',
        ]);
    }

    /** 0936512408, 936512408, +963936512408 and 00963936512408 are the same mobile; anything else returns null. */
    private static function normalizePhone(string $input): ?string
    {
        if (! preg_match('/^[\s+()\-\d]+$/', $input)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $input);
        if (preg_match('/^(?:00963|963|0)?(9\d{8})$/', $digits, $m)) {
            return '+963'.$m[1];
        }

        return null;
    }

    public function login(Request $request)
    {
        $data = $request->validate(['id_token' => 'required|string']);
        $donor = Donor::where('Phone', $this->verifiedPhone($data['id_token']))->first();
        if (! $donor) {
            throw ValidationException::withMessages(['phone' => __('No donor account uses this phone number. Please register.')]);
        }

        return response()->json($this->session($donor));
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
