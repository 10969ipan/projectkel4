<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Akun - Pharmacare</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/fontawesome/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fonts/inter/inter.css') }}">
    <style>
        :root { --primary-blue: #0076D6; --text-dark: #333; --text-light: #888; }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', 'Segoe UI', Arial, sans-serif; }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: #F8F9FB;
            padding: 20px;
        }

        .auth-card {
            width: 100%;
            max-width: 460px;
            background: white;
            border-radius: 24px;
            padding: 45px 38px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.04);
            border: 1px solid #F0F0F0;
        }

        .logo-container { text-align: center; margin-bottom: 30px; }
        .logo-text { font-size: 1.8rem; font-weight: 800; color: var(--primary-blue); letter-spacing: -0.02em; }
        .logo-text span { color: var(--text-dark); }

        .back-link { display: flex; align-items: center; gap: 8px; text-decoration: none; color: var(--text-light); font-size: 0.9rem; margin-bottom: 20px; transition: color 0.2s; }
        .back-link:hover { color: var(--primary-blue); }

        .form-header { margin-bottom: 24px; text-align: center; }
        .form-header h1 { font-size: 1.5rem; font-weight: 700; color: var(--text-dark); margin-bottom: 8px; }
        .form-header p { color: var(--text-light); font-size: 0.92rem; line-height: 1.5; }

        .info-box {
            background: #F0F7FF;
            border: 1px solid #D0E5FF;
            color: #0056A3;
            border-radius: 14px;
            padding: 14px 16px;
            font-size: 0.9rem;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-size: 0.9rem; font-weight: 600; color: var(--text-dark); margin-bottom: 8px; }
        .form-control {
            width: 100%;
            padding: 14px 18px;
            border: 1.5px solid #EAEAEA;
            border-radius: 14px;
            font-size: 0.95rem;
            transition: all 0.2s;
            outline: none;
            background-color: #FAFAFA;
        }
        .form-control:focus {
            border-color: var(--primary-blue);
            background-color: #fff;
            box-shadow: 0 0 0 4px rgba(0, 118, 214, 0.08);
        }

        .btn-auth {
            width: 100%;
            background: var(--primary-blue);
            color: white;
            padding: 15px;
            border-radius: 14px;
            border: none;
            font-size: 0.98rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
        }
        .btn-auth:hover { background: #0066BA; transform: translateY(-1px); box-shadow: 0 8px 20px rgba(0, 118, 214, 0.2); }

        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 22px 0;
            color: var(--text-light);
            font-size: 0.85rem;
        }
        .divider::before, .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #EAEAEA;
        }

        .btn-alt {
            width: 100%;
            background: #fff;
            color: #333;
            padding: 13px;
            border-radius: 14px;
            border: 1.5px solid #EAEAEA;
            font-size: 0.92rem;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s;
        }
        .btn-alt:hover { border-color: var(--primary-blue); background: #F8FAFF; }

        .hidden { display: none; }
    </style>
</head>
<body>
    @php
        $showWhatsapp = $otpSent || old('phone') || $errors->has('phone') || $errors->has('otp');
    @endphp

    <div class="auth-card">
        <a href="{{ route('store.login') }}" class="back-link">
            <i class="fas fa-arrow-left"></i> Kembali ke Login
        </a>

        <div class="logo-container">
            <div class="logo-text">Pharma<span>care</span></div>
        </div>

        <div class="form-header">
            <h1>Verifikasi Akun Anda</h1>
            <p id="verify-subtitle">
                {{ $showWhatsapp ? 'Verifikasi akun Anda menggunakan kode OTP yang dikirim ke WhatsApp.' : 'Kami telah mengirimkan tautan verifikasi ke email Anda. Silakan cek kotak masuk atau folder spam.' }}
            </p>
        </div>

        {{-- Default: Verifikasi via Email --}}
        <div id="section-email" class="{{ $showWhatsapp ? 'hidden' : '' }}">
            <div class="info-box">
                <i class="fas fa-envelope" style="margin-right:6px;"></i>
                Email terdaftar: <strong>{{ $user->email }}</strong>
            </div>

            <form action="{{ route('store.verification.resend') }}" method="POST">
                @csrf
                <button type="submit" class="btn-auth">
                    <i class="fas fa-paper-plane" style="margin-right:6px;"></i> Kirim Ulang Link Verifikasi Email
                </button>
            </form>
        </div>

        {{-- Opsi Lain: Verifikasi via WhatsApp --}}
        <div id="section-whatsapp" class="{{ $showWhatsapp ? '' : 'hidden' }}">
            <form action="{{ route('store.verification.whatsapp.send') }}" method="POST" style="margin-bottom: 18px;">
                @csrf
                <div class="form-group">
                    <label class="form-label" for="phone">Nomor WhatsApp</label>
                    <input type="text" id="phone" name="phone" class="form-control"
                        value="{{ old('phone', $verifyPhone) }}" placeholder="Contoh: 081234567890" required>
                </div>
                <button type="submit" class="btn-auth">
                    <i class="fab fa-whatsapp" style="margin-right:6px;"></i> {{ $otpSent ? 'Kirim Ulang OTP WhatsApp' : 'Kirim Kode OTP WhatsApp' }}
                </button>
            </form>

            @if ($otpSent)
                <form action="{{ route('store.verification.whatsapp.verify') }}" method="POST">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="otp">Masukkan Kode OTP (6 Digit)</label>
                        <input type="text" id="otp" name="otp" class="form-control" maxlength="6"
                            style="text-align:center; letter-spacing:5px; font-weight:700; font-size:1.15rem;"
                            placeholder="000000" required autofocus>
                    </div>
                    <button type="submit" class="btn-auth" style="background:#16a34a;">
                        <i class="fas fa-check-circle" style="margin-right:6px;"></i> Verifikasi Akun Sekarang
                    </button>
                </form>
            @endif
        </div>

        <div class="divider">atau</div>

        <button type="button" id="toggle-verify-btn" class="btn-alt">
            @if ($showWhatsapp)
                <i class="fas fa-envelope" style="color:#0076D6;"></i> Verifikasi via Email
            @else
                <i class="fab fa-whatsapp" style="color:#16a34a;"></i> Verifikasi via Nomor WhatsApp
            @endif
        </button>
    </div>

    <script src="{{ asset('sweetalert/sweetalert2.all.min.js') }}"></script>
    <script>
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000,
            timerProgressBar: true,
            iconColor: '#0076D6'
        });

        @if (session('success'))
            Toast.fire({ icon: 'success', title: '{{ session('success') }}' });
        @endif
        @if ($errors->any())
            Toast.fire({ icon: 'error', title: '{{ $errors->first() }}' });
        @endif
        @if (session('error'))
            Toast.fire({ icon: 'error', title: '{{ session('error') }}' });
        @endif

        document.getElementById('toggle-verify-btn').addEventListener('click', function() {
            const secEmail = document.getElementById('section-email');
            const secWa = document.getElementById('section-whatsapp');
            const subtitle = document.getElementById('verify-subtitle');
            const showingEmail = !secEmail.classList.contains('hidden');

            if (showingEmail) {
                secEmail.classList.add('hidden');
                secWa.classList.remove('hidden');
                subtitle.textContent = 'Verifikasi akun Anda menggunakan kode OTP yang dikirim ke WhatsApp.';
                this.innerHTML = '<i class="fas fa-envelope" style="color:#0076D6;"></i> Verifikasi via Email';
            } else {
                secWa.classList.add('hidden');
                secEmail.classList.remove('hidden');
                subtitle.textContent = 'Kami telah mengirimkan tautan verifikasi ke email Anda. Silakan cek kotak masuk atau folder spam.';
                this.innerHTML = '<i class="fab fa-whatsapp" style="color:#16a34a;"></i> Verifikasi via Nomor WhatsApp';
            }
        });
    </script>
</body>
</html>
