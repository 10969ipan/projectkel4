<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DashboardForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_user_can_request_and_reset_dashboard_password(): void
    {
        Notification::fake();

        $staff = User::factory()->create([
            'role' => 'staff',
            'email' => 'staff@sima.test',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->get(route('password.request'))->assertOk();

        $this->post(route('password.email'), ['email' => 'staff@sima.test'])
            ->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($staff, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;
            return true;
        });

        $this->assertNotNull($token);

        $this->get(route('password.reset', ['token' => $token, 'email' => 'staff@sima.test']))
            ->assertOk();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'staff@sima.test',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $staff->fresh()->password));
    }

    public function test_non_internal_customer_does_not_receive_dashboard_reset_email(): void
    {
        Notification::fake();

        $customer = User::factory()->create([
            'role' => 'pelanggan',
            'store_role' => 'customer',
            'email' => 'customer@sima.test',
        ]);

        $this->post(route('password.email'), ['email' => 'customer@sima.test'])
            ->assertSessionHas('status');

        Notification::assertNotSentTo($customer, ResetPassword::class);
    }
}
