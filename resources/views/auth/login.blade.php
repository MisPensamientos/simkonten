<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - SIMKONTEN</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
    @ddfsnStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas-50 text-navy-900 antialiased">
    <main class="grid min-h-screen lg:grid-cols-2">
        {{-- Left Editorial Showcase --}}
        <section class="hidden flex-col justify-between border-r border-line-100 bg-sidebar px-14 py-12 lg:flex">
            <a href="{{ url('/') }}" class="inline-flex items-center gap-3">
                <span class="flex h-9 w-9 items-center justify-center rounded-full bg-primary-700 text-[13px] font-bold text-primary-foreground shadow-xs">SI</span>
                <span class="text-[16px] font-semibold tracking-tight text-navy-900">SIMKONTEN<span class="text-accent">.</span></span>
            </a>

            <div class="max-w-lg space-y-6">
                <h1 class="font-['Lora',serif] text-[38px] font-medium leading-[1.15] tracking-tight text-navy-900">
                    Kelola konten Instagram dari draf hingga tayang dalam satu ruang kerja.
                </h1>
                <p class="max-w-md text-[14px] leading-relaxed text-soft-600">
                    Susun materi visual, kirim tinjauan satu klik, jadwalkan publikasi otomatis, dan pantau performa Instagram tanpa berpindah alat.
                </p>

                <div class="grid grid-cols-3 gap-3 pt-2">
                    <div class="rounded-surface border border-line-200/80 bg-surface/80 p-3.5">
                        <x-heroicon-o-photo class="size-5 text-primary-700" aria-hidden="true" />
                        <p class="mt-2.5 text-[13px] font-semibold text-navy-900">Susun Materi</p>
                        <p class="mt-0.5 text-[11px] text-soft-500">Rasio 4:5, 1:1, 9:16 &amp; live preview</p>
                    </div>
                    <div class="rounded-surface border border-line-200/80 bg-surface/80 p-3.5">
                        <x-heroicon-o-check-badge class="size-5 text-primary-700" aria-hidden="true" />
                        <p class="mt-2.5 text-[13px] font-semibold text-navy-900">Tinjau Cepat</p>
                        <p class="mt-0.5 text-[11px] text-soft-500">Setujui atau revisi dalam satu layar</p>
                    </div>
                    <div class="rounded-surface border border-line-200/80 bg-surface/80 p-3.5">
                        <x-heroicon-o-paper-airplane class="size-5 text-primary-700" aria-hidden="true" />
                        <p class="mt-2.5 text-[13px] font-semibold text-navy-900">Auto-Publish</p>
                        <p class="mt-0.5 text-[11px] text-soft-500">Terbit langsung &amp; jadwal WITA</p>
                    </div>
                </div>
            </div>

            <p class="text-[12px] text-soft-500">&copy; {{ date('Y') }} SIMKONTEN · Ruang Kerja Produksi &amp; Publikasi Instagram</p>
        </section>

        {{-- Right Focused Login Surface --}}
        <section class="flex items-center justify-center px-5 py-10 sm:px-10">
            <div class="w-full max-w-[400px] rounded-surface border border-line-100 bg-surface p-7 shadow-surface sm:p-8">
                <div class="mb-7 flex items-center gap-2.5 lg:hidden">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary-700 text-[12px] font-bold text-primary-foreground">SI</span>
                    <span class="text-[15px] font-semibold tracking-tight text-navy-900">SIMKONTEN<span class="text-accent">.</span></span>
                </div>

                <div>
                    <h2 class="font-['Lora',serif] text-[26px] font-medium leading-tight tracking-tight text-navy-900">Masuk ke akun Anda</h2>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-soft-500">Gunakan email dan kata sandi akun SIMKONTEN Anda.</p>
                </div>

                @if ($errors->any())
                    <div class="mt-5">
                        <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                    @csrf

                    <div>
                        <label for="email" class="block text-[12px] font-medium text-navy-800">Email</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            autocomplete="email"
                            placeholder="nama@instansi.go.id"
                            class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:bg-surface focus:outline-none focus:ring-2 focus:ring-primary-600/20"
                        >
                        @error('email')
                            <p class="mt-1 text-[11px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="block text-[12px] font-medium text-navy-800">Password</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            autocomplete="current-password"
                            placeholder="••••••••"
                            class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:bg-surface focus:outline-none focus:ring-2 focus:ring-primary-600/20"
                        >
                        @error('password')
                            <p class="mt-1 text-[11px] text-danger-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="flex cursor-pointer items-center gap-2 pt-0.5">
                        <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded-[4px] border-line-300 bg-canvas-50 text-primary-700 focus:ring-primary-600/30">
                        <span class="text-[12px] text-soft-500">Ingat saya di perangkat ini</span>
                    </label>

                    <button type="submit" class="mt-1 inline-flex h-10 w-full items-center justify-center rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                        Masuk
                    </button>
                </form>

                <p class="mt-7 text-center text-[11px] text-soft-400 lg:hidden">&copy; {{ date('Y') }} SIMKONTEN.</p>
            </div>
        </section>
    </main>
</body>
</html>
