@extends('layouts.app')

@section('title', 'Manajemen Pengguna')
@section('page-title', 'Pengguna')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Pengguna</span>
@endsection

@section('content')
<div class="space-y-5">
    <x-ui.page-header
        title="Pengguna"
        description="Tinjau persetujuan aktivasi pendaftar baru serta kelola hak akses pengguna SIMKONTEN."
    />

    <section aria-label="Ringkasan pengguna" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Total pengguna</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($totalUsers) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Semua akun</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Admin</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($totalAdmin) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Peran aktif</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Aktif</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-success-700 tabular-nums">{{ number_format($activeUsers) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Dapat masuk</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Menunggu / Nonaktif</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight {{ $inactiveUsers > 0 ? 'text-warning-700' : 'text-navy-900' }} tabular-nums">{{ number_format($inactiveUsers) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Perlu persetujuan</p>
        </div>
    </section>

    <section class="rounded-surface border border-line-100 bg-surface p-5 space-y-4">
        <div>
            <h2 class="text-[14px] font-semibold text-navy-900">Undang Admin Baru via Email</h2>
            <p class="mt-0.5 text-[12px] text-soft-500">
                Kirim tautan undangan bertanda tangan sekali pakai (berlaku 24 jam) ke email calon administrator untuk membuat nama dan kata sandinya sendiri.
            </p>
        </div>

        <form method="POST" action="{{ route('admin.users.invitations.store') }}" class="flex flex-col gap-2 sm:flex-row sm:items-start">
            @csrf
            <div class="min-w-0 flex-1">
                <label for="invite-admin-email" class="sr-only">Email calon admin</label>
                <input
                    id="invite-admin-email"
                    name="email"
                    type="email"
                    value="{{ old('email') }}"
                    required
                    placeholder="nama@instansi.go.id atau email Gmail aktif"
                    class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
                />
                @error('email')
                    <p class="mt-1 text-[12px] text-danger-700">{{ $message }}</p>
                @enderror
            </div>
            <button
                type="submit"
                class="inline-flex h-9 shrink-0 items-center justify-center rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800"
            >
                Kirim Undangan Admin
            </button>
        </form>

        @if ($pendingInvitations->isNotEmpty())
            <div class="border-t border-line-100 pt-3">
                <p class="mb-2 text-[12px] font-medium text-soft-500">Undangan aktif menunggu aktivasi ({{ $pendingInvitations->count() }})</p>
                <div class="divide-y divide-line-100 rounded-control border border-line-100">
                    @foreach ($pendingInvitations as $invite)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-[12px]">
                            <div class="min-w-0">
                                <span class="font-medium text-navy-900">{{ $invite->email }}</span>
                                <span class="text-soft-500">
                                    &middot; Berlaku hingga {{ \App\Services\TimezoneService::formatHumanWita($invite->expires_at, 'd M Y, H:i') }} WITA
                                </span>
                            </div>
                            <form method="POST" action="{{ route('admin.users.invitations.destroy', $invite) }}" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-control border border-line-200 px-2.5 py-1 text-[11px] font-medium text-danger-700 transition hover:bg-danger-50">
                                    Batalkan
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-soft-400">
                <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" /></svg>
            </span>
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Cari username, nama, atau email" class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 pl-9 pr-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30" />
        </div>
        <select name="is_active" class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30 sm:w-44">
            <option value="">Semua status</option>
            <option value="1" @selected(request('is_active') === '1')>Aktif</option>
            <option value="0" @selected(request('is_active') === '0')>Nonaktif</option>
        </select>
        <div class="flex shrink-0 gap-2">
            <button type="submit" class="inline-flex h-9 items-center rounded-control border border-line-200 px-3 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">Cari</button>
            @if (request()->hasAny(['search', 'is_active']))
                <a href="{{ route('admin.users.index') }}" class="inline-flex h-9 items-center rounded-control px-2.5 text-[12px] font-medium text-soft-500 transition hover:text-navy-900">Reset</a>
            @endif
        </div>
    </form>

    <x-ui.table class="hidden md:block">
        <x-slot:head>
            <tr>
                <th scope="col">Nama</th>
                <th scope="col">Email</th>
                <th scope="col">Peran</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($users as $userItem)
            <tr class="transition hover:bg-canvas-100/50">
                <td>
                    <div class="flex items-center gap-2.5">
                        <x-ui.avatar :initials="strtoupper(substr($userItem->name, 0, 1))" size="sm" />
                        <div class="min-w-0">
                            <a href="{{ route('admin.users.show', $userItem) }}" class="text-[13px] font-medium text-navy-900 hover:text-primary-700">{{ $userItem->name }}</a>
                            @if ($userItem->id === auth()->id())
                                <x-ui.badge tone="primary" class="ml-1.5">Anda</x-ui.badge>
                            @endif
                            @if ($userItem->username)
                                <p class="text-[11px] text-soft-500">{{ '@' . $userItem->username }}</p>
                            @endif
                        </div>
                    </div>
                </td>
                <td class="whitespace-nowrap text-[12px] text-soft-500">{{ $userItem->email }}</td>
                <td class="whitespace-nowrap"><x-ui.badge tone="neutral">{{ ucfirst($userItem->role) }}</x-ui.badge></td>
                <td class="whitespace-nowrap">
                    <x-ui.badge :tone="$userItem->is_active ? 'success' : 'warning'">{{ $userItem->is_active ? 'Aktif' : 'Menunggu / Nonaktif' }}</x-ui.badge>
                </td>
                <td class="whitespace-nowrap text-right">
                    <div class="inline-flex items-center justify-end gap-1">
                        @if (! $userItem->is_active)
                            <form method="POST" action="{{ route('admin.users.approve', $userItem) }}" class="inline">
                                @csrf
                                <button type="submit" class="rounded-control bg-primary-700 px-2.5 py-1 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                    Setujui &amp; aktifkan
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('admin.users.show', $userItem) }}" class="rounded-control px-2 py-1 text-[12px] font-medium text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900">Detail</a>
                        <a href="{{ route('admin.users.edit', $userItem) }}" class="rounded-control px-2 py-1 text-[12px] font-medium text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900">Edit</a>
                        @if ($userItem->id !== auth()->id())
                            <form method="POST" action="{{ route('admin.users.destroy', $userItem) }}" onsubmit="return confirm('Hapus pengguna ini?');" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="rounded-control px-2 py-1 text-[12px] font-medium text-danger-700 transition hover:bg-danger-50">Hapus</button>
                            </form>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="py-10 text-center text-[12px] text-soft-500">Tidak ada pengguna ditemukan.</td></tr>
        @endforelse
    </x-ui.table>

    <div class="space-y-2 md:hidden">
        @forelse ($users as $userItem)
            <div class="rounded-surface border border-line-100 bg-surface p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <a href="{{ route('admin.users.show', $userItem) }}" class="block truncate text-[13px] font-medium text-navy-900">{{ $userItem->name }}</a>
                        <p class="mt-0.5 truncate text-[11px] text-soft-400">{{ $userItem->email }}</p>
                    </div>
                    <x-ui.badge :tone="$userItem->is_active ? 'success' : 'warning'">{{ $userItem->is_active ? 'Aktif' : 'Menunggu / Nonaktif' }}</x-ui.badge>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-3 text-[12px]">
                    @if (! $userItem->is_active)
                        <form method="POST" action="{{ route('admin.users.approve', $userItem) }}">
                            @csrf
                            <button type="submit" class="rounded-control bg-primary-700 px-2.5 py-1 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                Setujui &amp; aktifkan
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('admin.users.edit', $userItem) }}" class="font-medium text-primary-700">Edit</a>
                    @if ($userItem->id !== auth()->id())
                        <form method="POST" action="{{ route('admin.users.destroy', $userItem) }}" onsubmit="return confirm('Hapus pengguna ini?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-danger-700">Hapus</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <x-ui.empty-state title="Tidak ada pengguna" description="Coba ubah kata kunci atau filter." />
        @endforelse
    </div>

    @if ($users->hasPages())
        <x-ui.pagination :paginator="$users" />
    @endif
</div>
@endsection
