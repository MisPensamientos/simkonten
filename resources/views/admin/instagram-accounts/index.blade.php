@extends('layouts.app')

@section('title', 'Akun Instagram')
@section('page-title', 'Akun Instagram')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Akun Instagram</span>
@endsection

@section('content')
<div class="space-y-5">
    @if (session('success'))
        <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('error'))
        <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
    @endif
    @if ($errors->has('instagram_connection'))
        <x-ui.alert tone="danger" title="Koneksi Instagram gagal">{{ $errors->first('instagram_connection') }}</x-ui.alert>
    @endif

    @if ($hasPendingLink ?? false)
        <div class="flex flex-col gap-3 rounded-surface border border-warning-200 bg-warning-50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-[13px] font-medium text-navy-900">Ada koneksi Instagram yang belum diselesaikan</p>
                <p class="mt-0.5 text-[12px] text-soft-500">Selesaikan otorisasi di Instagram, lalu verifikasi untuk menambahkan akun.</p>
            </div>
            <form method="POST" action="{{ route('admin.instagram-accounts.complete') }}" class="shrink-0">
                @csrf
                <button type="submit" class="inline-flex min-h-9 items-center justify-center rounded-control border border-warning-300 px-3 text-[12px] font-medium text-warning-700 transition hover:bg-warning-100">
                    Selesaikan verifikasi
                </button>
            </form>
        </div>
    @endif

    <x-ui.page-header
        title="Akun Instagram"
        description="Kelola koneksi akun Instagram untuk publikasi otomatis dan penjadwalan SIMKONTEN."
    />

    <div class="grid items-start gap-5 lg:grid-cols-12">
        {{-- Left Column (8 cols): Connected Account Cards --}}
        <section class="space-y-4 lg:col-span-8" aria-label="Instagram Monitoring">
            <div class="flex items-center justify-between">
                <p class="text-[12px] font-semibold text-navy-900">Connected Account</p>
                @if ($accounts->total() > 0)
                    <p class="text-[12px] tabular-nums text-soft-500">
                        {{ number_format($connectedCount) }} terhubung · {{ number_format($disconnectedCount) }} terputus
                        @if ($errorCount > 0)
                            · <span class="text-danger-700">{{ number_format($errorCount) }} error</span>
                        @endif
                    </p>
                @endif
            </div>

            @if ($accounts->isEmpty())
                <div class="rounded-surface border border-line-100 bg-surface p-6 shadow-surface">
                    <x-ui.empty-state
                        title="Belum ada akun Instagram"
                        description="Gunakan panel Hubungkan akun baru di sebelah kanan untuk mulai mempublikasikan dan menjadwalkan konten dari SIMKONTEN."
                    />
                </div>
            @else
                <ul role="list" class="grid gap-3 sm:grid-cols-2">
                    @foreach ($accounts as $account)
                        <li>
                            <a href="{{ route('admin.instagram-accounts.show', $account) }}" class="group flex h-full flex-col justify-between gap-4 rounded-surface border border-line-100 bg-surface p-4 shadow-surface transition duration-150 hover:-translate-y-0.5 hover:border-line-300">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <x-instagram-account-avatar :account="$account" size="sm" />
                                        <div class="min-w-0">
                                            <p class="truncate text-[14px] font-semibold text-navy-900">
                                                {{ $account->username ? '@'.$account->username : 'ID '.$account->ig_user_id }}
                                            </p>
                                            <p class="mt-0.5 text-[11px] tabular-nums text-soft-500">
                                                {{ $account->last_verified_at ? 'Diverifikasi '.\App\Services\TimezoneService::formatHumanWita($account->last_verified_at, 'd M Y') : 'Belum diverifikasi' }}
                                            </p>
                                        </div>
                                    </div>
                                    <x-instagram-account-lamp :account="$account" />
                                </div>

                                <div class="flex items-center justify-between border-t border-line-100 pt-3">
                                    <x-ui.badge :tone="$account->isConnected() ? 'success' : ($account->isError() ? 'danger' : 'neutral')">
                                        {{ $account->isConnected() ? 'Terhubung' : ($account->isError() ? 'Error' : 'Terputus') }}
                                    </x-ui.badge>
                                    <span class="inline-flex items-center gap-1 text-[12px] font-medium text-primary-700 group-hover:underline">
                                        Kelola
                                        <x-heroicon-o-chevron-right class="size-3.5" aria-hidden="true" />
                                    </span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($accounts->hasPages())
                    <x-ui.pagination :paginator="$accounts" />
                @endif
            @endif
        </section>

        {{-- Right Column (4 cols): Connect Account Showcase --}}
        <aside class="rounded-surface border border-line-100 bg-surface p-5 shadow-surface lg:col-span-4">
            <h2 class="text-[14px] font-semibold text-navy-900">Hubungkan akun baru</h2>
            <p class="mt-1 text-[12px] leading-relaxed text-soft-500">
                SIMKONTEN terhubung ke akun Instagram melalui Composio untuk publikasi otomatis, jadwal WITA, dan sinkronisasi insight.
            </p>

            <ol class="mt-4 space-y-2.5 text-[12px] text-soft-600">
                <li class="flex items-start gap-2.5">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-canvas-200 text-[10px] font-semibold text-navy-900">1</span>
                    <span>Klik tombol di bawah untuk membuka otorisasi Meta.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-canvas-200 text-[10px] font-semibold text-navy-900">2</span>
                    <span>Pilih akun Instagram yang ingin dipakai.</span>
                </li>
                <li class="flex items-start gap-2.5">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-canvas-200 text-[10px] font-semibold text-navy-900">3</span>
                    <span>Akun langsung siap untuk publikasi 1-klik &amp; auto-publish.</span>
                </li>
            </ol>

            <form method="POST" action="{{ route('admin.instagram-accounts.connect') }}" class="mt-5">
                @csrf
                <button type="submit" aria-label="Connect Instagram Account" class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                    <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" />
                    Hubungkan akun
                </button>
            </form>
            <p class="mt-2 text-[11px] text-soft-400">Anda akan diarahkan ke Meta untuk memilih akun Instagram.</p>
        </aside>
    </div>
</div>
@endsection
