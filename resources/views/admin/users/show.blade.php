@extends('layouts.app')

@section('title', 'Detail Pengguna - ' . $user->name)
@section('page-title', 'Detail Pengguna')

@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-soft-500">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-primary-700">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.users.index') }}" class="hover:text-primary-700">Manajemen Pengguna</a>
        <span>/</span>
        <span class="font-medium text-navy-900">{{ $user->name }}</span>
    </div>
@endsection

@section('content')
<div class="mx-auto max-w-4xl space-y-5">

    {{-- Detail Info Card --}}
    <div class="rounded-card bg-surface p-6 shadow-surface">
        <div class="flex flex-col justify-between gap-4 border-b border-canvas-100 pb-5 sm:flex-row sm:items-center">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h2 class="text-xl font-semibold text-navy-900 sm:text-2xl">{{ $user->name }}</h2>
                    <span class="inline-flex items-center rounded-md bg-primary-50 px-2.5 py-0.5 text-xs font-semibold text-primary-700">
                        {{ $user->roleLabel() }}
                    </span>

                    @if ($user->is_active)
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-success-200 bg-success-50 px-2.5 py-0.5 text-xs font-medium text-success-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-success-700"></span>
                            Aktif
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-line-200 bg-canvas-100 px-2.5 py-0.5 text-xs font-medium text-navy-900">
                            <span class="h-1.5 w-1.5 rounded-full bg-muted-400"></span>
                            Nonaktif
                        </span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-soft-500">{{ $user->email }}</p>
            </div>

            <div class="flex items-center gap-2">
                <a
                    href="{{ route('admin.users.edit', $user) }}"
                    class="rounded-control bg-primary-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-primary-800"
                >
                    Edit Pengguna
                </a>
                <a
                    href="{{ route('admin.users.index') }}"
                    class="rounded-control border border-line-200 bg-surface px-4 py-2 text-xs font-medium text-navy-900 transition hover:bg-canvas-100"
                >
                    Kembali
                </a>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-6 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <p class="font-semibold uppercase tracking-wider text-soft-500">Alamat Email</p>
                <p class="mt-1 text-sm font-medium text-navy-900">{{ $user->email }}</p>
            </div>

            <div>
                <p class="font-semibold uppercase tracking-wider text-soft-500">Role Sistem</p>
                <p class="mt-1 text-sm font-medium text-navy-900">{{ $user->roleLabel() }}</p>
            </div>

            <div>
                <p class="font-semibold uppercase tracking-wider text-soft-500">Status Akses</p>
                <p class="mt-1 text-sm font-medium text-navy-900">
                    {{ $user->is_active ? 'Aktif (Dapat Login)' : 'Nonaktif (Tidak Dapat Login)' }}
                </p>
            </div>

            <div>
                <p class="font-semibold uppercase tracking-wider text-soft-500">Terdaftar Pada</p>
                <p class="mt-1 text-sm font-medium text-navy-900">{{ \App\Services\TimezoneService::formatHumanWita($user->created_at) ?? '-' }}</p>
            </div>

            <div>
                <p class="font-semibold uppercase tracking-wider text-soft-500">Terakhir Diperbarui</p>
                <p class="mt-1 text-sm font-medium text-navy-900">{{ \App\Services\TimezoneService::formatHumanWita($user->updated_at) ?? '-' }}</p>
            </div>
        </div>
    </div>

    {{-- Relasi & Aktivitas Summary Card --}}
    <div class="space-y-4 rounded-card bg-surface p-6 shadow-surface">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-navy-900">Ringkasan Riwayat &amp; Relasi Data</h3>

        <div class="grid grid-cols-2 gap-3 text-center sm:grid-cols-4">
            <div class="rounded-control border border-line-200 bg-canvas-50 p-4">
                <p class="text-2xl font-semibold text-navy-900">{{ $user->created_contents_count ?? 0 }}</p>
                <p class="mt-1 text-xs font-medium text-soft-500">Konten Dibuat</p>
            </div>

            <div class="rounded-control border border-line-200 bg-canvas-50 p-4">
                <p class="text-2xl font-semibold text-navy-900">{{ $user->content_files_count ?? 0 }}</p>
                <p class="mt-1 text-xs font-medium text-soft-500">File Diunggah</p>
            </div>

            <div class="rounded-control border border-line-200 bg-canvas-50 p-4">
                <p class="text-2xl font-semibold text-navy-900">{{ $user->activity_logs_count ?? 0 }}</p>
                <p class="mt-1 text-xs font-medium text-soft-500">Log Aktivitas</p>
            </div>

            <div class="rounded-control border border-line-200 bg-canvas-50 p-4">
                <p class="text-2xl font-semibold text-navy-900">{{ $user->schedules_count ?? 0 }}</p>
                <p class="mt-1 text-xs font-medium text-soft-500">Jadwal Dibuat</p>
            </div>
        </div>

        <div class="border-t border-canvas-100 pt-3">
            <p class="text-xs italic text-soft-500">
                * Catatan: Pengguna yang memiliki riwayat pada data konten, file, jadwal, atau aktivitas sistem dilindungi oleh integritas relasional audit trail.
            </p>
        </div>
    </div>

</div>
@endsection
