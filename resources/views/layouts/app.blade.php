<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - SIMKONTEN</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Outfit:wght@400;500;600&display=swap" rel="stylesheet">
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

    <header class="sticky top-0 z-30 border-b border-line-200 bg-canvas-100">
        <div class="flex h-16 items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" data-sidebar-toggle aria-controls="application-sidebar" aria-expanded="false" class="inline-flex min-h-11 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3 text-xs font-medium text-navy-900 transition hover:bg-canvas-200 lg:hidden">
                    <x-heroicon-o-bars-3 class="h-5 w-5" aria-hidden="true" />
                    <span>Menu</span>
                </button>

                <a
                    href="{{ route($currentUser?->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}"
                    class="flex items-center gap-2.5 rounded-control pr-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800"
                >
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control bg-primary-700 text-xs font-bold tracking-tight text-primary-foreground">
                        SM
                    </span>
                    <span class="font-heading text-[16px] font-semibold tracking-tight text-navy-900">
                        SIMKONTEN<span class="text-primary-700">.</span>
                    </span>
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

                <a
                    href="{{ \Illuminate\Support\Facades\Route::has($notificationRoute) ? route($notificationRoute) : '#' }}"
                    data-notification-bell
                    data-unread-url="{{ \Illuminate\Support\Facades\Route::has('admin.notifications.unread-summary') ? route('admin.notifications.unread-summary') : '' }}"
                    class="relative inline-flex h-10 w-10 items-center justify-center rounded-control text-soft-500 transition hover:bg-canvas-200 hover:text-navy-900"
                    aria-label="Notifikasi{{ $unreadNotificationCount ? ': '.$unreadNotificationCount.' belum dibaca' : '' }}"
                >
                    <x-heroicon-o-bell class="h-[18px] w-[18px]" aria-hidden="true" />
                    <span
                        data-notification-dot
                        @class(['absolute right-2 top-2 h-1.5 w-1.5 rounded-full bg-accent ring-2 ring-canvas-100', 'hidden' => $unreadNotificationCount <= 0])
                        aria-hidden="true"
                    ></span>
                </a>

                <details class="relative" data-profile-menu>
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-full p-0.5 text-left text-navy-900 transition hover:bg-canvas-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800/40 [&::-webkit-details-marker]:hidden">
                        <x-ui.avatar :initials="$initial" size="sm" />
                        <span class="sr-only">Buka menu profil</span>
                    </summary>
                    <div class="absolute right-0 z-50 mt-2 w-72 max-w-[calc(100vw-2rem)] origin-top-right">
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
                            @if (\Illuminate\Support\Facades\View::exists('components.push-subscription-control'))
                                <x-separator />
                                @include('components.push-subscription-control', ['publicKey' => config('services.web_push.vapid_public_key')])
                            @endif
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
