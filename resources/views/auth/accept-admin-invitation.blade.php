<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivasi Akun Admin - SIMKONTEN</title>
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
            aria-labelledby="invite-heading"
            class="airdrop-card login-panel-enter w-full max-w-md overflow-hidden rounded-surface border border-line-200/80"
        >
            <div class="h-1 w-full bg-primary-700" aria-hidden="true"></div>

            <div class="px-6 py-8 sm:px-9 sm:py-9">
                <div class="flex flex-col items-center text-center">
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-control" aria-label="SIMKONTEN - Kantor Imigrasi TPI I Banjarbaru">
                        <x-brand-logo class="h-14 w-auto text-navy-900 sm:h-16" />
                    </a>
                    <h1 id="invite-heading" class="mt-4 font-heading text-[22px] font-medium leading-[1.2] tracking-tight text-navy-900">
                        Aktivasi Akun Administrator
                    </h1>
                    <p class="mt-2 text-[13px] leading-relaxed text-soft-500">
                        Anda diundang oleh <strong class="font-medium text-navy-900">{{ $invitation->inviter?->name ?? 'Administrator' }}</strong>. Buat username dan kata sandi untuk mengaktifkan akun admin.
                    </p>
                </div>

                @if ($errors->any())
                    <div class="mt-5 rounded-control border border-danger-200 bg-danger-50 px-3.5 py-2.5 text-[12px] text-danger-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form method="POST" action="{{ $submitUrl }}" class="mt-6 space-y-4">
                    @csrf

                    <div>
                        <label for="invite-email" class="block text-[12px] font-medium text-navy-900">Email undangan</label>
                        <input
                            id="invite-email"
                            type="email"
                            value="{{ $invitation->email }}"
                            readonly
                            class="mt-1.5 h-10 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[13px] text-soft-500"
                        />
                    </div>

                    <div>
                        <label for="invite-username" class="block text-[12px] font-medium text-navy-900">Username</label>
                        <input
                            id="invite-username"
                            name="username"
                            type="text"
                            value="{{ old('username') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="contoh: admin_humas"
                            class="mt-1.5 h-10 w-full rounded-control border border-line-200 bg-surface px-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
                        />
                    </div>

                    <div>
                        <label for="invite-password" class="block text-[12px] font-medium text-navy-900">Kata sandi</label>
                        <div class="relative mt-1.5">
                            <input
                                id="invite-password"
                                name="password"
                                type="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                class="h-10 w-full rounded-control border border-line-200 bg-surface pl-3 pr-11 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
                            />
                            <button
                                type="button"
                                data-password-toggle="invite-password"
                                aria-controls="invite-password"
                                aria-pressed="false"
                                aria-label="Tampilkan kata sandi"
                                class="absolute inset-y-0 right-0 inline-flex w-10 items-center justify-center rounded-r-control text-soft-500 transition hover:text-navy-900"
                            >
                                <span data-eye-show><x-heroicon-o-eye class="size-5" aria-hidden="true" /></span>
                                <span data-eye-hide class="hidden"><x-heroicon-o-eye-slash class="size-5" aria-hidden="true" /></span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="invite-password-confirmation" class="block text-[12px] font-medium text-navy-900">Konfirmasi kata sandi</label>
                        <div class="relative mt-1.5">
                            <input
                                id="invite-password-confirmation"
                                name="password_confirmation"
                                type="password"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi"
                                class="h-10 w-full rounded-control border border-line-200 bg-surface pl-3 pr-11 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
                            />
                            <button
                                type="button"
                                data-password-toggle="invite-password-confirmation"
                                aria-controls="invite-password-confirmation"
                                aria-pressed="false"
                                aria-label="Tampilkan konfirmasi kata sandi"
                                class="absolute inset-y-0 right-0 inline-flex w-10 items-center justify-center rounded-r-control text-soft-500 transition hover:text-navy-900"
                            >
                                <span data-eye-show><x-heroicon-o-eye class="size-5" aria-hidden="true" /></span>
                                <span data-eye-hide class="hidden"><x-heroicon-o-eye-slash class="size-5" aria-hidden="true" /></span>
                            </button>
                        </div>
                    </div>

                    <button
                        type="submit"
                        class="mt-2 inline-flex h-10 w-full items-center justify-center rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800"
                    >
                        Aktifkan Akun Admin
                    </button>
                </form>
            </div>
        </section>

        <p class="mt-6 text-[12px] text-soft-500">
            &copy; {{ date('Y') }} SIMKONTEN
        </p>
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
        })();
    </script>
</body>
</html>
