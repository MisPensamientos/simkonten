<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - SIMKONTEN</title>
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
<body class="airdrop-bg min-h-screen text-navy-900 antialiased">
    <x-ui.toast-stack />
    <main class="flex min-h-screen flex-col items-center justify-center px-5 py-10 sm:px-8">
        <section
            data-login-single-panel
            aria-labelledby="login-heading"
            class="airdrop-card login-panel-enter w-full max-w-md overflow-hidden rounded-surface border border-line-200/80"
        >
            <div class="h-1 w-full bg-primary-700" aria-hidden="true"></div>

            <div class="px-6 py-8 sm:px-9 sm:py-9">
                <div class="flex flex-col items-center text-center">
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-control" aria-label="SIMKONTEN - Kantor Imigrasi TPI I Banjarbaru">
                        <x-brand-logo class="h-14 w-auto text-navy-900 sm:h-16" />
                    </a>
                    <h1 id="login-heading" class="sr-only">Masuk ke SIMKONTEN</h1>
                    <p class="mt-4 text-[14px] leading-relaxed text-soft-500">
                        Masukkan username dan kata sandi akun Anda.
                    </p>
                </div>

                @if (session('status'))
                    <div role="status" class="mt-5 rounded-control border border-success-200 bg-success-50 px-3.5 py-2.5 text-[12.5px] font-medium text-success-700">
                        {{ session('status') }}
                    </div>
                @endif

                <form id="login-form" method="POST" action="{{ route('login.store') }}" class="mt-7 space-y-5">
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
                            placeholder="Masukkan username"
                            aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                            @if ($errors->has('username')) aria-describedby="username-error" @endif
                            class="mt-1.5 block h-11 w-full rounded-control border border-line-200 bg-canvas-50 px-3.5 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                        >
                        @error('username')
                            <p id="username-error" class="mt-1.5 text-[12px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <label for="password" class="block text-[13px] font-medium text-navy-800">Kata sandi</label>
                            <a href="{{ route('password.request') }}" class="text-[12px] font-medium text-primary-700 transition hover:underline">
                                Lupa kata sandi?
                            </a>
                        </div>
                        <div class="relative mt-1.5">
                            <input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="Masukkan kata sandi"
                                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                @if ($errors->has('password')) aria-describedby="password-error" @endif
                                class="block h-11 w-full rounded-control border border-line-200 bg-canvas-50 pl-3.5 pr-12 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                            >
                            <button
                                type="button"
                                data-password-toggle
                                aria-controls="password"
                                aria-pressed="false"
                                aria-label="Tampilkan kata sandi"
                                class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-control text-soft-500 transition hover:text-navy-900"
                            >
                                <span data-eye-show>
                                    <x-heroicon-o-eye class="size-5" aria-hidden="true" />
                                </span>
                                <span data-eye-hide class="hidden">
                                    <x-heroicon-o-eye-slash class="size-5" aria-hidden="true" />
                                </span>
                            </button>
                        </div>
                        @error('password')
                            <p id="password-error" class="mt-1.5 text-[12px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center">
                        <label for="remember" class="inline-flex min-h-11 cursor-pointer items-center gap-2.5 text-[13px] text-soft-600 select-none">
                            <input
                                id="remember"
                                type="checkbox"
                                name="remember"
                                value="1"
                                @checked(old('remember'))
                                class="h-4 w-4 rounded-[4px] border-line-300 bg-canvas-50 text-primary-700"
                            >
                            <span>Ingat saya di perangkat ini</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        data-login-submit
                        class="inline-flex h-11 w-full items-center justify-center rounded-control bg-primary-700 px-4 text-[14px] font-medium text-primary-foreground transition hover:bg-primary-800 active:translate-y-px disabled:opacity-70"
                    >
                        <span data-submit-label>Masuk ke ruang kerja</span>
                    </button>
                </form>

                <p class="mt-6 border-t border-line-100 pt-5 text-center text-[13px] text-soft-500">
                    Belum punya akun?
                    <a href="{{ route('register') }}" class="font-medium text-primary-700 transition hover:underline">
                        Daftar akun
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
            const passwordInput = document.getElementById('password');
            const toggleButton = document.querySelector('[data-password-toggle]');
            const eyeShow = toggleButton?.querySelector('[data-eye-show]');
            const eyeHide = toggleButton?.querySelector('[data-eye-hide]');

            if (passwordInput && toggleButton && eyeShow && eyeHide) {
                toggleButton.addEventListener('click', () => {
                    const isHidden = passwordInput.type === 'password';
                    passwordInput.type = isHidden ? 'text' : 'password';
                    toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                    toggleButton.setAttribute('aria-label', isHidden ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
                    eyeShow.classList.toggle('hidden', isHidden);
                    eyeHide.classList.toggle('hidden', !isHidden);
                });
            }

            const loginForm = document.getElementById('login-form');
            const submitButton = loginForm?.querySelector('[data-login-submit]');
            const submitLabel = submitButton?.querySelector('[data-submit-label]');

            if (loginForm && submitButton && submitLabel) {
                loginForm.addEventListener('submit', () => {
                    submitButton.disabled = true;
                    submitLabel.textContent = 'Memproses...';
                });
            }
        })();
    </script>
</body>
</html>
