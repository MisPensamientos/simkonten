@extends('layouts.app')

@section('title', 'Publikasi Platform - ' . $content->title)
@section('page-title', 'Publikasi Platform')

@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-structural-500">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-structural-700">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.contents.index') }}" class="hover:text-structural-700">Manajemen Konten</a>
        <span>/</span>
        <a href="{{ route('admin.contents.show', $content) }}" class="hover:text-structural-700 truncate max-w-[150px]">{{ $content->title }}</a>
        <span>/</span>
        <span class="text-structural-800 font-medium">Publikasi Platform</span>
    </div>
@endsection

@section('content')
<div class="space-y-6 max-w-4xl">

    {{-- Flash Feedback --}}
    @if (session('success'))
        <div class="rounded-lg border border-success-200 bg-success-50 p-4 text-sm text-success-700">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <ul class="list-disc pl-5 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Header Konten --}}
    <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-xl font-bold text-structural-900">{{ $content->title }}</h2>
            <p class="mt-1 text-sm text-structural-500">
                Jenis: <span class="font-medium text-structural-700">{{ $content->contentType ? $content->contentType->name : '-' }}</span>
                • Status: <span class="font-semibold text-structural-700">{{ $content->status }}</span>
                • Terpublikasi di: <span class="font-semibold text-primary-700">{{ $publications->count() }} Platform</span>
            </p>
        </div>
        <a
            href="{{ route('admin.contents.show', $content) }}"
            class="inline-flex items-center rounded-lg border border-structural-300 px-4 py-2 text-xs font-medium text-structural-700 hover:bg-structural-50 transition"
        >
            ← Kembali ke Detail Konten
        </a>
    </div>

    {{-- Form Pencatatan / Eksekusi Publikasi --}}
    @if ($canPublish)
        @php
            $instagramPlatform = $availablePlatforms->first(fn($p) => strtolower($p->slug ?? $p->name) === 'instagram');
        @endphp

        @if ($instagramPlatform)
            <div class="rounded-xl border-2 border-primary-300 bg-primary-50/50 p-6 shadow-xs space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center rounded-md bg-primary-100 px-2.5 py-0.5 text-xs font-bold text-primary-800">
                                Rekomendasi Otomatis
                            </span>
                            <h3 class="text-base font-bold text-structural-900">Publikasikan Langsung ke Instagram via Composio</h3>
                        </div>
                        <p class="text-xs text-structural-600 mt-1">
                            Kirim materi konten dan berkas media terbaru secara langsung ke akun Instagram yang terhubung melalui integrasi Composio.
                        </p>
                    </div>
                    <form method="POST" action="{{ route('admin.contents.publications.publish', $content) }}">
                        @csrf
                        <input type="hidden" name="platform_id" value="{{ $instagramPlatform->id }}">
                        <button
                            type="submit"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary-700 px-5 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-primary-800 transition shrink-0"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" /></svg>
                            Publikasikan Sekarang ke Instagram
                        </button>
                    </form>
                </div>
            </div>
        @endif

        @if ($availablePlatforms->isNotEmpty())
            <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs space-y-4">
                <div class="border-b border-structural-200 pb-3">
                    <h3 class="text-base font-bold text-structural-900 flex items-center gap-2">
                        <span class="inline-flex h-2.5 w-2.5 rounded-full bg-primary-600"></span>
                        Catat Publikasi Manual ke Platform
                    </h3>
                    <p class="text-xs text-structural-500 mt-1">
                        Daftarkan tautan URL publikasi konten ke platform tujuan yang aktif. Status konten akan otomatis disinkronkan ke PUBLISHED.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('admin.contents.publications.store', $content) }}"
                    class="space-y-4"
                >
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="platform_id" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                Platform Publikasi <span class="text-danger-700">*</span>
                            </label>
                            <select
                                id="platform_id"
                                name="platform_id"
                                required
                                class="mt-1 block w-full rounded-lg border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                            >
                                <option value="">-- Pilih Platform Aktif --</option>
                                @foreach ($availablePlatforms as $plat)
                                    <option value="{{ $plat->id }}" {{ old('platform_id') == $plat->id ? 'selected' : '' }}>
                                        {{ $plat->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="published_at" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                Waktu Rilis Publikasi
                            </label>
                            <input
                                type="datetime-local"
                                id="published_at"
                                name="published_at"
                                value="{{ old('published_at', \App\Services\TimezoneService::formatForDateTimeLocal(now())) }}"
                                class="mt-1 block w-full rounded-lg border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                            >
                            <p class="mt-1 text-xs text-structural-500">Kosongkan jika ingin menggunakan waktu saat ini.</p>
                        </div>
                    </div>

                    <div>
                        <label for="publication_url" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                            URL Publikasi <span class="text-danger-700">*</span>
                        </label>
                        <input
                            type="url"
                            id="publication_url"
                            name="publication_url"
                            value="{{ old('publication_url') }}"
                            required
                            maxlength="255"
                            placeholder="https://instagram.com/p/... atau https://tiktok.com/@.../video/..."
                            class="mt-1 block w-full rounded-lg border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                        >
                    </div>

                    <div class="flex justify-end pt-2">
                        <button
                            type="submit"
                            class="inline-flex items-center rounded-lg bg-primary-700 px-5 py-2.5 text-xs font-semibold text-white shadow-xs hover:bg-primary-700 transition focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2"
                        >
                            Simpan Publikasi
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="rounded-xl border border-structural-200 bg-structural-50 p-6 text-center shadow-xs">
                <p class="text-sm font-medium text-structural-600">
                    Semua platform aktif telah dipublikasikan untuk konten ini.
                </p>
                <p class="text-xs text-structural-400 mt-1">
                    Tidak ada platform aktif lain yang tersedia untuk penambahan publikasi baru.
                </p>
            </div>
        @endif
    @else
        <div class="rounded-xl border border-warning-200 bg-warning-50 p-4 text-xs text-warning-700">
            <strong>Informasi Publikasi:</strong> Saat ini konten berstatus <strong>{{ $content->status }}</strong>. Publikasi hanya dapat dicatat untuk konten yang sedang dikerjakan atau sudah dipublikasikan.
        </div>
    @endif

    {{-- Daftar Publikasi Platform --}}
    <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs space-y-4">
        <div class="border-b border-structural-200 pb-3 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-structural-900">Riwayat Publikasi di Platform</h3>
                <p class="text-xs text-structural-500 mt-0.5">Daftar tautan publikasi konten ke seluruh platform media.</p>
            </div>
            <span class="rounded-full bg-primary-50 px-2.5 py-0.5 text-xs font-semibold text-primary-700 border border-primary-200">
                Total: {{ $publications->count() }}
            </span>
        </div>

        @forelse ($publications as $pub)
            <div class="rounded-lg border border-structural-200 bg-structural-50/50 p-4 hover:bg-structural-50 transition space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-md bg-primary-100 px-2.5 py-1 text-xs font-bold text-primary-700">
                            {{ $pub->platform ? $pub->platform->name : 'Platform Dihapus' }}
                        </span>

                        {{-- Status Badge --}}
                        @if ($pub->status === 'published')
                            <span class="inline-flex items-center rounded-md bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                                ✓ Terbit
                            </span>
                        @elseif ($pub->status === 'processing')
                            <span class="inline-flex items-center rounded-md bg-blue-100 px-2.5 py-0.5 text-xs font-semibold text-blue-800 animate-pulse">
                                ⟳ Sedang Mempublikasikan...
                            </span>
                        @elseif ($pub->status === 'pending')
                            <span class="inline-flex items-center rounded-md bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                ⏳ Menunggu Antrean
                            </span>
                        @elseif ($pub->status === 'failed')
                            <span class="inline-flex items-center rounded-md bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">
                                ✕ Gagal
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-md bg-structural-100 px-2.5 py-0.5 text-xs font-semibold text-structural-700">
                                Draf
                            </span>
                        @endif

                        @if ($pub->published_at)
                            <span class="text-xs text-structural-500">
                                Dirilis: {{ \App\Services\TimezoneService::formatHumanWita($pub->published_at) ?? '-' }}
                            </span>
                        @endif

                        @if ($pub->published_via === 'composio')
                            <span class="inline-flex items-center rounded bg-structural-100 px-1.5 py-0.5 text-[10px] font-medium text-structural-600">
                                via Composio
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        {{-- Aksi Publish/Retry via Composio untuk Instagram --}}
                        @if (($pub->status === 'draft' || $pub->status === 'failed') && strtolower($pub->platform?->slug ?? $pub->platform?->name ?? '') === 'instagram' && $canPublish)
                            <form method="POST" action="{{ route('admin.contents.publications.publish', $content) }}" class="inline">
                                @csrf
                                <input type="hidden" name="platform_id" value="{{ $pub->platform_id }}">
                                <button
                                    type="submit"
                                    class="inline-flex items-center rounded-md bg-primary-700 px-3 py-1.5 text-xs font-semibold text-white shadow-xs hover:bg-primary-800 transition"
                                >
                                    {{ $pub->status === 'failed' ? 'Coba Publikasikan Ulang' : 'Publikasikan ke Instagram' }}
                                </button>
                            </form>
                        @endif

                        @if ($pub->status === 'published')
                            <a
                                href="{{ route('admin.contents.publications.metrics.index', [$content, $pub]) }}"
                                class="inline-flex items-center gap-1 rounded-md border border-primary-200 bg-primary-50 px-2.5 py-1 text-xs font-semibold text-primary-700 hover:bg-primary-100 transition"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                </svg>
                                <span>Metrik Performa</span>
                            </a>
                        @endif

                        @if ($pub->publication_url)
                            <a
                                href="{{ $pub->publication_url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1 text-xs font-medium text-primary-700 hover:text-primary-800 hover:underline break-all"
                            >
                                <span>Buka Tautan Rilis</span>
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                </svg>
                            </a>
                        @endif
                    </div>
                </div>

                {{-- Tampilan Error jika Gagal --}}
                @if ($pub->status === 'failed' && $pub->last_error)
                    <div class="rounded-md border border-red-200 bg-red-50 p-2.5 text-xs text-red-800">
                        <p class="font-semibold flex items-center gap-1.5">
                            <svg class="h-4 w-4 shrink-0 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                            Terjadi kesalahan saat publikasi:
                        </p>
                        <p class="mt-1 font-mono text-[11px] text-red-700 break-all">{{ $pub->last_error }}</p>
                    </div>
                @endif

                @if ($pub->publication_url)
                    <div class="mt-1 text-xs text-structural-600 break-all font-mono bg-surface p-2 rounded border border-structural-200">
                        {{ $pub->publication_url }}
                    </div>
                @endif
            </div>
        @empty
            <div class="text-center py-8 text-structural-500">
                <svg class="mx-auto h-9 w-9 text-structural-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                </svg>
                <p class="mt-2 text-sm font-medium text-structural-700">Belum ada catatan publikasi.</p>
                <p class="text-xs text-structural-400 mt-0.5">Konten belum dipublikasikan ke platform media mana pun.</p>
            </div>
        @endforelse
    </div>

</div>
@endsection
