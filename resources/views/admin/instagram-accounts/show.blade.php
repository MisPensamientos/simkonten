@extends('layouts.app')

@section('title', 'Detail Akun Instagram')
@section('page-title', 'Detail Akun Instagram')

@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-soft-500">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-primary-700">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.instagram-accounts.index') }}" class="hover:text-primary-700">Akun Instagram</a>
        <span>/</span>
        <span class="font-medium text-navy-900">{{ $account->username ? '@'.$account->username : 'Akun #'.$account->id }}</span>
    </div>
@endsection

@section('content')
<div class="mx-auto max-w-4xl space-y-5">

    {{-- Flash & error feedback dari controller lifecycle --}}
    @if (session('success'))
        <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('error'))
        <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
    @endif
    @if ($errors->has('instagram_connection'))
        <x-ui.alert tone="danger" title="Koneksi Instagram gagal">
            {{ $errors->first('instagram_connection') }}
        </x-ui.alert>
    @endif

    {{-- Identitas akun --}}
    <div class="rounded-card bg-surface p-6 shadow-surface">
        <div class="flex flex-col gap-4 border-b border-canvas-100 pb-5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex min-w-0 items-center gap-4">
                <x-instagram-account-avatar :account="$account" size="lg" />

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="truncate text-xl font-semibold text-navy-900 sm:text-2xl">
                            {{-- Akun ini hanya dapat dibuka bila identitasnya sudah
                                 terverifikasi, sehingga fallback-nya memakai
                                 Instagram user id — bukan menyebutnya belum
                                 terverifikasi (ACC-05 §9). --}}
                            {{ $account->username ? '@'.$account->username : 'ID '.$account->ig_user_id }}
                        </h2>
                        <x-instagram-account-status :account="$account" />
                    </div>
                    <p class="mt-1 text-xs text-soft-500">
                        {{ $account->username ? 'Instagram Business Account' : 'Identitas Instagram belum dapat dibaca dari koneksi ini.' }}
                    </p>
                </div>
            </div>

            <a
                href="{{ route('admin.instagram-accounts.index') }}"
                class="shrink-0 rounded-control border border-line-200 bg-surface px-4 py-2 text-xs font-medium text-navy-900 transition hover:bg-canvas-100"
            >
                Kembali
            </a>
        </div>

        {{-- Detail domain. `connected_account_id` sengaja TIDAK ditampilkan:
             itu referensi internal Composio, bukan informasi yang dibutuhkan
             pengguna SIMKONTEN. --}}
        <dl class="mt-6 grid grid-cols-1 gap-6 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="font-semibold uppercase tracking-wider text-soft-500">Username</dt>
                <dd class="mt-1 break-words text-sm font-medium text-navy-900">
                    {{ $account->username ? '@'.$account->username : '—' }}
                </dd>
            </div>

            <div>
                <dt class="font-semibold uppercase tracking-wider text-soft-500">ID Instagram</dt>
                <dd class="mt-1 break-all text-sm font-medium text-navy-900">{{ $account->ig_user_id ?: '—' }}</dd>
            </div>

            <div>
                <dt class="font-semibold uppercase tracking-wider text-soft-500">Status SIMKONTEN</dt>
                <dd class="mt-1 text-sm font-medium text-navy-900">{{ ucfirst($account->status) }}</dd>
            </div>

            <div>
                <dt class="font-semibold uppercase tracking-wider text-soft-500">Status Koneksi</dt>
                <dd class="mt-1 text-sm font-medium text-navy-900">{{ $account->external_status ?: '—' }}</dd>
            </div>

            <div>
                <dt class="font-semibold uppercase tracking-wider text-soft-500">Terhubung Pada</dt>
                <dd class="mt-1 text-sm font-medium text-navy-900">
                    {{ \App\Services\TimezoneService::formatHumanWita($account->connected_at) ?? '—' }}
                </dd>
            </div>

            <div>
                <dt class="font-semibold uppercase tracking-wider text-soft-500">Verifikasi Terakhir</dt>
                <dd class="mt-1 text-sm font-medium text-navy-900">
                    {{ \App\Services\TimezoneService::formatHumanWita($account->last_verified_at) ?? '—' }}
                </dd>
            </div>
        </dl>

        @if ($account->isError() && filled($account->last_error))
            <div class="mt-6">
                <x-ui.alert tone="danger" title="Pesan kesalahan terakhir">
                    {{ $account->last_error }}
                </x-ui.alert>
            </div>
        @endif
    </div>

    {{-- Aksi — seluruhnya memakai endpoint lifecycle ACC-03 yang sudah ada.
         Tidak ada OAuth flow baru di frontend; `connect`/`reconnect` hanya
         memulai sesi lalu mengalihkan pengguna ke halaman otorisasi Composio. --}}
    <div class="rounded-card bg-surface p-6 shadow-surface">
        <h3 class="text-sm font-semibold text-navy-900">Tindakan</h3>
        <p class="mt-1 text-xs leading-relaxed text-soft-500">
            Koneksi diverifikasi ulang secara server-side. Identitas Instagram hanya dianggap sah setelah verifikasi berhasil.
        </p>

        <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap">
            {{-- VERIFY — tersedia bila koneksi sudah memiliki referensi dan
                 identitasnya belum/tidak lagi valid. --}}
            @if (! $account->isConnected() && filled($account->connected_account_id))
                <form method="POST" action="{{ route('admin.instagram-accounts.verify', $account) }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-control bg-primary-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-800 sm:w-auto"
                    >
                        {{ $account->isError() ? 'Coba Verifikasi Ulang' : 'Verifikasi Koneksi' }}
                    </button>
                </form>
            @endif

            {{-- RECONNECT — membuat sesi koneksi baru untuk akun yang sama. --}}
            <form method="POST" action="{{ route('admin.instagram-accounts.reconnect', $account) }}">
                @csrf
                <button
                    type="submit"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-control border border-line-200 bg-surface px-5 py-2.5 text-sm font-medium text-navy-900 transition hover:bg-canvas-100 sm:w-auto"
                >
                    {{ $account->isConnected() ? 'Hubungkan Ulang' : 'Hubungkan' }}
                </button>
            </form>

            {{-- DISCONNECT — destructive, maka WAJIB konfirmasi. Default-nya
                 local-only dan reversible: baris akun tetap ada. --}}
            @if ($account->isConnected())
                <form
                    method="POST"
                    action="{{ route('admin.instagram-accounts.disconnect', $account) }}"
                    onsubmit="return confirm('Putuskan akun {{ $account->username ? '@'.$account->username : 'ini' }} dari SIMKONTEN? Akun dapat dihubungkan kembali nanti.');"
                    class="sm:ml-auto"
                >
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-control border border-danger-200 bg-danger-50 px-5 py-2.5 text-sm font-semibold text-danger-700 transition hover:bg-danger-100 sm:w-auto"
                    >
                        Putuskan
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Menambahkan akun lain: mengarah ke endpoint connect yang sama dengan
         CTA pada Account List, sehingga tidak ada endpoint kedua.

         FIX-ACC-05B: sesi Connect Link selalu baru, dan pemilihan akun Instagram
         terjadi pada halaman Meta — bukan di SIMKONTEN. --}}
    <div class="rounded-card bg-surface p-6 shadow-surface">
        <h3 class="text-sm font-semibold text-navy-900">Hubungkan akun Instagram lain</h3>
        <p class="mt-1 text-xs leading-relaxed text-soft-500">
            SIMKONTEN mendukung lebih dari satu akun Instagram. Setiap akun dikelola terpisah dan memiliki identitasnya sendiri.
        </p>
        <form method="POST" action="{{ route('admin.instagram-accounts.connect') }}" class="mt-4">
            @csrf
            <button
                type="submit"
                class="inline-flex w-full items-center justify-center gap-2 rounded-control border border-line-200 bg-surface px-5 py-2.5 text-sm font-medium text-navy-900 transition hover:bg-canvas-100 sm:w-auto"
            >
                <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                Connect Instagram Account
            </button>
        </form>
        <p class="mt-2 text-xs text-soft-500">
            Anda akan diarahkan ke Meta untuk memilih akun Instagram.
        </p>
    </div>

</div>
@endsection
