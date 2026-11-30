<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - SIMA-APOTEK</title>
    <link rel="icon" type="image/webp" href="{{ asset('assets/images/branding/pharmacare-logo.webp') }}">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#f0f9ff',
                            100: '#e0f2fe',
                            200: '#bae6fd',
                            300: '#7dd3fc',
                            400: '#38bdf8',
                            500: '#0ea5e9',
                            600: '#0284c7',
                            700: '#0369a1',
                            800: '#075985',
                            900: '#0c4a6e',
                        },
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    },
                }
            }
        }
    </script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
        }

        .login-card {
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            border-radius: 0.75rem;
            overflow: hidden;
        }

        .input-field {
            transition: all 0.2s ease;
            border: 1px solid #e2e8f0;
        }

        .input-field:focus {
            border-color: #0ea5e9;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.2);
        }

        .btn-primary {
            transition: all 0.2s ease;
            background-color: #0ea5e9;
        }

        .btn-primary:hover {
            background-color: #0284c7;
        }
    </style>
</head>

<body class="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-primary-50 to-primary-100">
    @php
        $initialMethod = old('method', $errors->has('phone') ? 'whatsapp' : 'email');
    @endphp
    <div class="w-full max-w-md">
        <div class="login-card bg-white">
            <!-- Header -->
            <div class="bg-primary-500 py-6 px-8 text-center">
                <div class="flex flex-col items-center justify-center space-y-2">
                    <img src="{{ asset('image/sima1.png') }}" alt="SIMA-APOTEK" class="h-20 w-20" />
                    <h1 class="text-2xl font-black text-white tracking-widest">SIMA-APOTEK</h1>
                    <p class="text-primary-100 text-xs font-bold uppercase tracking-tighter">Pharmacy Management System</p>
                </div>
            </div>

            <!-- Form -->
            <div class="p-8">
                <div class="text-center mb-6">
                    <h2 class="text-2xl font-bold text-gray-800 mb-1">Lupa Password</h2>
                    <p id="subtitle-text" class="text-sm text-gray-600">
                        {{ $initialMethod === 'whatsapp' ? 'Masukkan nomor WhatsApp terdaftar untuk menerima kode OTP.' : 'Masukkan email akun dashboard Anda untuk menerima tautan reset password.' }}
                    </p>
                </div>

                @if (session('status'))
                    <div class="mb-6 bg-green-50 border-l-4 border-green-400 p-4 rounded">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="fas fa-check-circle text-green-500 mt-1"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-sm text-green-700">{{ session('status') }}</p>
                            </div>
                        </div>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-6 bg-red-50 border-l-4 border-red-400 p-4 rounded">
                        <div class="flex">
                            <div class="flex-shrink-0">
                                <i class="fas fa-exclamation-circle text-red-400 mt-1"></i>
                            </div>
                            <div class="ml-3">
                                <p class="text-sm text-red-700">{{ $errors->first() }}</p>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Form Email (Default) --}}
                <form id="form-email" action="{{ route('password.email') }}" method="POST"
                    class="space-y-5 {{ $initialMethod === 'whatsapp' ? 'hidden' : '' }}">
                    @csrf
                    <input type="hidden" name="method" value="email">

                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700 mb-2">Alamat Email</label>
                        <div class="relative rounded-md shadow-sm">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fas fa-envelope text-gray-400" aria-hidden="true"></i>
                            </div>
                            <input id="email" name="email" type="email" autocomplete="email" required
                                class="input-field block w-full pl-10 py-3 px-4 rounded-md focus:outline-none sm:text-sm"
                                placeholder="alamat@email.com" value="{{ old('email') }}">
                        </div>
                    </div>

                    <button type="submit"
                        class="btn-primary w-full flex justify-center items-center py-3 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="fas fa-paper-plane mr-2" aria-hidden="true"></i> Kirim Tautan Reset ke Email
                    </button>
                </form>

                {{-- Form WhatsApp (Opsi Lain) --}}
                <form id="form-whatsapp" action="{{ route('password.email') }}" method="POST"
                    class="space-y-5 {{ $initialMethod === 'whatsapp' ? '' : 'hidden' }}">
                    @csrf
                    <input type="hidden" name="method" value="whatsapp">

                    <div>
                        <label for="phone" class="block text-sm font-medium text-gray-700 mb-2">Nomor WhatsApp</label>
                        <div class="relative rounded-md shadow-sm">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <i class="fab fa-whatsapp text-green-500" aria-hidden="true"></i>
                            </div>
                            <input id="phone" name="phone" type="text" autocomplete="tel" required
                                class="input-field block w-full pl-10 py-3 px-4 rounded-md focus:outline-none sm:text-sm"
                                placeholder="Contoh: 081234567890" value="{{ old('phone') }}">
                        </div>
                    </div>

                    <button type="submit"
                        class="btn-primary w-full flex justify-center items-center py-3 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500">
                        <i class="fab fa-whatsapp mr-2" aria-hidden="true"></i> Kirim Kode OTP WhatsApp
                    </button>
                </form>

                {{-- Divider & Toggle Opsi Lain --}}
                <div class="relative my-6">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-gray-200"></div>
                    </div>
                    <div class="relative flex justify-center text-xs uppercase">
                        <span class="bg-white px-3 text-gray-400 font-medium">atau</span>
                    </div>
                </div>

                <button type="button" id="toggle-method-btn"
                    class="w-full flex justify-center items-center py-2.5 px-4 border border-gray-300 rounded-md shadow-sm text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition">
                    @if ($initialMethod === 'whatsapp')
                        <i class="fas fa-envelope text-primary-500 mr-2"></i> Verifikasi via Email
                    @else
                        <i class="fab fa-whatsapp text-green-500 mr-2"></i> Verifikasi via Nomor WhatsApp
                    @endif
                </button>

                <div class="mt-6 text-center">
                    <a href="{{ route('login') }}" class="text-sm font-medium text-primary-600 hover:text-primary-700 hover:underline">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali ke Halaman Masuk
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const formEmail = document.getElementById('form-email');
            const formWhatsapp = document.getElementById('form-whatsapp');
            const toggleBtn = document.getElementById('toggle-method-btn');
            const subtitle = document.getElementById('subtitle-text');

            toggleBtn.addEventListener('click', function() {
                const showingEmail = !formEmail.classList.contains('hidden');
                if (showingEmail) {
                    formEmail.classList.add('hidden');
                    formWhatsapp.classList.remove('hidden');
                    subtitle.textContent = 'Masukkan nomor WhatsApp terdaftar untuk menerima kode OTP.';
                    toggleBtn.innerHTML = '<i class="fas fa-envelope text-primary-500 mr-2"></i> Verifikasi via Email';
                } else {
                    formWhatsapp.classList.add('hidden');
                    formEmail.classList.remove('hidden');
                    subtitle.textContent = 'Masukkan email akun dashboard Anda untuk menerima tautan reset password.';
                    toggleBtn.innerHTML = '<i class="fab fa-whatsapp text-green-500 mr-2"></i> Verifikasi via Nomor WhatsApp';
                }
            });
        });
    </script>
</body>

</html>
