<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Kata Sandi - SIMKONTEN</title>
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
            aria-labelledby="reset-heading"
            class="airdrop-card login-panel-enter w-full max-w-md overflow-hidden rounded-surface border border-line-200/80"
        >
            <div class="h-1 w-full bg-primary-700" aria-hidden="true"></div>

            <div class="px-6 py-8 sm:px-9 sm:py-9">
                <div class="flex flex-col items-center text-center">
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-control" aria-label="SIMKONTEN">
                        <x-brand-logo class="h-14 w-auto text-navy-900 sm:h-16" />
                    </a>
                    <h1 id="reset-heading" class="mt-4 font-heading text-[22px] font-medium leading-[1.2] tracking-tight text-navy-900">
                        Atur ulang kata sandi
                    </h1>
                    <p class="mt-2 text-[13px] leading-relaxed text-soft-500">
                        Buat kata sandi baru minimal 8 karakter untuk akun Anda.
                    </p>
                </div>

                @if ($errors->any())
                    <div class="mt-5 rounded-control border border-danger-200 bg-danger-50 px-3.5 py-2.5 text-[12px] text-danger-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form id="reset-form" method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <div>
                        <label for="reset-email" class="block text-[12.5px] font-medium text-navy-800">Email akun</label>
                        <input
                            id="reset-email"
                            type="email"
                            name="email"
                            value="{{ old('email', $email) }}"
                            required
                            readonly
                            class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-100 px-3.5 text-[13px] text-soft-500"
                        >
                    </div>

                    <div>
                        <label for="reset-password" class="block text-[12.5px] font-medium text-navy-800">Kata sandi baru</label>
                        <div class="relative mt-1.5">
                            <input
                                id="reset-password"
                                type="password"
                                name="password"
                                required
                                autofocus
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                class="block h-11 w-full rounded-control border border-line-200 bg-canvas-50 pl-3.5 pr-12 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                            >
                            <button
                                type="button"
                                data-password-toggle="reset-password"
                                aria-controls="reset-password"
                                aria-pressed="false"
                                aria-label="Tampilkan kata sandi"
                                class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-r-control text-soft-500 transition hover:text-navy-900"
                            >
                                <span data-eye-show><x-heroicon-o-eye class="size-5" aria-hidden="true" /></span>
                                <span data-eye-hide class="hidden"><x-heroicon-o-eye-slash class="size-5" aria-hidden="true" /></span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="reset-password-confirmation" class="block text-[12.5px] font-medium text-navy-800">Konfirmasi kata sandi baru</label>
                        <div class="relative mt-1.5">
                            <input
                                id="reset-password-confirmation"
                                type="password"
                                name="password_confirmation"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi baru"
                                class="block h-11 w-full rounded-control border border-line-200 bg-canvas-50 pl-3.5 pr-12 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                            >
                            <button
                                type="button"
                                data-password-toggle="reset-password-confirmation"
                                aria-controls="reset-password-confirmation"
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
                        data-reset-submit
                        class="mt-2 inline-flex h-11 w-full items-center justify-center rounded-control bg-primary-700 px-4 text-[14px] font-medium text-primary-foreground transition hover:bg-primary-800 active:translate-y-px disabled:opacity-70"
                    >
                        <span data-submit-label>Simpan kata sandi baru</span>
                    </button>
                </form>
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

            const form = document.getElementById('reset-form');
            const btn = form?.querySelector('[data-reset-submit]');
            const label = btn?.querySelector('[data-submit-label]');
            if (form && btn && label) {
                form.addEventListener('submit', () => {
                    btn.disabled = true;
                    label.textContent = 'Menyimpan...';
                });
            }
        })();
    </script>
</body>
</html>
