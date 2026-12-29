@extends('layouts.app')

@section('title', $title)
@section('page-title', 'Laporan')

@section('content')
<div class="space-y-5">
    <x-ui.page-header title="Laporan" />

    @if (session('report_warnings'))
        <div class="rounded-surface border border-warning-200 bg-warning-50 px-4 py-3 text-[12.5px] text-warning-700">
            <ul class="list-disc space-y-0.5 pl-4">
                @foreach ((array) session('report_warnings') as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Card 1: Filter & Tombol Unduh PDF --}}
    <section class="rounded-surface border border-line-200 bg-surface p-5 shadow-surface">
        <form method="GET" action="{{ route($reportTypes[$active]['route']) }}" class="space-y-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {{-- Pilihan Jenis Laporan --}}
                <div>
                    <label for="report-type-select" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Jenis Laporan</label>
                    <select
                        id="report-type-select"
                        onchange="if (this.value) window.location.href = this.value"
                        class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] font-medium text-navy-900 transition focus:border-primary-600 focus:bg-surface focus:outline-none focus:ring-1 focus:ring-primary-600/30"
                    >
                        @foreach ($reportTypes as $key => $meta)
                            <option value="{{ route($meta['route']) }}" @selected($active === $key)>
                                {{ $meta['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                @if ($active === 'contents')
                    <div>
                        <label for="filter-content-type" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Jenis Konten</label>
                        <select id="filter-content-type" name="content_type_id" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua jenis konten</option>
                            @foreach ($contentTypes as $type)
                                <option value="{{ $type->id }}" @selected(($filters['content_type_id'] ?? '') == $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-status" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Status</label>
                        <select id="filter-status" name="status" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua status</option>
                            @foreach (['DRAFT' => 'Draf', 'SUBMITTED' => 'Menunggu tinjauan', 'REVISION' => 'Perlu revisi', 'APPROVED' => 'Disetujui', 'PUBLISHED' => 'Terbit'] as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-search" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Pencarian</label>
                        <input id="filter-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari judul, caption, hashtag..." class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:bg-surface focus:outline-none" />
                    </div>
                @elseif ($active === 'activity-logs')
                    <div>
                        <label for="filter-activity" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Aktivitas</label>
                        <select id="filter-activity" name="activity" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua aktivitas</option>
                            @foreach ($activities as $act)
                                <option value="{{ $act }}" @selected(($filters['activity'] ?? '') === $act)>{{ $act }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-user" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Aktor</label>
                        <select id="filter-user" name="user_id" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua pengguna</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-date-from" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Tanggal Mulai</label>
                        <input id="filter-date-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none" />
                    </div>
                @elseif ($active === 'schedules')
                    <div>
                        <label for="filter-content-type" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Jenis Konten</label>
                        <select id="filter-content-type" name="content_type_id" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua jenis konten</option>
                            @foreach ($contentTypes as $type)
                                <option value="{{ $type->id }}" @selected(($filters['content_type_id'] ?? '') == $type->id)>{{ $type->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-status" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Status Konten</label>
                        <select id="filter-status" name="status" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua status</option>
                            @foreach (['DRAFT' => 'Draf', 'SUBMITTED' => 'Menunggu tinjauan', 'REVISION' => 'Perlu revisi', 'APPROVED' => 'Disetujui', 'PUBLISHED' => 'Terbit'] as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($active === 'publications')
                    <div>
                        <label for="filter-ig-account" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Akun Instagram</label>
                        <select id="filter-ig-account" name="instagram_account_id" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua akun Instagram</option>
                            @foreach ($instagramAccounts as $account)
                                <option value="{{ $account->id }}" @selected(($filters['instagram_account_id'] ?? '') == $account->id)>{{ '@'.ltrim((string) $account->username, '@') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-pub-status" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Status Publikasi</label>
                        <select id="filter-pub-status" name="status" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua status</option>
                            @foreach (['draft' => 'Draf', 'pending' => 'Menunggu', 'processing' => 'Mengirim', 'published' => 'Terbit', 'failed' => 'Gagal'] as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($active === 'performance')
                    <div>
                        <label for="filter-ig-account" class="mb-1.5 block text-[11.5px] font-medium text-soft-600">Akun Instagram</label>
                        <select id="filter-ig-account" name="instagram_account_id" class="h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:bg-surface focus:outline-none">
                            <option value="">Semua akun Instagram</option>
                            @foreach ($instagramAccounts as $account)
                                <option value="{{ $account->id }}" @selected(($filters['instagram_account_id'] ?? '') == $account->id)>{{ '@'.ltrim((string) $account->username, '@') }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="submit"
                        class="inline-flex h-9 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3.5 text-[12.5px] font-medium text-navy-900 transition hover:bg-canvas-100"
                    >
                        <x-heroicon-o-funnel class="size-4 text-soft-500" aria-hidden="true" />
                        <span>Terapkan Filter</span>
                    </button>

                    @if (array_filter($filters))
                        <a
                            href="{{ route($reportTypes[$active]['route']) }}"
                            class="inline-flex h-9 items-center rounded-control px-3 text-[12.5px] font-medium text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900"
                        >
                            Reset
                        </a>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($active === 'performance')
                        <button
                            type="submit"
                            form="refresh-performance-form"
                            class="inline-flex h-9 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3.5 text-[12.5px] font-medium text-navy-900 transition hover:bg-canvas-100"
                        >
                            <x-heroicon-o-arrow-path class="size-4 text-soft-500" aria-hidden="true" />
                            <span>Segarkan Metrik</span>
                        </button>
                    @endif

                    <a
                        href="{{ $downloadUrl }}"
                        class="inline-flex h-9 items-center gap-1.5 rounded-control bg-primary-700 px-4 text-[12.5px] font-medium text-primary-foreground shadow-xs transition hover:bg-primary-800"
                    >
                        <x-heroicon-o-arrow-down-tray class="size-4" aria-hidden="true" />
                        <span>Unduh PDF</span>
                    </a>
                </div>
            </div>
        </form>

        @if ($active === 'performance')
            <form id="refresh-performance-form" method="POST" action="{{ route('admin.reports.performance.refresh') }}" class="hidden">
                @csrf
            </form>
        @endif
    </section>

    {{-- Card 2: Box Pratinjau PDF --}}
    <section class="overflow-hidden rounded-surface border border-line-200 bg-surface shadow-surface">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-100 px-5 py-3.5">
            <div class="min-w-0">
                <h2 class="truncate text-[13.5px] font-bold uppercase tracking-wide text-navy-900">
                    {{ $title }}
                </h2>
                <p class="mt-0.5 text-[11.5px] text-soft-500">
                    Pratinjau PDF &middot; Total data: <strong class="font-semibold text-navy-900 tabular-nums">{{ number_format($totalRows, 0, ',', '.') }}</strong> baris
                </p>
            </div>

            <a
                href="{{ $previewUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100 hover:text-primary-700"
            >
                <x-heroicon-o-arrow-top-right-on-square class="size-3.5" aria-hidden="true" />
                <span>Buka di Tab Baru</span>
            </a>
        </div>

        <div class="bg-canvas-200/70">
            <iframe
                src="{{ $previewUrl }}"
                title="Pratinjau {{ $title }}"
                class="block h-[78vh] min-h-[640px] w-full border-0"
            ></iframe>
        </div>
    </section>
</div>
@endsection
