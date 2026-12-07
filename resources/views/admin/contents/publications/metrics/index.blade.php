@extends('layouts.app')

@section('title', 'Metrik Publikasi - ' . ($publication->platform->name ?? 'Platform'))
@section('page-title', 'Metrik Publikasi Platform')

@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-structural-500">
        <a href="{{ route('admin.dashboard') }}" class="hover:text-structural-700">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.contents.index') }}" class="hover:text-structural-700">Manajemen Konten</a>
        <span>/</span>
        <a href="{{ route('admin.contents.show', $content) }}" class="hover:text-structural-700 truncate max-w-[120px]">{{ $content->title }}</a>
        <span>/</span>
        <a href="{{ route('admin.contents.publications.index', $content) }}" class="hover:text-structural-700">Publikasi</a>
        <span>/</span>
        <span class="text-structural-800 font-medium">Metrik {{ $publication->platform->name ?? 'Platform' }}</span>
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

    {{-- Header Publikasi --}}
    <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-md bg-primary-100 px-2.5 py-1 text-xs font-bold text-primary-700">
                    {{ $publication->platform->name ?? 'Platform' }}
                </span>
                <span class="text-xs text-structural-500">
                    Dirilis: {{ \App\Services\TimezoneService::formatHumanWita($publication->published_at) ?? '-' }}
                </span>
            </div>
            <h2 class="text-xl font-bold text-structural-900 mt-2">{{ $content->title }}</h2>
            <p class="mt-1 text-xs text-structural-500 break-all font-mono">
                URL: <a href="{{ $publication->publication_url }}" target="_blank" rel="noopener noreferrer" class="text-primary-700 hover:underline">{{ $publication->publication_url }}</a>
            </p>
        </div>
        <a
            href="{{ route('admin.contents.publications.index', $content) }}"
            class="inline-flex items-center rounded-lg border border-structural-300 px-4 py-2 text-xs font-medium text-structural-700 hover:bg-structural-50 transition shrink-0"
        >
            ← Kembali ke Daftar Publikasi
        </a>
    </div>

    {{-- Kartu Metrik Terkini --}}
    <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs space-y-4">
        <div class="border-b border-structural-200 pb-3 flex items-center justify-between">
            <h3 class="text-base font-bold text-structural-900 flex items-center gap-2">
                <span class="inline-flex h-2.5 w-2.5 rounded-full bg-success-700"></span>
                Snapshot Metrik Terkini
            </h3>
            @if ($latestMetric)
                <span class="text-xs text-structural-500">
                    Dicatat pada: {{ \App\Services\TimezoneService::formatHumanWita($latestMetric->recorded_at) ?? '-' }}
                </span>
            @endif
        </div>

        @if ($latestMetric)
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-center">
                <div class="rounded-lg border border-primary-100 bg-primary-50/50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-primary-600">Views</p>
                    <p class="text-2xl font-bold text-structural-900 mt-1">{{ number_format($latestMetric->views ?? 0) }}</p>
                </div>
                <div class="rounded-lg border border-red-100 bg-red-50/50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-red-600">Likes</p>
                    <p class="text-2xl font-bold text-structural-900 mt-1">{{ number_format($latestMetric->likes ?? 0) }}</p>
                </div>
                <div class="rounded-lg border border-warning-100 bg-warning-50/50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-warning-700">Comments</p>
                    <p class="text-2xl font-bold text-structural-900 mt-1">{{ number_format($latestMetric->comments ?? 0) }}</p>
                </div>
                <div class="rounded-lg border border-success-100 bg-success-50/50 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-success-700">Shares</p>
                    <p class="text-2xl font-bold text-structural-900 mt-1">{{ number_format($latestMetric->shares ?? 0) }}</p>
                </div>
            </div>
        @else
            <div class="text-center py-6 text-structural-500">
                <p class="text-sm font-medium text-structural-700">Belum ada snapshot metrik yang dicatat.</p>
                <p class="text-xs text-structural-400 mt-0.5">Gunakan formulir di bawah untuk mencatat snapshot performa pertama.</p>
            </div>
        @endif
    </div>

    {{-- Form Pencatatan Snapshot Metrik Baru --}}
    @if ($canRecord)
        <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs space-y-4">
            <div class="border-b border-structural-200 pb-3">
                <h3 class="text-base font-bold text-structural-900 flex items-center gap-2">
                    <span class="inline-flex h-2.5 w-2.5 rounded-full bg-primary-600"></span>
                    Catat Snapshot Metrik Baru
                </h3>
                <p class="text-xs text-structural-500 mt-1">
                    Setiap entri akan disimpan sebagai catatan historis baru untuk memantau tren perkembangan performa publikasi.
                </p>
            </div>

            <form
                method="POST"
                action="{{ route('admin.contents.publications.metrics.store', [$content, $publication]) }}"
                class="space-y-4"
            >
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                    <div>
                        <label for="views" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Views</label>
                        <input
                            type="number"
                            id="views"
                            name="views"
                            min="0"
                            value="{{ old('views') }}"
                            placeholder="0"
                            class="mt-1 block w-full rounded-lg border border-structural-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                        >
                    </div>

                    <div>
                        <label for="likes" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Likes</label>
                        <input
                            type="number"
                            id="likes"
                            name="likes"
                            min="0"
                            value="{{ old('likes') }}"
                            placeholder="0"
                            class="mt-1 block w-full rounded-lg border border-structural-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                        >
                    </div>

                    <div>
                        <label for="comments" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Comments</label>
                        <input
                            type="number"
                            id="comments"
                            name="comments"
                            min="0"
                            value="{{ old('comments') }}"
                            placeholder="0"
                            class="mt-1 block w-full rounded-lg border border-structural-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                        >
                    </div>

                    <div>
                        <label for="shares" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Shares</label>
                        <input
                            type="number"
                            id="shares"
                            name="shares"
                            min="0"
                            value="{{ old('shares') }}"
                            placeholder="0"
                            class="mt-1 block w-full rounded-lg border border-structural-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                        >
                    </div>
                </div>

                <div>
                    <label for="recorded_at" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                        Waktu Pencatatan Snapshot
                    </label>
                    <input
                        type="datetime-local"
                        id="recorded_at"
                        name="recorded_at"
                        value="{{ old('recorded_at', \App\Services\TimezoneService::formatForDateTimeLocal(now())) }}"
                        class="mt-1 block w-full sm:w-1/2 rounded-lg border border-structural-300 px-3 py-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"
                    >
                    <p class="mt-1 text-xs text-structural-500">Kosongkan jika ingin menggunakan waktu saat ini.</p>
                </div>

                <div class="flex justify-end pt-2">
                    <button
                        type="submit"
                        class="inline-flex items-center rounded-lg bg-primary-700 px-5 py-2.5 text-xs font-semibold text-white shadow-xs hover:bg-primary-700 transition focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2"
                    >
                        Simpan Snapshot Metrik
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- Tabel Riwayat Snapshot Metrik (Historical) --}}
    <div class="rounded-xl border border-structural-200 bg-surface p-6 shadow-xs space-y-4">
        <div class="border-b border-structural-200 pb-3 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-structural-900">Riwayat Snapshot Metrik</h3>
                <p class="text-xs text-structural-500 mt-0.5">Catatan perkembangan historis performa publikasi (append-only).</p>
            </div>
            <span class="rounded-full bg-primary-50 px-2.5 py-0.5 text-xs font-semibold text-primary-700 border border-primary-200">
                Total Snapshot: {{ $metrics->count() }}
            </span>
        </div>

        @if ($metrics->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-structural-700">
                    <thead class="border-b border-structural-200 bg-structural-50 font-semibold uppercase text-structural-600">
                        <tr>
                            <th class="px-4 py-3">Waktu Snapshot</th>
                            <th class="px-4 py-3 text-right">Views</th>
                            <th class="px-4 py-3 text-right">Likes</th>
                            <th class="px-4 py-3 text-right">Comments</th>
                            <th class="px-4 py-3 text-right">Shares</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-structural-100 font-mono">
                        @foreach ($metrics as $metric)
                            <tr class="hover:bg-structural-50 transition">
                                <td class="px-4 py-3 font-sans text-structural-900 font-medium whitespace-nowrap">
                                    {{ \App\Services\TimezoneService::formatHumanWita($metric->recorded_at) ?? '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-primary-700">
                                    {{ $metric->views !== null ? number_format($metric->views) : '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-red-700">
                                    {{ $metric->likes !== null ? number_format($metric->likes) : '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-warning-700">
                                    {{ $metric->comments !== null ? number_format($metric->comments) : '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold text-success-700">
                                    {{ $metric->shares !== null ? number_format($metric->shares) : '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-center py-6 text-sm text-structural-500 italic">
                Belum ada data riwayat metrik yang tersimpan.
            </p>
        @endif
    </div>

</div>
@endsection
