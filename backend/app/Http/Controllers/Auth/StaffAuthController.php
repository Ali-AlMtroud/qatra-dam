<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Models\SystemLog;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Staff login (Table 3-2): email + password, then the 2FA code. Covers every staff role, the institution admin and
 * the system admin. On the first login the temporary password must be changed and 2FA enabled before any other screen
 * opens. A forgotten password is reset through a one-time link sent to the account's email; 2FA stays required.
 */
class StaffAuthController extends Controller
{
    /** Abilities of a token that may only finish the first-login setup. */
    private const SETUP = ['account:setup'];

    /** Minutes a password-reset link stays valid. */
    private const RESET_MINUTES = 60;

    public function __construct(private TwoFactor $twoFactor) {}

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:150',
            'password' => 'required|string',
            'code' => 'nullable|digits:6',
        ]);
        $email = strtolower(trim($data['email']));
        $key = 'staff-login:'.$email.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('Too many attempts. Try again in a minute.')]);
        }

        $staff = Staff::with('role')->where('Email', $email)->first();
        if (! $staff || ! $this->passwordMatches($staff, $data['password'])) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => __('The email or password is wrong.')]);
        }
        abort_unless($staff->Is_Active, 403, __('This account is deactivated.'));
        abort_if($staff->facility?->Status === 'Frozen', 403, __('Your facility is frozen. Contact the system administrator.'));

        if ($staff->Two_Factor_Enabled && ! $staff->Is_Default_Password) {
            if (empty($data['code'])) {
                return response()->json(['requires_2fa' => true]);
            }
            if (! $this->twoFactor->verify($staff->Two_Factor_Secret, $data['code'])) {
                RateLimiter::hit($key);
                throw ValidationException::withMessages(['code' => __('The verification code is wrong.')]);
            }
        }
        RateLimiter::clear($key);

        $setup = $staff->Is_Default_Password || ! $staff->Two_Factor_Enabled;
        $staff->forceFill(['Last_Login' => now()])->save();
        $token = $staff->createToken('staff', $setup ? self::SETUP : ['*'], now()->addHours(12));

        return response()->json([
            'token' => $token->plainTextToken,
            'setup_required' => $setup,   // the frontend opens the "change password + enable 2FA" screen
            'user' => $this->profile($staff),
        ]);
    }

    /**
     * Forgot password, step 1: email a one-time reset link. The answer is the same whether or not the email exists,
     * so the form cannot be used to find out who works where.
     */
    public function forgotPassword(Request $request)
    {
        $email = strtolower(trim($request->validate(['email' => 'required|email|max:150'])['email']));
        $staff = Staff::where('Email', $email)->where('Is_Active', true)->first();
        if ($staff) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $email],
                ['token' => Hash::make($token), 'created_at' => now()],
            );
            $link = rtrim(config('app.frontend_url'), '/').'/reset-password?'.http_build_query(['email' => $email, 'token' => $token]);
            Mail::raw(
                "مرحباً {$staff->Full_Name}،\n\nطلبتَ إعادة تعيين كلمة المرور لحسابك في قطرة دم. افتح الرابط خلال ".self::RESET_MINUTES." دقيقة:\n{$link}\n\nإذا لم تطلب ذلك فتجاهل هذه الرسالة؛ كلمة مرورك الحالية تبقى كما هي.\n\n"
                ."Hello {$staff->Full_Name}, open this link within ".self::RESET_MINUTES." minutes to reset your Qatra Dam password:\n{$link}",
                fn ($m) => $m->to($email)->subject('قطرة دم: إعادة تعيين كلمة المرور / Password reset'),
            );
        }

        return response()->json(['message' => __('If this email belongs to an account, a reset link was sent to it.')]);
    }

    /** Forgot password, step 2: the link's token sets a new password; every open session is signed out. */
    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:150',
            'token' => 'required|string',
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $email = strtolower(trim($data['email']));
        $row = DB::table('password_reset_tokens')->where('email', $email)->first();
        $valid = $row && Hash::check($data['token'], $row->token)
            && now()->subMinutes(self::RESET_MINUTES)->lt($row->created_at);
        $staff = $valid ? Staff::where('Email', $email)->where('Is_Active', true)->first() : null;
        if (! $staff) {
            throw ValidationException::withMessages(['token' => __('This reset link is invalid or has expired. Ask for a new one.')]);
        }

        DB::transaction(function () use ($staff, $data, $email) {
            $staff->forceFill(['Password_Hash' => $data['password'], 'Is_Default_Password' => false])->save();
            $staff->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            SystemLog::create([
                'Staff_ID' => $staff->Staff_ID,
                'Facility_ID' => $staff->Facility_ID,
                'Action' => 'Password reset by email link',
                'Entity_Affected' => 'staff',
                'Entity_ID' => $staff->Staff_ID,
                'Timestamp' => now(),
                'Details' => ['username' => $staff->Username],
            ]);
        });

        return response()->json(['message' => __('Your password was changed. Sign in with the new password.')]);
    }

    /** First login step 1: replace the temporary password. */
    public function changePassword(Request $request)
    {
        $staff = $request->user();
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        if (! $this->passwordMatches($staff, $data['current_password'])) {
            throw ValidationException::withMessages(['current_password' => __('The current password is wrong.')]);
        }
        $staff->forceFill(['Password_Hash' => $data['password'], 'Is_Default_Password' => false])->save();

        return response()->json(['message' => __('Password changed.')]);
    }

    /** First login step 2: create a secret and show it as a QR code. */
    public function twoFactorSetup(Request $request)
    {
        $staff = $request->user();
        $secret = $this->twoFactor->newSecret();
        $staff->forceFill(['Two_Factor_Secret' => $secret, 'Two_Factor_Enabled' => false])->save();

        return response()->json(['secret' => $secret, 'otpauth_uri' => $this->twoFactor->otpauthUri($staff->Username, $secret)]);
    }

    /** First login step 3: confirm the first code; the setup token is replaced by a full token. */
    public function twoFactorConfirm(Request $request)
    {
        $staff = $request->user();
        $data = $request->validate(['code' => 'required|digits:6']);
        abort_if($staff->Is_Default_Password, 409, __('Change the temporary password first.'));
        abort_unless($staff->Two_Factor_Secret, 409, __('Start the two-factor setup first.'));
        if (! $this->twoFactor->verify($staff->Two_Factor_Secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('The verification code is wrong.')]);
        }
        $staff->forceFill(['Two_Factor_Enabled' => true])->save();
        $staff->currentAccessToken()->delete();

        return response()->json([
            'token' => $staff->createToken('staff', ['*'], now()->addHours(12))->plainTextToken,
            'user' => $this->profile($staff->load('role')),
        ]);
    }

    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()->load('role', 'facility')));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** Seeded demo hashes are not bcrypt; treat any unreadable hash as a wrong password instead of an error. */
    private function passwordMatches(Staff $staff, string $password): bool
    {
        try {
            return Hash::check($password, $staff->Password_Hash);
        } catch (\RuntimeException) {
            return false;
        }
    }

    private function profile(Staff $staff): array
    {
        return [
            'type' => 'staff',
            'id' => $staff->Staff_ID,
            'name' => $staff->Full_Name,
            'username' => $staff->Username,
            'email' => $staff->Email,
            'role' => $staff->roleKey(),
            'role_name' => $staff->role?->Role_Name,
            'facility_id' => $staff->Facility_ID,
            'facility' => $staff->relationLoaded('facility') ? $staff->facility?->Name : null,
            'two_factor_enabled' => (bool) $staff->Two_Factor_Enabled,
            'must_change_password' => (bool) $staff->Is_Default_Password,
        ];
    }
}
