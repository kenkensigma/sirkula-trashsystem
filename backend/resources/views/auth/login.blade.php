<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk — Sirkula.</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        if (localStorage.getItem('sirkula_token')) {
            window.location.replace('/dashboard');
        }
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    }
                }
            }
        }
    </script>
</head>
<body class="min-h-screen bg-[#E5EDE6] font-sans antialiased text-[#111827]">
    <main class="min-h-screen p-3 sm:p-4 grid grid-cols-1 lg:grid-cols-12 gap-3 sm:gap-4">
        {{-- Panel Kiri: Form Login --}}
        <section class="lg:col-span-5 bg-white rounded-2xl flex flex-col items-center justify-center px-6 sm:px-10 py-12 min-h-[calc(100vh-1.5rem)] sm:min-h-[calc(100vh-2rem)]">
            <div class="w-full max-w-[330px] mx-auto">
                {{-- Logo Brand --}}
                <div class="flex items-center justify-center gap-2 mb-5">
                    <span class="w-[26px] h-[26px] rounded-[7px] bg-[#1F5C24] flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5 text-white" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M17 8C8 10 5.9 16.17 3.82 21.34l1.89.66.95-2.3c.48.17.98.3 1.34.3C19 20 22 3 22 3c-1 2-8 2.25-13 3.25S2 11.5 2 13.5s1.75 3.75 1.75 3.75C7 8 17 8 17 8Z"/>
                        </svg>
                    </span>
                    <span class="text-[19px] font-bold tracking-tight text-[#111827]">Sirkula.</span>
                </div>

                {{-- Heading & Subjudul --}}
                <h1 class="text-[30px] font-bold tracking-[-0.02em] text-[#111827] text-center leading-tight">
                    Selamat datang!
                </h1>
                <p class="mt-2.5 text-[12px] leading-[1.55] text-[#6B7280] text-center max-w-[295px] mx-auto">
                    Masuk untuk cek saldo tabungan sampah, jadwal setor, atau riwayat transaksi.
                </p>

                {{-- Pesan Error --}}
                <div id="loginError" class="hidden mt-5 rounded-[10px] border border-red-200 bg-red-50 px-3.5 py-2.5 text-[12.5px] text-red-700 text-center"></div>

                {{-- Form Login (langsung ke POST /api/v1/auth/login) --}}
                <form id="loginForm" class="mt-8 space-y-3.5">
                    <div>
                        <label for="email" class="sr-only">Email or Username</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            placeholder="Email or Username"
                            autocomplete="username"
                            required
                            autofocus
                            class="w-full h-[46px] px-4 text-[13.5px] text-[#111827] placeholder-[#9CA3AF] bg-white border border-[#E5E7EB] rounded-[10px] focus:outline-none focus:border-[#1F5C24] focus:ring-2 focus:ring-[#1F5C24]/15 transition"
                        >
                    </div>

                    <div>
                        <label for="password" class="sr-only">Password</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            placeholder="Password"
                            autocomplete="current-password"
                            required
                            class="w-full h-[46px] px-4 text-[13.5px] text-[#111827] placeholder-[#9CA3AF] bg-white border border-[#E5E7EB] rounded-[10px] focus:outline-none focus:border-[#1F5C24] focus:ring-2 focus:ring-[#1F5C24]/15 transition"
                        >
                    </div>

                    <div class="pt-1">
                        <button
                            id="loginBtn"
                            type="submit"
                            class="w-full h-[46px] bg-[#1F5C24] hover:bg-[#194B1D] active:scale-[0.99] disabled:opacity-60 text-white text-[14px] font-semibold rounded-[10px] shadow-sm transition cursor-pointer"
                        >
                            Masuk
                        </button>
                    </div>
                </form>

                {{-- Link Daftar --}}
                <p class="mt-5 text-center text-[12px] text-[#6B7280]">
                    Belum memiliki akun?
                    <a href="{{ route('register') }}" class="font-bold text-[#111827] hover:text-[#1F5C24] transition">
                        Daftar Sekarang!
                    </a>
                </p>
            </div>
        </section>

        {{-- Panel Kanan: Foto Tempat Sampah --}}
        <section class="hidden lg:block lg:col-span-7 rounded-2xl overflow-hidden bg-[#1D241E] min-h-[calc(100vh-2rem)] relative">
            <img
                src="{{ asset('images/login-bin.jpg') }}"
                alt="Tempat sampah daur ulang Sirkula"
                class="w-full h-full object-cover object-center"
            >
        </section>
    </main>

    <script>
        document.getElementById('loginForm').addEventListener('submit', async (e) => {
            e.preventDefault();
            const errBox = document.getElementById('loginError');
            const btn = document.getElementById('loginBtn');
            errBox.classList.add('hidden');
            btn.disabled = true;
            btn.textContent = 'Memproses...';

            try {
                const res = await fetch('/api/v1/auth/login', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        email: document.getElementById('email').value.trim(),
                        password: document.getElementById('password').value,
                    }),
                });

                const payload = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = payload.errors ? Object.values(payload.errors).flat()[0] : null;
                    throw new Error(firstErr || payload.message || 'Email atau kata sandi tidak valid.');
                }

                localStorage.setItem('sirkula_token', payload.data.token);
                localStorage.setItem('sirkula_user', JSON.stringify(payload.data.user));
                window.location.href = '{{ route('dashboard') }}';
            } catch (err) {
                errBox.textContent = err.message;
                errBox.classList.remove('hidden');
                btn.disabled = false;
                btn.textContent = 'Masuk';
            }
        });
    </script>
</body>
</html>
