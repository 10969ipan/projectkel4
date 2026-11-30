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

    public function test_store_customer_can_register_using_same_email_and_phone_as_dashboard_user(): void
    {
        Notification::fake();

        $staff = User::factory()->create([
            'role' => 'staff',
            'store_role' => null,
            'email' => 'shared@sima.test',
            'phone' => '085555666777',
            'password' => Hash::make('Dashboard#Pass99'),
            'email_verified_at' => now(),
        ]);

        // Daftar akun Store dengan email & phone yang sama persis
        $this->post(route('store.register.store'), [
            'name' => 'Shared Store Customer',
            'email' => 'shared@sima.test',
            'phone' => '085555666777',
            'password' => 'Store#Pass99!XyZ',
            'password_confirmation' => 'Store#Pass99!XyZ',
        ])->assertRedirect(route('store.verification.notice'));

        $customer = User::where('email', 'shared@sima.test')
            ->where('store_role', 'customer')
            ->first();

        $this->assertNotNull($customer);
        $this->assertNotEquals($staff->id, $customer->id);
        $customer->forceFill(['email_verified_at' => now()])->save();

        // Login ke Store menggunakan password Store
        $this->post(route('store.login.post'), [
            'email' => 'shared@sima.test',
            'password' => 'Store#Pass99!XyZ',
        ])->assertRedirect(route('store.index'));
        $this->assertAuthenticatedAs($customer);
        $this->post(route('store.logout'));

        // Login ke Dashboard menggunakan password Dashboard
        $this->post(route('login'), [
            'email' => 'shared@sima.test',
            'password' => 'Dashboard#Pass99',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
    }
}
