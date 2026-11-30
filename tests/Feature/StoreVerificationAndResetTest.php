<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
use App\Notifications\StoreVerifyEmailNotification;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class StoreVerificationAndResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_customer_registration_requires_verification_and_can_verify_via_email(): void
    {
        Notification::fake();

        $this->post(route('store.register.store'), [
            'name' => 'Pelanggan Baru',
            'email' => 'pelanggan@test.com',
            'phone' => '081111222333',
            'password' => 'SimaApotek#2026!XyZ',
            'password_confirmation' => 'SimaApotek#2026!XyZ',
        ])->assertRedirect(route('store.verification.notice'));

        $user = User::where('email', 'pelanggan@test.com')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at);
        $this->assertGuest();

        Notification::assertSentTo($user, StoreVerifyEmailNotification::class);

        // Login sebelum verifikasi harus diarahkan ke halaman verifikasi
        $this->post(route('store.login.post'), [
            'email' => 'pelanggan@test.com',
            'password' => 'SimaApotek#2026!XyZ',
        ])->assertRedirect(route('store.verification.notice'));

        // Klik tautan signed verification email
        $verifyUrl = URL::temporarySignedRoute(
            'store.verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->get($verifyUrl)->assertRedirect(route('store.index'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_store_customer_can_verify_new_account_via_whatsapp_otp(): void
    {
        Notification::fake();

        $this->post(route('store.register.store'), [
            'name' => 'Pelanggan WA',
            'email' => 'pelangganwa@test.com',
            'phone' => '082222333444',
            'password' => 'SimaApotek#2026!XyZ',
            'password_confirmation' => 'SimaApotek#2026!XyZ',
        ])->assertRedirect(route('store.verification.notice'));

        $user = User::where('email', 'pelangganwa@test.com')->first();

        $this->mock(WhatsAppService::class, function ($mock) {
            $mock->shouldReceive('sendMessage')
                ->once()
                ->with('082222333444', \Mockery::type('string'))
                ->andReturn(true);
        });

        $this->post(route('store.verification.whatsapp.send'), ['phone' => '082222333444'])
            ->assertSessionHas('success');

        $otp = DB::table('whatsapp_otps')->where('phone', '082222333444')->value('otp');
        $this->assertNotNull($otp);

        $this->post(route('store.verification.whatsapp.verify'), ['otp' => $otp])
            ->assertRedirect(route('store.index'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($user);
    }

    public function test_store_forgot_password_supports_email_and_whatsapp(): void
    {
        Notification::fake();

        $customer = User::factory()->create([
            'role' => null,
            'store_role' => 'customer',
            'email' => 'custreset@test.com',
            'phone' => '083333444555',
            'password' => Hash::make('OldPass123!'),
            'email_verified_at' => now(),
        ]);

        // Test 1: Email reset link
        $this->post(route('store.password.email'), [
            'method' => 'email',
            'email' => 'custreset@test.com',
        ])->assertSessionHas('success');

        Notification::assertSentTo($customer, CustomResetPasswordNotification::class);

        // Test 2: WhatsApp OTP
        $this->mock(WhatsAppService::class, function ($mock) {
            $mock->shouldReceive('sendMessage')
                ->once()
                ->with('083333444555', \Mockery::type('string'))
                ->andReturn(true);
        });

        $this->post(route('store.password.email'), [
            'method' => 'whatsapp',
            'phone' => '083333444555',
        ])->assertRedirect(route('store.password.verify'));
    }
}
