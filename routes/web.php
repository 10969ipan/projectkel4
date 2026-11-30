<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardForgotPasswordController;

/*
|--------------------------------------------------------------------------
| Web Routes (Core & Shared)
|--------------------------------------------------------------------------
*/

// Midtrans Webhook Callback
Route::post('/midtrans/callback', [\App\Http\Controllers\MidtransController::class, 'callback']);




// Halaman utama (/) langsung ditangani oleh routes/store.php (store.index)

// General Authentication (Staff & Admin)
Route::get('/login', function () {
    return view('auth.login');
})->middleware('guest')->name('login');

Route::post('/login', [AuthController::class, 'login'])->name('login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Dashboard Forgot & Reset Password via Email or WhatsApp OTP (Staff & Admin)
Route::middleware('guest')->group(function () {
    Route::get('/forgot-password', [DashboardForgotPasswordController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [DashboardForgotPasswordController::class, 'sendReset'])->name('password.email');
    Route::get('/forgot-password/verify', [DashboardForgotPasswordController::class, 'showVerifyForm'])->name('password.verify');
    Route::post('/forgot-password/verify', [DashboardForgotPasswordController::class, 'verifyOtp'])->name('password.verify.submit');
    Route::get('/reset-password', [DashboardForgotPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::get('/reset-password/{token}', [DashboardForgotPasswordController::class, 'showEmailResetForm'])->name('password.reset.token');
    Route::post('/reset-password', [DashboardForgotPasswordController::class, 'resetPassword'])->name('password.update');
});

// Temporary Migration Route
Route::get('/run-migration', function () {
    try {
        \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        return "Migrasi database berhasil dijalankan!<br><pre>" . \Illuminate\Support\Facades\Artisan::output() . "</pre>";
    } catch (\Exception $e) {
        return "Terjadi kesalahan: " . $e->getMessage();
    }
});

// Vercel Storage Symlink Fallback Route
Route::get('/storage/{path}', function ($path) {
    $filePath = storage_path('app/public/' . $path);
    if (!file_exists($filePath)) {
        abort(404);
    }
    return response()->file($filePath);
})->where('path', '.*');