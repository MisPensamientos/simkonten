<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Kata Sandi - SIMKONTEN</title>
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
            aria-labelledby="forgot-heading"
            class="airdrop-card login-panel-enter w-full max-w-md overflow-hidden rounded-surface border border-line-200/80"
        >
            <div class="h-1 w-full bg-primary-700" aria-hidden="true"></div>

            <div class="px-6 py-8 sm:px-9 sm:py-9">
                <div class="flex flex-col items-center text-center">
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-control" aria-label="SIMKONTEN">
                        <x-brand-logo class="h-14 w-auto text-navy-900 sm:h-16" />
                    </a>
                    <h1 id="forgot-heading" class="mt-4 font-heading text-[22px] font-medium leading-[1.2] tracking-tight text-navy-900">
                        Lupa kata sandi
                    </h1>
                    <p class="mt-2 text-[13px] leading-relaxed text-soft-500">
                        Masukkan username atau email akun Anda untuk menerima tautan atur ulang kata sandi.
                    </p>
                </div>

                @if (session('status'))
                    <div role="status" class="mt-5 rounded-control border border-success-200 bg-success-50 px-3.5 py-2.5 text-[12.5px] font-medium text-success-700">
                        {{ session('status') }}
                    </div>
                @endif

                <form id="forgot-form" method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
                    @csrf

                    <div>
                        <label for="identifier" class="block text-[13px] font-medium text-navy-800">Username atau email</label>
                        <input
                            id="identifier"
                            type="text"
                            name="identifier"
                            value="{{ old('identifier') }}"
                            required
                            autofocus
                            autocomplete="username"
                            placeholder="Masukkan username atau email"
                            aria-invalid="{{ $errors->has('identifier') ? 'true' : 'false' }}"
                            @if ($errors->has('identifier')) aria-describedby="identifier-error" @endif
                            class="mt-1.5 block h-11 w-full rounded-control border border-line-200 bg-canvas-50 px-3.5 text-[14px] text-navy-900 placeholder:text-soft-500/75 transition focus:border-primary-700 focus:bg-surface"
                        >
                        @error('identifier')
                            <p id="identifier-error" class="mt-1.5 text-[12px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <button
                        type="submit"
                        data-forgot-submit
                        class="inline-flex h-11 w-full items-center justify-center rounded-control bg-primary-700 px-4 text-[14px] font-medium text-primary-foreground transition hover:bg-primary-800 active:translate-y-px disabled:opacity-70"
                    >
                        <span data-submit-label>Kirim tautan reset</span>
                    </button>
                </form>

                <p class="mt-6 border-t border-line-100 pt-5 text-center text-[13px] text-soft-500">
                    Ingat kata sandi Anda?
                    <a href="{{ route('login') }}" class="font-medium text-primary-700 transition hover:underline">
                        Kembali masuk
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
            const form = document.getElementById('forgot-form');
            const btn = form?.querySelector('[data-forgot-submit]');
            const label = btn?.querySelector('[data-submit-label]');
            if (form && btn && label) {
                form.addEventListener('submit', () => {
                    btn.disabled = true;
                    label.textContent = 'Mengirim tautan...';
                });
            }
        })();
    </script>
</body>
</html>
