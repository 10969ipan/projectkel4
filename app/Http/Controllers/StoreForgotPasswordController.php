<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class StoreForgotPasswordController extends Controller
{
    public function showForgotForm()
    {
        return view('store-forgot-password');
    }

    public function sendReset(Request $request, WhatsAppService $waService)
    {
        $method = $request->input('method', 'email');

        if ($method === 'whatsapp') {
            return $this->sendWhatsAppOtp($request, $waService);
        }

        $request->validate([
            'email' => 'required|email',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $user = User::where('email', $request->email)
            ->where(function ($q) {
                $q->where('store_role', 'customer')->orWhereIn('role', ['customer', 'pelanggan']);
            })
            ->first();

        if (!$user) {
            return back()->with('success', 'Jika email terdaftar, tautan reset password telah dikirim ke email Anda.');
        }

        $token = Password::broker()->createToken($user);
        $resetUrl = route('store.password.reset.token', ['token' => $token, 'email' => $user->email]);
        $user->notify(new CustomResetPasswordNotification($resetUrl, 'Pharmacare'));

        return back()->with('success', 'Tautan reset password telah dikirim ke email Anda. Silakan periksa kotak masuk atau folder spam.');
    }

    private function sendWhatsAppOtp(Request $request, WhatsAppService $waService)
    {
        $request->validate([
            'phone' => 'required|string',
        ]);

        $user = User::where('phone', $request->phone)
            ->where(function ($q) {
                $q->where('store_role', 'customer')->orWhereIn('role', ['customer', 'pelanggan']);
            })
            ->first();

        if (!$user) {
            return back()
                ->withInput($request->only('phone', 'method'))
                ->with('error', 'Nomor WhatsApp tidak ditemukan dalam sistem kami.');
        }

        $otp = sprintf('%06d', mt_rand(100000, 999999));
        $expiresAt = Carbon::now()->addMinutes(5);

        DB::table('whatsapp_otps')->updateOrInsert(
            ['phone' => $request->phone],
            [
                'otp' => $otp,
                'expires_at' => $expiresAt,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]
        );

        $message = "Halo {$user->name},\n\nKode OTP Anda untuk reset password Pharmacare adalah: *{$otp}*.\n\nKode ini berlaku selama 5 menit. JANGAN BERIKAN KODE INI KEPADA SIAPAPUN.";
        $sent = $waService->sendMessage($request->phone, $message);

        if ($sent) {
            session(['reset_phone' => $request->phone]);
            return redirect()->route('store.password.verify')->with('success', 'Kode OTP telah dikirim ke WhatsApp Anda.');
        }

        return back()
            ->withInput($request->only('phone', 'method'))
            ->with('error', 'Gagal mengirim kode OTP ke WhatsApp. Silakan coba lagi.');
    }

    public function showVerifyForm()
    {
        if (!session('reset_phone')) {
            return redirect()->route('store.password.request');
        }
        return view('store-verify-otp');
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ]);

        $phone = session('reset_phone');
        if (!$phone) {
            return redirect()->route('store.password.request')->with('error', 'Sesi telah berakhir. Silakan ulangi proses.');
        }

        $record = DB::table('whatsapp_otps')->where('phone', $phone)->first();

        if (!$record) {
            return back()->with('error', 'Kode OTP tidak valid atau belum di-generate.');
        }

        if (Carbon::now()->greaterThan($record->expires_at)) {
            return back()->with('error', 'Kode OTP telah kedaluwarsa. Silakan minta kode baru.');
        }

        if ($record->otp !== $request->otp) {
            return back()->with('error', 'Kode OTP salah.');
        }

        session(['otp_verified' => true]);
        return redirect()->route('store.password.reset.form')->with('success', 'Verifikasi berhasil. Silakan buat password baru.');
    }

    public function showResetForm()
    {
        if (!session('otp_verified') || !session('reset_phone')) {
            return redirect()->route('store.password.request');
        }
        return view('store-reset-password');
    }

    public function showEmailResetForm(Request $request, string $token)
    {
        return view('store-reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request)
    {
        if ($request->filled('token')) {
            $request->validate([
                'token' => 'required',
                'email' => 'required|email',
                'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(8)->mixedCase()->numbers()->uncompromised()],
            ]);

            $user = User::where('email', $request->email)
                ->where(function ($q) {
                    $q->where('store_role', 'customer')->orWhereIn('role', ['customer', 'pelanggan']);
                })
                ->first();

            if (!$user) {
                return back()->with('error', 'Token reset password atau email tidak valid.');
            }

            if (Hash::check($request->password, $user->password)) {
                return back()->with('error', 'Password baru tidak boleh sama dengan password Anda saat ini.');
            }

            $status = Password::reset(
                $request->only('email', 'password', 'password_confirmation', 'token'),
                function (User $user, string $password) {
                    $user->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                    ])->save();

                    event(new PasswordReset($user));
                }
            );

            if ($status === Password::PASSWORD_RESET) {
                return redirect()->route('store.login')->with('success', 'Password berhasil diubah. Silakan masuk dengan password baru Anda.');
            }

            return back()->with('error', 'Token reset password tidak valid atau sudah kedaluwarsa.');
        }

        $request->validate([
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(8)->mixedCase()->numbers()->uncompromised()],
        ]);

        $phone = session('reset_phone');
        if (!session('otp_verified') || !$phone) {
            return redirect()->route('store.password.request')->with('error', 'Sesi tidak valid.');
        }

        $user = User::where('phone', $phone)
            ->where(function ($q) {
                $q->where('store_role', 'customer')->orWhereIn('role', ['customer', 'pelanggan']);
            })
            ->first();

        if ($user) {
            if (Hash::check($request->password, $user->password)) {
                return back()->with('error', 'Password baru tidak boleh sama dengan password Anda saat ini.');
            }

            $user->password = Hash::make($request->password);
            $user->save();
        }

        DB::table('whatsapp_otps')->where('phone', $phone)->delete();
        $request->session()->forget(['reset_phone', 'otp_verified']);

        return redirect()->route('store.login')->with('success', 'Password berhasil diubah. Silakan masuk dengan password baru Anda.');
    }
}
