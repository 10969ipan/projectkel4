<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DashboardForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_user_can_reset_dashboard_password_via_email(): void
    {
        Notification::fake();

        $staff = User::factory()->create([
            'role' => 'staff',
            'email' => 'staff@sima.test',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->post(route('password.email'), [
            'method' => 'email',
            'email' => 'staff@sima.test',
        ])->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($staff, CustomResetPasswordNotification::class, function ($notification) use ($staff, &$token) {
            $mail = $notification->toMail($staff);
            parse_str(parse_url($mail->actionUrl, PHP_URL_QUERY) ?? '', $query);
            $pathParts = explode('/', trim(parse_url($mail->actionUrl, PHP_URL_PATH) ?? '', '/'));
            $token = end($pathParts);
            return true;
        });

        $this->assertNotNull($token);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'staff@sima.test',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $staff->fresh()->password));
    }

    public function test_internal_user_can_reset_dashboard_password_via_whatsapp_otp(): void
    {
        $staff = User::factory()->create([
            'role' => 'staff',
            'email' => 'staffwa@sima.test',
            'phone' => '081234567890',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->mock(WhatsAppService::class, function ($mock) {
            $mock->shouldReceive('sendMessage')
                ->once()
                ->with('081234567890', \Mockery::type('string'))
                ->andReturn(true);
        });

        $this->post(route('password.email'), [
            'method' => 'whatsapp',
            'phone' => '081234567890',
        ])->assertRedirect(route('password.verify'));

        $otpRecord = DB::table('whatsapp_otps')->where('phone', '081234567890')->first();
        $this->assertNotNull($otpRecord);

        $this->post(route('password.verify.submit'), ['otp' => $otpRecord->otp])
            ->assertRedirect(route('password.reset'));

        $this->post(route('password.update'), [
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $staff->fresh()->password));
        $this->assertDatabaseMissing('whatsapp_otps', ['phone' => '081234567890']);
    }

    public function test_non_internal_customer_cannot_request_dashboard_whatsapp_otp(): void
    {
        User::factory()->create([
            'role' => 'pelanggan',
            'store_role' => 'customer',
            'phone' => '089999999999',
        ]);

        $this->mock(WhatsAppService::class, function ($mock) {
            $mock->shouldNotReceive('sendMessage');
        });

        $this->post(route('password.email'), [
            'method' => 'whatsapp',
            'phone' => '089999999999',
        ])->assertSessionHasErrors('phone');
    }
}
