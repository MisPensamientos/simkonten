<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - SIMKONTEN</title>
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
<body class="min-h-screen bg-canvas-100 text-navy-900">
    <a href="#main-content" class="sr-only fixed left-4 top-4 z-[60] rounded-control bg-primary-700 px-4 py-2 text-sm font-medium text-primary-foreground focus:not-sr-only">
        Lewati navigasi
    </a>

    @php
        $currentUser = auth()->user();
        $notificationRoute = 'admin.notifications.index';
        $unreadNotificationCount = $currentUser?->notifications()->whereNull('read_at')->count() ?? 0;
        $initial = strtoupper(substr($currentUser?->name ?? 'G', 0, 1));
    @endphp

    <header class="airdrop-header sticky top-0 z-30 border-b border-line-200/70">
        <div class="flex h-16 items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" data-sidebar-toggle aria-controls="application-sidebar" aria-expanded="false" class="inline-flex min-h-11 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3 text-xs font-medium text-navy-900 transition hover:bg-canvas-200 lg:hidden">
                    <x-heroicon-o-bars-3 class="h-5 w-5" aria-hidden="true" />
                    <span>Menu</span>
                </button>

                <a
                    href="{{ route($currentUser?->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}"
                    class="flex items-center rounded-control pr-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800 lg:hidden"
                    aria-label="SIMKONTEN"
                >
                    <x-brand-logo class="h-8 w-auto text-navy-900" />
                </a>
            </div>

            <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                <form method="GET" action="{{ \Illuminate\Support\Facades\Route::has('admin.contents.index') ? route('admin.contents.index') : '#' }}" class="relative hidden md:block">
                    <label for="global-search" class="sr-only">Cari konten</label>
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-soft-500">
                        <x-heroicon-o-magnifying-glass class="h-4 w-4" aria-hidden="true" />
                    </span>
                    <input
                        id="global-search"
                        type="search"
                        name="search"
                        value="{{ request()->routeIs('admin.contents.*') ? request('search') : '' }}"
                        placeholder="Cari konten"
                        class="block h-9 w-56 rounded-control border border-line-200 bg-surface pl-9 pr-3 text-[13px] text-navy-900 placeholder:text-soft-500 focus:border-line-300 focus:outline-none focus:ring-1 focus:ring-primary-800/40 xl:w-64"
                    />
                </form>

                <button
                    type="button"
                    role="switch"
                    data-theme-toggle
                    aria-checked="false"
                    aria-label="Aktifkan mode gelap"
                    title="Ganti mode tampilan (Terang / Gelap)"
                    class="relative inline-flex h-7 w-[52px] shrink-0 items-center rounded-pill border border-line-200 bg-canvas-200 p-0.5 transition-colors duration-200 hover:border-line-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800/50"
                >
                    <span class="pointer-events-none flex w-full items-center justify-between px-1.5 text-soft-400" aria-hidden="true">
                        <x-heroicon-o-sun class="h-3.5 w-3.5" />
                        <x-heroicon-o-moon class="h-3.5 w-3.5" />
                    </span>
                    <span
                        data-theme-thumb
                        class="pointer-events-none absolute left-0.5 top-0.5 flex h-[22px] w-[22px] items-center justify-center rounded-full bg-surface text-primary-700 shadow-xs transition-transform duration-200"
                    >
                        <x-heroicon-s-sun data-theme-icon="sun" class="h-3.5 w-3.5" aria-hidden="true" />
                        <x-heroicon-s-moon data-theme-icon="moon" class="hidden h-3.5 w-3.5" aria-hidden="true" />
                    </span>
                </button>

                <details class="relative" data-notification-menu>
                    <summary
                        data-notification-bell
                        data-unread-url="{{ \Illuminate\Support\Facades\Route::has('admin.notifications.unread-summary') ? route('admin.notifications.unread-summary') : '' }}"
                        class="relative inline-flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-control text-soft-500 transition hover:bg-canvas-200 hover:text-navy-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800/40 [&::-webkit-details-marker]:hidden"
                        aria-label="Notifikasi{{ $unreadNotificationCount ? ': '.$unreadNotificationCount.' belum dibaca' : '' }}"
                    >
                        <x-heroicon-o-bell class="h-[18px] w-[18px]" aria-hidden="true" />
                        <span
                            data-notification-dot
                            @class(['absolute right-2 top-2 h-1.5 w-1.5 rounded-full bg-accent ring-2 ring-canvas-100', 'hidden' => $unreadNotificationCount <= 0])
                            aria-hidden="true"
                        ></span>
                    </summary>
                    <div class="absolute right-0 z-50 mt-2 w-72 max-w-[calc(100vw-2rem)] origin-top-right">
                        <x-card class="w-full gap-2.5 rounded-panel border border-line-200 bg-surface p-3 shadow-lg">
                            @if (\Illuminate\Support\Facades\View::exists('components.push-subscription-control'))
                                @include('components.push-subscription-control', ['publicKey' => config('services.web_push.vapid_public_key')])
                                <x-separator />
                            @endif
                            <a
                                href="{{ \Illuminate\Support\Facades\Route::has($notificationRoute) ? route($notificationRoute) : '#' }}"
                                class="flex items-center justify-between gap-2 rounded-control px-2 py-2 text-[12.5px] font-medium text-navy-900 transition hover:bg-canvas-100 hover:text-primary-700"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <x-heroicon-o-bell class="size-4 text-soft-500" aria-hidden="true" />
                                    <span>Lihat semua notifikasi</span>
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    @if ($unreadNotificationCount > 0)
                                        <span class="rounded-pill bg-primary-700 px-1.5 py-0.5 text-[10px] font-semibold tabular-nums text-primary-foreground">{{ $unreadNotificationCount }}</span>
                                    @endif
                                    <x-heroicon-o-chevron-right class="size-3.5 text-soft-400" aria-hidden="true" />
                                </span>
                            </a>
                        </x-card>
                    </div>
                </details>

                <details class="relative" data-profile-menu>
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full p-0.5 text-left text-navy-900 transition hover:bg-canvas-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800/40 [&::-webkit-details-marker]:hidden">
                        <x-ui.avatar :initials="$initial" size="sm" />
                        <span class="sr-only">Buka menu profil</span>
                    </summary>
                    <div class="absolute right-0 z-50 mt-2 w-64 max-w-[calc(100vw-2rem)] origin-top-right">
                        <x-card class="w-full gap-2.5 rounded-panel border border-line-200 bg-surface p-3 shadow-lg">
                            <div class="flex items-center gap-2.5 px-1 py-1">
                                <x-ui.avatar :initials="$initial" size="sm" class="shrink-0" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[13px] font-semibold text-navy-900">{{ $currentUser?->name }}</p>
                                    <p class="truncate text-[11px] text-soft-500">{{ $currentUser?->email }}</p>
                                </div>
                                <span class="shrink-0 rounded-pill border border-line-200 bg-canvas-100 px-2 py-0.5 text-[10px] font-medium capitalize text-soft-600">
                                    {{ $currentUser?->role }}
                                </span>
                            </div>
                            <x-separator />
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-btn type="submit" style="ghost" alignment="left" class="w-full justify-start gap-2 rounded-control px-2.5 py-2 text-[13px] font-medium text-danger hover:bg-danger-subtle">
                                    <x-heroicon-o-arrow-left-start-on-rectangle class="size-4 shrink-0" aria-hidden="true" />
                                    Keluar
                                </x-btn>
                            </form>
                        </x-card>
                    </div>
                </details>
            </div>
        </div>
    </header>

    <div class="flex min-h-[calc(100vh-4rem)]">
        @include('components.sidebar')

        <div class="flex min-w-0 flex-1 flex-col">
            <main id="main-content" tabindex="-1" class="flex-1">
                <div class="mx-auto w-full max-w-[1440px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    @yield('content')
                </div>
            </main>
        </div>
    </div>
    <x-ui.toast-stack />
    @ddfsnScripts
    <script>
        (() => {
            const toggleBtn = document.querySelector('[data-theme-toggle]');
            const thumb = toggleBtn?.querySelector('[data-theme-thumb]');
            const moonIcon = toggleBtn?.querySelector('[data-theme-icon="moon"]');
            const sunIcon = toggleBtn?.querySelector('[data-theme-icon="sun"]');

            const applyTheme = (theme, persist = false) => {
                const isDark = theme === 'dark';
                document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
                document.documentElement.classList.toggle('dark', isDark);
                if (thumb) {
                    thumb.classList.toggle('translate-x-6', isDark);
                    thumb.classList.toggle('translate-x-0', !isDark);
                }
                if (sunIcon) sunIcon.classList.toggle('hidden', isDark);
                if (moonIcon) moonIcon.classList.toggle('hidden', !isDark);
                if (toggleBtn) {
                    toggleBtn.setAttribute('aria-checked', isDark ? 'true' : 'false');
                    toggleBtn.setAttribute('aria-label', isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap');
                }
                if (persist) {
                    try {
                        localStorage.setItem('simkonten-theme', isDark ? 'dark' : 'light');
                    } catch (_) {}
                }
            };

            const initialTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            applyTheme(initialTheme, false);

            toggleBtn?.addEventListener('click', () => {
                const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
                applyTheme(next, true);
            });
        })();

        (() => {
            const bell = document.querySelector('[data-notification-bell]');
            const dot = bell?.querySelector('[data-notification-dot]');
            const url = bell?.dataset.unreadUrl;
            if (!bell || !dot || !url) return;

            const pollUnread = async () => {
                if (document.hidden) return;
                try {
                    const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!res.ok) return;
                    const data = await res.json();
                    const count = Number(data?.unread_count || 0);
                    dot.classList.toggle('hidden', count <= 0);
                    bell.setAttribute('aria-label', count > 0 ? `Notifikasi: ${count} belum dibaca` : 'Notifikasi');
                } catch (_) {
                    // Abaikan gangguan jaringan sementara
                }
            };

            window.setInterval(pollUnread, 15000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) pollUnread();
            });
        })();
    </script>
</body>
</html>
