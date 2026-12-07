@extends('layouts.app')

@section('title', 'Edit Pengguna')
@section('page-title', 'Edit Pengguna')

@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-soft-500">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-primary-700">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.users.index') }}" class="hover:text-primary-700">Manajemen Pengguna</a>
        <span>/</span>
        <span class="font-medium text-navy-900">Edit Pengguna</span>
    </div>
@endsection

@section('content')
<div class="mx-auto max-w-2xl space-y-5">

    {{-- Form Header --}}
    <section class="flex items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-soft-500">Administrasi Akun</p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-navy-900 sm:text-3xl">Form Edit Pengguna</h2>
            <p class="mt-1 text-sm text-soft-500">Perbarui profil dan status hak akses untuk {{ $user->name }}.</p>
        </div>
        <a
            href="{{ route('admin.users.index') }}"
            class="inline-flex shrink-0 items-center rounded-control border border-line-200 bg-surface px-3.5 py-2 text-xs font-medium text-navy-900 transition hover:bg-canvas-100"
        >
            ← Kembali
        </a>
    </section>

    <div class="rounded-card bg-surface p-6 shadow-surface sm:p-8">
        <form method="POST" action="{{ route('admin.users.update', $user) }}" class="space-y-5">
            @csrf
            @method('PUT')

            {{-- Nama Lengkap --}}
            <div>
                <label for="name" class="block text-sm font-medium text-navy-900">
                    Nama Lengkap <span class="text-danger-700">*</span>
                </label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    value="{{ old('name', $user->name) }}"
                    required
                    autofocus
                    placeholder="Contoh: Ahmad Fadilah"
                    @class([
                        'mt-2 block w-full rounded-field border px-4 py-2.5 text-sm text-navy-900 placeholder:text-soft-500 focus:outline-none focus:ring-1',
                        'border-danger-700 focus:border-danger-700 focus:ring-danger-700' => $errors->has('name'),
                        'border-line-200 focus:border-primary-600 focus:ring-primary-600/30' => ! $errors->has('name'),
                    ])
                >
                @error('name')
                    <p class="mt-1.5 text-xs font-medium text-danger-700">{{ $message }}</p>
                @enderror
            </div>

            {{-- Email --}}
            <div>
                <label for="email" class="block text-sm font-medium text-navy-900">
                    Alamat Email <span class="text-danger-700">*</span>
                </label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="{{ old('email', $user->email) }}"
                    required
                    placeholder="nama@instansi.go.id"
                    @class([
                        'mt-2 block w-full rounded-field border px-4 py-2.5 text-sm text-navy-900 placeholder:text-soft-500 focus:outline-none focus:ring-1',
                        'border-danger-700 focus:border-danger-700 focus:ring-danger-700' => $errors->has('email'),
                        'border-line-200 focus:border-primary-600 focus:ring-primary-600/30' => ! $errors->has('email'),
                    ])
                >
                @error('email')
                    <p class="mt-1.5 text-xs font-medium text-danger-700">{{ $message }}</p>
                @enderror
            </div>

            {{-- Password Notice --}}
            <div class="rounded-field border border-warning-200 bg-warning-50 p-3 text-xs text-warning-700">
                Kosongkan field password dan konfirmasi password jika tidak ingin mengubah password akun.
            </div>

            {{-- Password Grid --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="password" class="block text-sm font-medium text-navy-900">
                        Password Baru
                    </label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Minimal 8 karakter"
                        @class([
                            'mt-2 block w-full rounded-field border px-4 py-2.5 text-sm text-navy-900 placeholder:text-soft-500 focus:outline-none focus:ring-1',
                            'border-danger-700 focus:border-danger-700 focus:ring-danger-700' => $errors->has('password'),
                            'border-line-200 focus:border-primary-600 focus:ring-primary-600/30' => ! $errors->has('password'),
                        ])
                    >
                    @error('password')
                        <p class="mt-1.5 text-xs font-medium text-danger-700">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-medium text-navy-900">
                        Konfirmasi Password Baru
                    </label>
                    <input
                        type="password"
                        id="password_confirmation"
                        name="password_confirmation"
                        placeholder="Ulangi password baru"
                        class="mt-2 block w-full rounded-field border border-line-200 px-4 py-2.5 text-sm text-navy-900 placeholder:text-soft-500 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
                    >
                </div>
            </div>

            {{-- Role --}}
            <div>
                <label class="block text-sm font-medium text-navy-900">
                    Peran Sistem
                </label>
                <select name="role" class="mt-2 block w-full rounded-field border border-line-200 px-4 py-2.5 text-sm text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30">
                    <option value="user" {{ old('role', $user->role ?? 'user') === 'user' ? 'selected' : '' }}>User pengunggah</option>
                    <option value="admin" {{ old('role', $user->role ?? 'user') === 'admin' ? 'selected' : '' }}>Admin peninjau</option>
                </select>
            </div>

            {{-- Status Aktif --}}
            <div class="pt-2">
                @if ((int) auth()->id() === (int) $user->id)
                    <input type="hidden" name="is_active" value="1">
                    <label class="relative flex items-center gap-3">
                        <input
                            type="checkbox"
                            checked
                            disabled
                            class="h-4 w-4 cursor-not-allowed rounded border-line-200 text-muted-400"
                        >
                        <span class="text-sm font-medium text-navy-900">Status Aktif (Akun Anda Sendiri)</span>
                    </label>
                    <p class="ml-7 mt-1 text-xs text-soft-500">Anda tidak dapat menonaktifkan akun yang sedang aktif digunakan.</p>
                @else
                    <label class="relative flex cursor-pointer items-center gap-3">
                        <input
                            type="checkbox"
                            name="is_active"
                            value="1"
                            {{ old('is_active', $user->is_active ? '1' : '0') === '1' ? 'checked' : '' }}
                            class="h-4 w-4 rounded border-line-200 text-primary-700 focus:ring-primary-600/50"
                        >
                        <span class="text-sm font-medium text-navy-900">Status Akun Aktif</span>
                    </label>
                    <p class="ml-7 mt-1 text-xs text-soft-500">Pengguna nonaktif tidak dapat masuk ke sistem.</p>
                @endif
                @error('is_active')
                    <p class="mt-1 text-xs text-danger-700">{{ $message }}</p>
                @enderror
            </div>

            {{-- Form Actions --}}
            <div class="flex items-center justify-end gap-3 border-t border-line-200 pt-5">
                <a
                    href="{{ route('admin.users.index') }}"
                    class="inline-flex items-center justify-center rounded-control border border-line-200 bg-surface px-5 py-2.5 text-sm font-medium text-navy-900 transition hover:bg-canvas-100"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    class="inline-flex items-center justify-center rounded-control bg-primary-700 px-6 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2"
                >
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
