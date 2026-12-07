@extends('layouts.app')

@section('title', 'Tambah Pengguna')
@section('page-title', 'Tambah Pengguna')

@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-soft-500">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-primary-700">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.users.index') }}" class="hover:text-primary-700">Manajemen Pengguna</a>
        <span>/</span>
        <span class="font-medium text-navy-900">Tambah Pengguna</span>
    </div>
@endsection

@section('content')
<div class="mx-auto max-w-2xl space-y-5">

    {{-- Form Header --}}
    <section class="flex items-start justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-soft-500">Administrasi Akun</p>
            <h2 class="mt-1 text-2xl font-semibold tracking-tight text-navy-900 sm:text-3xl">Form Tambah Pengguna</h2>
            <p class="mt-1 text-sm text-soft-500">Daftarkan akun administrator baru untuk sistem SIMKONTEN.</p>
        </div>
        <a
            href="{{ route('admin.users.index') }}"
            class="inline-flex shrink-0 items-center rounded-control border border-line-200 bg-surface px-3.5 py-2 text-xs font-medium text-navy-900 transition hover:bg-canvas-100"
        >
            ← Kembali
        </a>
    </section>

    <div class="rounded-card bg-surface p-6 shadow-surface sm:p-8">
        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-5">
            @csrf

            {{-- Nama Lengkap --}}
            <div>
                <label for="name" class="block text-sm font-medium text-navy-900">
                    Nama Lengkap <span class="text-danger-700">*</span>
                </label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    value="{{ old('name') }}"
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
                    value="{{ old('email') }}"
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

            {{-- Password Grid --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <label for="password" class="block text-sm font-medium text-navy-900">
                        Password <span class="text-danger-700">*</span>
                    </label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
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
                        Konfirmasi Password <span class="text-danger-700">*</span>
                    </label>
                    <input
                        type="password"
                        id="password_confirmation"
                        name="password_confirmation"
                        required
                        placeholder="Ulangi password"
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
                <label class="relative flex cursor-pointer items-center gap-3">
                    <input
                        type="checkbox"
                        name="is_active"
                        value="1"
                        {{ old('is_active', '1') === '1' ? 'checked' : '' }}
                        class="h-4 w-4 rounded border-line-200 text-primary-700 focus:ring-primary-600/50"
                    >
                    <span class="text-sm font-medium text-navy-900">Status Akun Aktif</span>
                </label>
                <p class="ml-7 mt-1 text-xs text-soft-500">Pengguna aktif dapat masuk dan mengelola konten di sistem.</p>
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
                    Simpan Pengguna
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
