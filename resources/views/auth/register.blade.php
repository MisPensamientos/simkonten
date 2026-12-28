<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun - SIMKONTEN</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
    <script>
        (() => {
            try {
                const stored = localStorage.getItem('simkonten-theme');
                const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                const theme = stored === 'dark' || stored === 'light' ? stored : (prefersDark ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
                document.documentElement.classList.toggle('dark', theme === 'dark');
            } catch (_) {}
        })();
    </script>
    @ddfsnStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas-100 text-navy-900 antialiased">
    <x-ui.toast-stack />
    <main class="flex min-h-screen flex-col items-center justify-center px-5 py-10 sm:px-8">
        <section
            data-register-single-panel
            aria-labelledby="register-heading"
            class="login-panel-enter w-full max-w-md overflow-hidden rounded-surface border border-line-200 bg-surface shadow-surface"
        >
            <div class="h-1 w-full bg-primary-700" aria-hidden="true"></div>

            <div class="px-6 py-8 sm:px-9 sm:py-9">
                <a href="{{ route('login') }}" class="inline-flex items-center rounded-control" aria-label="SIMKONTEN - Kantor Imigrasi TPI I Banjarbaru">
                    <x-brand-logo class="h-10 w-auto text-navy-900" />
                </a>

                <div class="mt-6">
                    <h1 id="register-heading" class="font-heading text-[26px] font-medium leading-[1.18] tracking-tight text-navy-900">
                        Daftar akun pengguna
                    </h1>
                    <p class="mt-2 text-[13px] leading-relaxed text-soft-500">
                        Gunakan email aktif Anda. Aktivasi akun memerlukan persetujuan administrator dan notifikasi akan dikirim ke email tersebut.
                    </p>
                </div>

                <form id="register-form" method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-4">
                    @csrf

                    <div>
                        <label for="username" class="block text-[13px] font-medium text-navy-800">Username</label>
                        <input
                            id="username"
                            type="text"
                            name="username"
                            value="{{ old('username') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="contoh: staf_humas"
                            aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                            aria-describedby="{{ $errors->has('username') ? 'username-error' : 'username-hint' }}"
                            class="mt-1.5 block h-11 w-full rounded-control border border-line-200 bg-canvas-50 px-3.5 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                        >
                        <p id="username-hint" class="mt-1 text-[11px] text-soft-500">Username digunakan untuk masuk ke SIMKONTEN (huruf, angka, _ atau -).</p>
                        @error('username')
                            <p id="username-error" class="mt-1.5 text-[12px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="email" class="block text-[13px] font-medium text-navy-800">Email aktif</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            required
                            autocomplete="email"
                            placeholder="nama@gmail.com"
                            aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                            aria-describedby="{{ $errors->has('email') ? 'email-error' : 'email-hint' }}"
                            class="mt-1.5 block h-11 w-full rounded-control border border-line-200 bg-canvas-50 px-3.5 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                        >
                        <p id="email-hint" class="mt-1 text-[11px] text-soft-500">Email ini menerima notifikasi aktivasi akun dan status konten.</p>
                        @error('email')
                            <p id="email-error" class="mt-1 text-[12px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="block text-[13px] font-medium text-navy-800">Kata sandi</label>
                        <div class="relative mt-1.5">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                @if ($errors->has('password')) aria-describedby="password-error" @endif
                                class="block h-11 w-full rounded-control border border-line-200 bg-canvas-50 pl-3.5 pr-12 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                            >
                            <button
                                type="button"
                                data-password-toggle="password"
                                aria-controls="password"
                                aria-pressed="false"
                                aria-label="Tampilkan kata sandi"
                                class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-control text-soft-500 transition hover:text-navy-900"
                            >
                                <span data-eye-show><x-heroicon-o-eye class="size-5" aria-hidden="true" /></span>
                                <span data-eye-hide class="hidden"><x-heroicon-o-eye-slash class="size-5" aria-hidden="true" /></span>
                            </button>
                        </div>
                        @error('password')
                            <p id="password-error" class="mt-1.5 text-[12px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-[13px] font-medium text-navy-800">Konfirmasi kata sandi</label>
                        <div class="relative mt-1.5">
                            <input
                                id="password_confirmation"
                                type="password"
                                name="password_confirmation"
                                required
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi"
                                class="block h-11 w-full rounded-control border border-line-200 bg-canvas-50 pl-3.5 pr-12 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                            >
                            <button
                                type="button"
                                data-password-toggle="password_confirmation"
                                aria-controls="password_confirmation"
                                aria-pressed="false"
                                aria-label="Tampilkan konfirmasi kata sandi"
                                class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-control text-soft-500 transition hover:text-navy-900"
                            >
                                <span data-eye-show><x-heroicon-o-eye class="size-5" aria-hidden="true" /></span>
                                <span data-eye-hide class="hidden"><x-heroicon-o-eye-slash class="size-5" aria-hidden="true" /></span>
                            </button>
                        </div>
                    </div>

                    <button
                        type="submit"
                        data-register-submit
                        class="mt-2 inline-flex h-11 w-full items-center justify-center rounded-control bg-primary-700 px-4 text-[14px] font-medium text-primary-foreground transition hover:bg-primary-800 active:translate-y-px disabled:opacity-70"
                    >
                        <span data-submit-label>Ajukan pendaftaran</span>
                    </button>
                </form>

                <p class="mt-6 border-t border-line-100 pt-5 text-center text-[13px] text-soft-500">
                    Sudah punya akun?
                    <a href="{{ route('login') }}" class="font-medium text-primary-700 transition hover:underline">
                        Masuk
                    </a>
                </p>
            </div>
        </section>

        <footer class="mt-6 text-center text-[12px] text-soft-500">
            &copy; {{ date('Y') }} SIMKONTEN
        </footer>
    </main>

    <script>
        (() => {
            document.querySelectorAll('[data-password-toggle]').forEach((toggleButton) => {
                const targetId = toggleButton.getAttribute('data-password-toggle');
                const input = targetId ? document.getElementById(targetId) : null;
                const eyeShow = toggleButton.querySelector('[data-eye-show]');
                const eyeHide = toggleButton.querySelector('[data-eye-hide]');

                if (!input || !eyeShow || !eyeHide) return;

                toggleButton.addEventListener('click', () => {
                    const isHidden = input.type === 'password';
                    input.type = isHidden ? 'text' : 'password';
                    toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                    toggleButton.setAttribute('aria-label', isHidden ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
                    eyeShow.classList.toggle('hidden', isHidden);
                    eyeHide.classList.toggle('hidden', !isHidden);
                });
            });

            const registerForm = document.getElementById('register-form');
            const submitButton = registerForm?.querySelector('[data-register-submit]');
            const submitLabel = submitButton?.querySelector('[data-submit-label]');

            if (registerForm && submitButton && submitLabel) {
                registerForm.addEventListener('submit', () => {
                    submitButton.disabled = true;
                    submitLabel.textContent = 'Mengirim pendaftaran...';
                });
            }
        })();
    </script>
</body>
</html>
