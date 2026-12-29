<div data-sidebar-backdrop class="fixed inset-0 z-40 hidden bg-strong/60 backdrop-blur-[2px] lg:hidden" aria-hidden="true"></div>

<aside
    id="application-sidebar"
    class="fixed inset-y-0 left-0 z-50 h-dvh -translate-x-full p-3 pr-0 transition-transform duration-200 ease-out lg:sticky lg:top-16 lg:h-[calc(100vh-4rem)] lg:translate-x-0"
>
    <div class="sidebar-warm-surface flex h-full w-60 flex-col overflow-hidden rounded-[28px] border border-line-200 text-sidebar-foreground">
        {{-- Logo SIMKONTEN di atas sidebar + tombol tutup mobile --}}
        <div class="flex items-center justify-between gap-2 border-b border-line-100/80 px-4 py-3.5">
            <a
                href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}"
                class="inline-flex items-center rounded-control focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800"
                aria-label="SIMKONTEN"
            >
                <x-brand-logo class="h-8 w-auto text-navy-900" />
            </a>
            <button type="button" data-sidebar-close class="inline-flex min-h-9 min-w-9 items-center justify-center rounded-control text-soft-600 hover:bg-sidebar-active lg:hidden" aria-label="Tutup navigasi">
                <x-heroicon-o-x-mark class="h-5 w-5" aria-hidden="true" />
            </button>
        </div>

        {{-- Navigasi Utama --}}
        <nav aria-label="Navigasi utama" class="flex-1 overflow-y-auto overflow-x-hidden pb-4 pl-3 pr-0 pt-4">
            <div class="space-y-1">
                <x-sidebar-link href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}" :active="request()->routeIs('admin.dashboard') || request()->routeIs('workspace.dashboard')" icon="dashboard">
                    Dashboard
                </x-sidebar-link>
                @if (auth()->user()->isAdmin())
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.review.index') ? route('admin.review.index') : '#' }}" :active="request()->routeIs('admin.review.*')" icon="review">
                        Tinjauan
                    </x-sidebar-link>
                @endif
            </div>

            <p class="px-4 pb-1 pt-4 text-xs font-medium text-soft-600">Konten</p>
            <div class="space-y-1">
                <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.contents.index') ? route('admin.contents.index') : '#' }}" :active="request()->routeIs('admin.contents.*')" icon="contents">
                    {{ auth()->user()->isAdmin() ? 'Konten' : 'Konten Saya' }}
                </x-sidebar-link>
            </div>

            @if (auth()->user()->isAdmin())
                <p class="px-4 pb-1 pt-4 text-xs font-medium text-soft-600">Publikasi dan Laporan</p>
                <div class="space-y-1">
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.instagram-accounts.index') ? route('admin.instagram-accounts.index') : '#' }}" :active="request()->routeIs('admin.instagram-accounts.*')" icon="instagram">
                        Akun Instagram
                    </x-sidebar-link>
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.reports.contents') ? route('admin.reports.contents') : '#' }}" :active="request()->routeIs('admin.reports.*')" icon="reports">
                        Laporan
                    </x-sidebar-link>
                </div>
            @endif

            <p class="px-4 pb-1 pt-4 text-xs font-medium text-soft-600">Operasional</p>
            <div class="space-y-1">
                @if (auth()->user()->isAdmin())
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.calendar') ? route('admin.calendar') : '#' }}" :active="request()->routeIs('admin.calendar')" icon="calendar">
                        Jadwal
                    </x-sidebar-link>
                @else
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('workspace.schedules') ? route('workspace.schedules') : '#' }}" :active="request()->routeIs('workspace.schedules')" icon="calendar">
                        Jadwal
                    </x-sidebar-link>
                @endif
                <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.notifications.index') ? route('admin.notifications.index') : '#' }}" :active="request()->routeIs('admin.notifications.*')" icon="notifications">
                    Notifikasi
                </x-sidebar-link>
            </div>

            @if (auth()->user()->isAdmin())
                <p class="px-4 pb-1 pt-4 text-xs font-medium text-soft-600">Administrasi</p>
                <div class="space-y-1">
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.users.index') ? route('admin.users.index') : '#' }}" :active="request()->routeIs('admin.users.*')" icon="users">
                        Pengguna
                    </x-sidebar-link>
                    <x-sidebar-link href="{{ \Illuminate\Support\Facades\Route::has('admin.activity-logs.index') ? route('admin.activity-logs.index') : '#' }}" :active="request()->routeIs('admin.activity-logs.*')" icon="logs">
                        Log Aktivitas
                    </x-sidebar-link>
                </div>
            @endif
        </nav>

        {{-- Footer Kapsul: Tombol Keluar --}}
        <div class="border-t border-line-200/80 p-3">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button
                    type="submit"
                    class="flex min-h-11 w-full items-center gap-3 rounded-control px-4 py-2 text-[13px] font-medium text-sidebar-foreground transition hover:bg-sidebar-active/80 hover:text-navy-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800 active:scale-[0.98]"
                >
                    <svg aria-hidden="true" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                    </svg>
                    <span class="truncate">Keluar</span>
                </button>
            </form>
        </div>
    </div>
</aside>
