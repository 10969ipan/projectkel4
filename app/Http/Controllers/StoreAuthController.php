<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Notifications\StoreVerifyEmailNotification;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Str;

class StoreAuthController extends Controller
{
    /** Tampilkan halaman login Pharmacare */
    public function showLogin()
    {
        if (Auth::check()) {
            $user = Auth::user();
            // Jika Admin/Staff nyasar ke sini, biarkan mereka tetap di Store atau arahkan ke Beranda Store
            if ($user->isInternal()) {
                return redirect()->route('store.index');
            }
            return redirect()->route('store.index');
        }
        return view('store-login');
    }

    /** Proses login dari form Pharmacare */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required',
        ]);

        // 1. Cari akun pelanggan Store berdasarkan email, lalu verifikasi password
        $user = \App\Models\User::where('email', $credentials['email'])
            ->where(function ($query) {
                $query->where('store_role', 'customer')
                    ->orWhereIn('role', ['customer', 'pelanggan']);
            })
            ->first();

        if ($user && Hash::check($credentials['password'], $user->password)) {
            // 2. Cek Role: Admin dan Staff tidak dikenal di sistem Store
            if ($user->isInternal()) {
                return back()->withErrors([
                    'email' => 'Email atau password yang Anda masukkan salah.',
                ])->withInput($request->only('email'));
            }

            // 2b. Cek Verifikasi Akun Pelanggan
            if (is_null($user->email_verified_at)) {
                session(['store_pending_verify_user_id' => $user->id]);
                return redirect()->route('store.verification.notice')
                    ->with('error', 'Akun Anda belum diverifikasi. Silakan verifikasi melalui Email atau Nomor WhatsApp.');
            }

            // 3. Jika oke, baru login
            Auth::login($user, $request->has('remember'));
            $request->session()->regenerate();

            // Pindahkan cart dari session ke database jika ada
            $sessionCart = session()->get('cart', []);
            foreach ($sessionCart as $id => $details) {
                // Logika pemindahan cart bisa ditambahkan di sini jika diperlukan
            }

            return redirect()->intended(route('store.index'))->with('success', 'Selamat datang di Pharmacare!');
        }

        return back()->withErrors([
            'email' => 'Email atau password yang Anda masukkan salah.',
        ])->withInput($request->only('email'));
    }

    /** Tampilkan halaman registrasi Pharmacare */
    public function showRegister()
    {
        if (Auth::check()) {
            return redirect()->route('store.index');
        }
        return view('store-register');
    }

    /** Proses registrasi akun baru */
    public function register(\App\Http\Requests\StoreRegisterRequest $request)
    {
        // $request sudah divalidasi oleh StoreRegisterRequest, namun kita perlu update StoreRegisterRequest
        // Jika StoreRegisterRequest belum menerima phone, kita biarkan atau kita manual tambahkan di Request tersebut.
        // Di sini langsung ambil dari request.
        
        // Buat user baru dengan role customer (belum terverifikasi)
        $user = User::create([
            'name'       => $request->name,
            'email'      => $request->email,
            'phone'      => $request->phone,
            'password'   => Hash::make($request->password),
            'role'       => null,           // Bukan staff internal
            'store_role' => 'customer',     // role untuk toko
            'paylater_limit' => 0,
            'email_verified_at' => null,
        ]);

        session(['store_pending_verify_user_id' => $user->id]);
        $sent = $this->dispatchStoreEmailVerification($user);

        return redirect()
            ->route('store.verification.notice')
            ->with(
                $sent ? 'success' : 'error',
                $sent
                    ? 'Akun berhasil dibuat! Tautan verifikasi telah dikirim ke email Anda. Anda juga dapat memverifikasi lewat WhatsApp.'
                    : 'Akun dibuat, namun gagal mengirim email verifikasi. Anda dapat mencoba kirim ulang atau verifikasi lewat WhatsApp.'
            );
    }

    public function showVerificationNotice()
    {
        $user = $this->getPendingVerificationUser();
        if (!$user) {
            return redirect()->route('store.login');
        }

        if (!is_null($user->email_verified_at)) {
            session()->forget(['store_pending_verify_user_id', 'store_verify_phone', 'store_verify_otp_sent']);
            return redirect()->route('store.login')->with('success', 'Akun Anda sudah terverifikasi. Silakan masuk.');
        }

        return view('store-verify-account', [
            'user' => $user,
            'otpSent' => (bool) session('store_verify_otp_sent'),
            'verifyPhone' => session('store_verify_phone', $user->phone),
        ]);
    }

    public function resendVerificationEmail()
    {
        $user = $this->getPendingVerificationUser();
        if (!$user) {
            return redirect()->route('store.login');
        }

        if ($this->dispatchStoreEmailVerification($user)) {
            return back()->with('success', 'Tautan verifikasi baru telah dikirim ke email ' . $user->email . '.');
        }

        return back()->with('error', 'Gagal mengirim email verifikasi. Pastikan konfigurasi SMTP aktif atau gunakan verifikasi WhatsApp.');
    }

    public function verifyEmailLink(Request $request, int $id, string $hash)
    {
        $user = User::findOrFail($id);

        if (!hash_equals((string) $hash, sha1($user->email))) {
            abort(403, 'Tautan verifikasi tidak valid.');
        }

        if (is_null($user->email_verified_at)) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        session()->forget(['store_pending_verify_user_id', 'store_verify_phone', 'store_verify_otp_sent']);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('store.index')->with('success', 'Email berhasil diverifikasi! Selamat berbelanja di Pharmacare 🎉');
    }

    public function sendVerificationWhatsapp(Request $request, WhatsAppService $waService)
    {
        $user = $this->getPendingVerificationUser();
        if (!$user) {
            return redirect()->route('store.login');
        }

        $request->validate([
            'phone' => 'required|string|max:20',
        ], [
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
        ]);

        $phone = $request->phone;
        if ($user->phone !== $phone) {
            $user->update(['phone' => $phone]);
        }

        $otp = sprintf('%06d', mt_rand(100000, 999999));
        DB::table('whatsapp_otps')->updateOrInsert(
            ['phone' => $phone],
            [
                'otp' => $otp,
                'expires_at' => Carbon::now()->addMinutes(5),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]
        );

        $message = "Halo {$user->name},\n\nKode OTP verifikasi akun Pharmacare Anda adalah: *{$otp}*.\n\nKode ini berlaku selama 5 menit.";
        if ($waService->sendMessage($phone, $message)) {
            session([
                'store_verify_phone' => $phone,
                'store_verify_otp_sent' => true,
            ]);

            return back()->with('success', 'Kode OTP verifikasi telah dikirim ke WhatsApp ' . $phone . '.');
        }

        return back()->with('error', 'Gagal mengirim kode OTP ke WhatsApp. Silakan coba lagi.');
    }

    public function verifyWhatsappOtp(Request $request)
    {
        $user = $this->getPendingVerificationUser();
        if (!$user) {
            return redirect()->route('store.login');
        }

        $request->validate([
            'otp' => 'required|string|size:6',
        ], [
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.size' => 'Kode OTP harus 6 digit.',
        ]);

        $phone = session('store_verify_phone', $user->phone);
        if (!$phone) {
            return back()->with('error', 'Silakan kirim kode OTP WhatsApp terlebih dahulu.');
        }

        $record = DB::table('whatsapp_otps')->where('phone', $phone)->first();
        if (!$record) {
            return back()->with('error', 'Kode OTP tidak valid atau belum dibuat.');
        }

        if (Carbon::now()->greaterThan($record->expires_at)) {
            return back()->with('error', 'Kode OTP telah kedaluwarsa. Silakan minta kode baru.');
        }

        if ($record->otp !== $request->otp) {
            return back()->with('error', 'Kode OTP salah.');
        }

        $user->forceFill(['email_verified_at' => now()])->save();
        DB::table('whatsapp_otps')->where('phone', $phone)->delete();
        session()->forget(['store_pending_verify_user_id', 'store_verify_phone', 'store_verify_otp_sent']);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('store.index')->with('success', 'Akun berhasil diverifikasi via WhatsApp! Selamat berbelanja di Pharmacare 🎉');
    }

    private function getPendingVerificationUser(): ?User
    {
        $userId = session('store_pending_verify_user_id');
        return $userId ? User::find($userId) : null;
    }

    private function dispatchStoreEmailVerification(User $user): bool
    {
        try {
            $verifyUrl = URL::temporarySignedRoute(
                'store.verification.verify',
                now()->addMinutes(60),
                ['id' => $user->id, 'hash' => sha1($user->email)]
            );
            $user->notify(new StoreVerifyEmailNotification($verifyUrl));
            return true;
        } catch (\Throwable $e) {
            \Log::error('Gagal mengirim email verifikasi Store: ' . $e->getMessage());
            return false;
        }
    }

    /** Logout khusus toko (kembali ke halaman toko, bukan SIMA-APOTEK) */
    public function logout(Request $request)
    {
        $user = Auth::user();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Jika yang logout adalah Admin/Staff (walau dari sisi Toko), arahkan ke login Admin
        if ($user && $user->isInternal()) {
            return redirect()->route('login')->with('success', 'Anda berhasil keluar dari sistem.');
        }

        return redirect()->route('store.login')->with('success', 'Anda berhasil keluar dari Pharmacare.');
    }

    // =========================================================================
    // GOOGLE OAUTH
    // =========================================================================

    /** Redirect ke halaman login Google */
    public function redirectToGoogle()
    {
        $redirectUri = config('services.google.redirect')
            ?: rtrim(config('app.url'), '/') . '/auth/google/callback';

        \Log::info('Google OAuth redirect_uri: ' . $redirectUri);

        return Socialite::driver('google')
            ->stateless()
            ->redirectUrl($redirectUri)
            ->redirect();
    }

    /** Handle callback dari Google setelah user login */
    public function handleGoogleCallback()
    {
        $redirectUri = config('services.google.redirect')
            ?: rtrim(config('app.url'), '/') . '/auth/google/callback';

        try {
            $googleUser = Socialite::driver('google')
                ->stateless()
                ->redirectUrl($redirectUri)
                ->user();
        } catch (\Exception $e) {
            \Log::error('Google OAuth Error: ' . $e->getMessage());
            return redirect()->route('store.login')
                ->with('error', 'Login Google gagal: ' . $e->getMessage());
        }

        // Cari user berdasarkan google_id terlebih dahulu
        $user = User::where('google_id', $googleUser->getId())->first();

        if (!$user) {
            // Coba cari berdasarkan email khusus akun customer (jangan ambil akun internal dashboard)
            $user = User::where('email', $googleUser->getEmail())
                ->where(function ($query) {
                    $query->where('store_role', 'customer')
                        ->orWhereIn('role', ['customer', 'pelanggan']);
                })
                ->first();

            if ($user) {
                // Link akun manual ke Google
                $user->update([
                    'google_id' => $googleUser->getId(),
                    'avatar'    => $googleUser->getAvatar(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);
            } else {
                // Buat akun baru sebagai customer (sudah terverifikasi oleh Google)
                $user = User::create([
                    'name'           => $googleUser->getName(),
                    'email'          => $googleUser->getEmail(),
                    'google_id'      => $googleUser->getId(),
                    'avatar'         => $googleUser->getAvatar(),
                    'password'       => Hash::make(Str::random(32)),
                    'role'           => null,
                    'store_role'     => 'customer',
                    'paylater_limit' => 0,
                    'email_verified_at' => now(),
                ]);
            }
        } else {
            // Selalu update avatar & nama agar sinkron dengan Google
            $user->update([
                'avatar' => $googleUser->getAvatar(),
                'name'   => $googleUser->getName(),
            ]);
        }

        // ROLE CHECK: Admin dan Staff tidak dikenal di sistem Store via Google
        if ($user->isInternal()) {
            return redirect()->route('store.login')
                ->with('error', 'Email atau password yang Anda masukkan salah.');
        }

        // Login user
        Auth::login($user, true);
        request()->session()->regenerate();

        return redirect()->intended(route('store.index'))->with('success', 'Berhasil masuk dengan Google!');
    }
}
