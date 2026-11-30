<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - Pharmacare</title>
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
            max-width: 440px;
            background: white;
            border-radius: 24px;
            padding: 50px 40px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.04);
            border: 1px solid #F0F0F0;
        }

        .logo-container { text-align: center; margin-bottom: 35px; }
        .logo-text { font-size: 1.8rem; font-weight: 800; color: var(--primary-blue); letter-spacing: -0.02em; }
        .logo-text span { color: var(--text-dark); }

        .back-link { display: flex; align-items: center; gap: 8px; text-decoration: none; color: var(--text-light); font-size: 0.9rem; margin-bottom: 25px; transition: color 0.2s; }
        .back-link:hover { color: var(--primary-blue); }

        .form-header { margin-bottom: 28px; text-align: center; }
        .form-header h1 { font-size: 1.6rem; font-weight: 700; color: var(--text-dark); margin-bottom: 8px; }
        .form-header p { color: var(--text-light); font-size: 0.95rem; line-height: 1.5; }

        .form-group { margin-bottom: 20px; }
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
            padding: 16px;
            border-radius: 14px;
            border: none;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 10px;
        }
        .btn-auth:hover { background: #0066BA; transform: translateY(-1px); box-shadow: 0 8px 20px rgba(0, 118, 214, 0.2); }
        .btn-auth:active { transform: translateY(0); }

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

        @media (max-width: 480px) {
            .auth-card { padding: 40px 25px; border-radius: 0; border: none; box-shadow: none; background: transparent; }
        }
    </style>
</head>
<body>
    @php
        $initialMethod = old('method', $errors->has('phone') ? 'whatsapp' : 'email');
    @endphp

    <div class="auth-card">
        <a href="{{ route('store.login') }}" class="back-link">
            <i class="fas fa-arrow-left"></i> Kembali ke Login
        </a>

        <div class="logo-container">
            <div class="logo-text">Pharma<span>care</span></div>
        </div>

        <div class="form-header">
            <h1>Lupa Password?</h1>
            <p id="forgot-subtitle">
                {{ $initialMethod === 'whatsapp' ? 'Masukkan nomor WhatsApp Anda yang terdaftar untuk menerima kode OTP.' : 'Masukkan alamat email Anda yang terdaftar untuk menerima tautan reset password.' }}
            </p>
        </div>

        {{-- Default: Email --}}
        <form id="store-form-email" action="{{ route('store.password.email') }}" method="POST"
            class="{{ $initialMethod === 'whatsapp' ? 'hidden' : '' }}">
            @csrf
            <input type="hidden" name="method" value="email">
            <div class="form-group">
                <label class="form-label" for="email">Alamat Email</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="contoh@email.com" required autofocus>
            </div>
            <button type="submit" class="btn-auth">Kirim Tautan Reset ke Email</button>
        </form>

        {{-- Opsi Lain: WhatsApp --}}
        <form id="store-form-whatsapp" action="{{ route('store.password.email') }}" method="POST"
            class="{{ $initialMethod === 'whatsapp' ? '' : 'hidden' }}">
            @csrf
            <input type="hidden" name="method" value="whatsapp">
            <div class="form-group">
                <label class="form-label" for="phone">Nomor WhatsApp</label>
                <input type="text" id="phone" name="phone" class="form-control" value="{{ old('phone') }}" placeholder="Contoh: 081234567890" required>
            </div>
            <button type="submit" class="btn-auth">Kirim Kode OTP WhatsApp</button>
        </form>

        <div class="divider">atau</div>

        <button type="button" id="store-toggle-method-btn" class="btn-alt">
            @if ($initialMethod === 'whatsapp')
                <i class="fas fa-envelope" style="color:#0076D6;"></i> Gunakan Email
            @else
                <i class="fab fa-whatsapp" style="color:#16a34a;"></i> Gunakan Nomor WhatsApp
            @endif
        </button>
    </div>

    <!-- SweetAlert2 -->
    <script src="{{ asset('sweetalert/sweetalert2.all.min.js') }}"></script>
    <script>
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000,
            timerProgressBar: true,
            iconColor: '#0076D6',
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer)
                toast.addEventListener('mouseleave', Swal.resumeTimer)
            }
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

        document.getElementById('store-toggle-method-btn').addEventListener('click', function() {
            const formEmail = document.getElementById('store-form-email');
            const formWa = document.getElementById('store-form-whatsapp');
            const subtitle = document.getElementById('forgot-subtitle');
            const showingEmail = !formEmail.classList.contains('hidden');

            if (showingEmail) {
                formEmail.classList.add('hidden');
                formWa.classList.remove('hidden');
                subtitle.textContent = 'Masukkan nomor WhatsApp Anda yang terdaftar untuk menerima kode OTP.';
                this.innerHTML = '<i class="fas fa-envelope" style="color:#0076D6;"></i> Gunakan Email';
            } else {
                formWa.classList.add('hidden');
                formEmail.classList.remove('hidden');
                subtitle.textContent = 'Masukkan alamat email Anda yang terdaftar untuk menerima tautan reset password.';
                this.innerHTML = '<i class="fab fa-whatsapp" style="color:#16a34a;"></i> Gunakan Nomor WhatsApp';
            }
        });
    </script>

</body>
</html>
