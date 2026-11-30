<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Tandai akun lama yang sudah ada sebagai terverifikasi agar tidak terkunci saat demo
        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        // Tidak perlu mengosongkan kembali email_verified_at
    }
};
