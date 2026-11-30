<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardForgotPasswordController extends Controller
{
    public function showForgotForm(): View
    {
        return view('auth.forgot-password');
    }

    public function sendOtp(Request $request, WhatsAppService $waService): RedirectResponse
    {
        $request->validate([
            'phone' => 'required|string',
        ], [
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
        ]);

        $user = $this->findInternalUserByPhone($request->phone);

        if (!$user) {
            return back()
                ->withInput($request->only('phone'))
                ->withErrors(['phone' => 'Nomor WhatsApp tidak terdaftar sebagai akun dashboard.']);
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

        $message = "Halo {$user->name},\n\nKode OTP Anda untuk reset password Dashboard SIMA-APOTEK adalah: *{$otp}*.\n\nKode ini berlaku selama 5 menit. JANGAN BERIKAN KODE INI KEPADA SIAPAPUN.";
        $sent = $waService->sendMessage($request->phone, $message);

        if ($sent) {
            session([
                'dashboard_reset_phone' => $request->phone,
                'dashboard_otp_verified' => false,
            ]);

            return redirect()
                ->route('password.verify')
                ->with('status', 'Kode OTP telah dikirim ke WhatsApp Anda.');
        }

        return back()
            ->withInput($request->only('phone'))
            ->withErrors(['phone' => 'Gagal mengirim kode OTP ke WhatsApp. Silakan coba lagi.']);
    }

    public function showVerifyForm(): View|RedirectResponse
    {
        if (!session('dashboard_reset_phone')) {
            return redirect()->route('password.request');
        }

        return view('auth.verify-otp', [
            'phone' => session('dashboard_reset_phone'),
        ]);
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $request->validate([
            'otp' => 'required|string|size:6',
        ], [
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.size' => 'Kode OTP harus 6 digit.',
        ]);

        $phone = session('dashboard_reset_phone');
        if (!$phone) {
            return redirect()
                ->route('password.request')
                ->withErrors(['phone' => 'Sesi telah berakhir. Silakan ulangi proses.']);
        }

        $record = DB::table('whatsapp_otps')->where('phone', $phone)->first();

        if (!$record) {
            return back()->withErrors(['otp' => 'Kode OTP tidak valid atau belum dibuat.']);
        }

        if (Carbon::now()->greaterThan($record->expires_at)) {
            return back()->withErrors(['otp' => 'Kode OTP telah kedaluwarsa. Silakan minta kode baru.']);
        }

        if ($record->otp !== $request->otp) {
            return back()->withErrors(['otp' => 'Kode OTP salah.']);
        }

        session(['dashboard_otp_verified' => true]);

        return redirect()
            ->route('password.reset')
            ->with('status', 'Verifikasi berhasil. Silakan buat password baru.');
    }

    public function showResetForm(): View|RedirectResponse
    {
        if (!session('dashboard_otp_verified') || !session('dashboard_reset_phone')) {
            return redirect()->route('password.request');
        }

        return view('auth.reset-password');
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ], [
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $phone = session('dashboard_reset_phone');
        if (!session('dashboard_otp_verified') || !$phone) {
            return redirect()
                ->route('password.request')
                ->withErrors(['phone' => 'Sesi tidak valid. Silakan ulangi proses.']);
        }

        $user = $this->findInternalUserByPhone($phone);
        if (!$user) {
            return redirect()
                ->route('password.request')
                ->withErrors(['phone' => 'Akun tidak ditemukan.']);
        }

        if (Hash::check($request->password, $user->password)) {
            return back()->withErrors(['password' => 'Password baru tidak boleh sama dengan password Anda saat ini.']);
        }

        $user->forceFill([
            'password' => Hash::make($request->password),
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('whatsapp_otps')->where('phone', $phone)->delete();
        $request->session()->forget(['dashboard_reset_phone', 'dashboard_otp_verified']);

        return redirect()
            ->route('login')
            ->with('status', 'Password Anda berhasil direset. Silakan masuk dengan password baru.');
    }

    private function findInternalUserByPhone(string $phone): ?User
    {
        return User::where('phone', $phone)
            ->where(function ($query) {
                $query->whereNull('store_role')
                    ->whereNotIn('role', ['customer', 'pelanggan']);
            })
            ->first();
    }
}
