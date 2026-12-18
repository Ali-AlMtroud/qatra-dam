<?php

namespace Tests\Feature;

use App\Contracts\PhoneVerifier;
use App\Exceptions\InvalidPhoneToken;
use App\Models\Donor;
use App\Models\Location;
use App\Services\Auth\FirebasePhoneVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Lcobucci\JWT\Token\DataSet;
use Lcobucci\JWT\UnencryptedToken;
use Modules\EmergencyNotification\Contracts\PushGateway;
use Modules\EmergencyNotification\Models\DeviceToken;
use Modules\EmergencyNotification\Models\Notification;
use Tests\TestCase;

class NotificationAndLocaleTest extends TestCase
{
    use RefreshDatabase;

    private function donor(): Donor
    {
        $city = Location::forceCreate(['Name' => 'Al-Mazzeh', 'Level' => 'City']);

        return Donor::forceCreate([
            'National_ID' => '01234567890', 'Full_Name' => 'Sara Haddad', 'Phone' => '+963933123456',
            'Blood_Type' => 'O-', 'Gender' => 'Female', 'DOB' => '1998-03-10', 'Location_ID' => $city->Location_ID,
            'Medical_Status' => 'Eligible', 'Consent_Flag' => true, 'Is_Ambassador' => false,
            'Points_Balance' => 0, 'Level' => 'Bronze',
        ]);
    }

    /** Fake FCM: records what would be sent; "dead" tokens are reported as invalid. */
    private function fakeGateway(): object
    {
        $fake = new class implements PushGateway
        {
            public array $sent = [];

            public function send(array $tokens, string $title, string $body, array $data = []): array
            {
                $this->sent[] = compact('tokens', 'title', 'body', 'data');
                $invalid = array_values(array_filter($tokens, fn ($t) => str_starts_with($t, 'dead')));

                return ['sent' => count($tokens) - count($invalid), 'failed' => count($invalid), 'invalid' => $invalid];
            }
        };
        $this->app->instance(PushGateway::class, $fake);

        return $fake;
    }

    public function test_firebase_verifier_returns_the_verified_phone(): void
    {
        $token = $this->createMock(UnencryptedToken::class);
        $token->method('claims')->willReturn(new DataSet(['phone_number' => '+963944555666'], ''));
        $auth = $this->createMock(Auth::class);
        $auth->method('verifyIdToken')->willReturn($token);

        $this->assertSame('+963944555666', (new FirebasePhoneVerifier($auth))->verify('id-token'));
    }

    public function test_firebase_verifier_rejects_invalid_tokens_and_tokens_without_phone(): void
    {
        $auth = $this->createMock(Auth::class);
        $auth->method('verifyIdToken')->willThrowException(new FailedToVerifyToken('expired'));
        try {
            (new FirebasePhoneVerifier($auth))->verify('bad');
            $this->fail('An invalid token was accepted.');
        } catch (InvalidPhoneToken) {
            $this->addToAssertionCount(1);
        }

        $noPhone = $this->createMock(UnencryptedToken::class);
        $noPhone->method('claims')->willReturn(new DataSet(['email' => 'a@b.c'], ''));
        $auth2 = $this->createMock(Auth::class);
        $auth2->method('verifyIdToken')->willReturn($noPhone);
        $this->expectException(InvalidPhoneToken::class);
        (new FirebasePhoneVerifier($auth2))->verify('email-token');
    }

    public function test_without_firebase_credentials_the_local_verifier_is_used_in_tests(): void
    {
        $this->assertSame('+963933000111', app(PhoneVerifier::class)->verify('local:+963933000111'));
    }

    public function test_device_is_registered_once_and_moves_to_the_new_user(): void
    {
        $donor = $this->donor();
        $token = $donor->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/devices', ['token' => 'fcm-abc', 'platform' => 'Web'])->assertCreated();
        $this->withToken($token)->postJson('/api/devices', ['token' => 'fcm-abc', 'platform' => 'Web'])->assertCreated();

        $this->assertSame(1, DeviceToken::count());
        $this->assertSame($donor->Donor_ID, DeviceToken::first()->Donor_ID);
        $this->assertNull(DeviceToken::first()->Staff_ID);
    }

    public function test_push_is_sent_recorded_and_dead_tokens_are_removed(): void
    {
        $fake = $this->fakeGateway();
        $donor = $this->donor();
        DeviceToken::create(['Donor_ID' => $donor->Donor_ID, 'Token' => 'fcm-live', 'Platform' => 'Web']);
        DeviceToken::create(['Donor_ID' => $donor->Donor_ID, 'Token' => 'dead-old', 'Platform' => 'Android']);

        $this->withToken($donor->createToken('t')->plainTextToken)->postJson('/api/notifications/test')
            ->assertOk()->assertJson(['sent' => 1, 'devices' => 2]);

        $this->assertSame(['fcm-live', 'dead-old'], $fake->sent[0]['tokens']);
        $this->assertSame(['fcm-live'], DeviceToken::pluck('Token')->all());
        $this->assertSame('Sent', Notification::first()->Status);
        $this->assertSame($donor->Donor_ID, Notification::first()->Donor_ID);
    }

    public function test_test_notification_without_device_is_rejected(): void
    {
        $this->fakeGateway();
        $this->withToken($this->donor()->createToken('t')->plainTextToken)->postJson('/api/notifications/test')->assertStatus(422);
    }

    public function test_messages_follow_the_interface_language(): void
    {
        $this->postJson('/api/auth/donor/login', ['id_token' => 'forged'], ['Accept-Language' => 'ar'])
            ->assertStatus(422)->assertJsonPath('errors.id_token.0', 'رمز التحقق غير صحيح أو منتهي الصلاحية.');
        $this->postJson('/api/auth/donor/login', ['id_token' => 'forged'], ['Accept-Language' => 'en'])
            ->assertJsonPath('errors.id_token.0', 'Invalid or expired verification code.');
        $this->postJson('/api/auth/donor/login', [], ['Accept-Language' => 'ar'])
            ->assertJsonPath('errors.id_token.0', 'حقل رمز التحقق مطلوب.');
    }

    public function test_cities_are_listed_with_their_governorate(): void
    {
        $gov = Location::forceCreate(['Name' => 'Damascus', 'Level' => 'Region']);
        Location::forceCreate(['Name' => 'Al-Mazzeh', 'Level' => 'City', 'Parent_ID' => $gov->Location_ID]);

        $this->getJson('/api/locations')->assertOk()->assertExactJson([
            ['id' => 2, 'name' => 'Al-Mazzeh', 'region' => 'Damascus'],
        ]);
    }
}
