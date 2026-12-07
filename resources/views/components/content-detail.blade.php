@props(['content', 'availablePlatforms' => collect(), 'instagramAccounts' => collect(), 'isAdmin' => true])

@php
    $prefix = 'admin';
    $creator = $content->creator;
    $orderedFiles = $content->files->sortByDesc('version')->values();
    $latestFile = $orderedFiles->first();
    $canPublish = $isAdmin && ($content->status === 'APPROVED' || $content->status === 'PUBLISHED');
    $isCreator = $content->created_by === auth()->id();
    $canEdit = auth()->user()->can('update', $content);
    $canSubmit = $isCreator && $content->isEditable();
@endphp

<div class="space-y-5">

    {{-- Flash Notifications --}}
    @if (session('success')) <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert> @endif
    @if (session('error')) <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert> @endif
    @if ($errors->any()) <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert> @endif

    {{-- 1. Header Section: Title, Status, Primary Actions --}}
    <section class="border-b border-line-100 pb-5 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2.5">
                <x-status-badge :status="$content->status" />
                <x-ui.badge tone="neutral">{{ $content->contentType?->name ?? 'Tanpa jenis' }}</x-ui.badge>
                @if ($content->scheduled_at)
                    <x-ui.badge tone="primary">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) }}</x-ui.badge>
                @endif
            </div>

            <h1 class="mt-3 text-[26px] font-semibold leading-tight tracking-tight text-navy-900">
                {{ $content->title }}
            </h1>

            <p class="mt-1.5 text-[11px] text-soft-400">
                Dibuat {{ \App\Services\TimezoneService::formatHumanWita($content->created_at) ?? '-' }} oleh <span class="text-soft-500">{{ $creator?->name ?? 'Admin' }}</span>
                · Diperbarui {{ $content->updated_at ? $content->updated_at->locale('id')->diffForHumans() : '-' }}
            </p>
        </div>

        {{-- Action Buttons (Header hanya untuk navigasi & edit; semua aksi status/jadwal/publikasi terpusat di Action Dock) --}}
        <div class="flex flex-wrap items-center gap-2 shrink-0 lg:justify-end">
            @if ($canEdit)
                <a href="{{ route($prefix . '.contents.edit', $content) }}" class="inline-flex items-center justify-center rounded-control border border-line-200 bg-surface min-h-9 px-3 text-[13px] font-medium text-navy-900 hover:bg-canvas-100 transition">Edit</a>
            @endif

            <a
                href="{{ route($prefix . '.contents.index') }}"
                class="inline-flex items-center justify-center rounded-control px-3 py-2 text-[13px] font-medium text-soft-500 hover:bg-canvas-100 hover:text-navy-900 transition"
            >
                Kembali
            </a>
        </div>
    </section>

    @if ($content->status === 'REVISION' && $content->review_note)
        <div class="rounded-control border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-700">
            <strong class="font-medium">Catatan revisi:</strong> {{ $content->review_note }}
        </div>
    @endif

    {{-- Main Split 2-Column Layout: Sticky Media Stage (Left) + Operational Panels (Right) --}}
    <div class="grid gap-6 lg:grid-cols-12 items-start">

        {{-- Left Column (5 cols): Sticky Media Preview Stage --}}
        <div class="lg:col-span-5 lg:sticky lg:top-6 space-y-4">
            <x-content-media-stage :content="$content" :files="$orderedFiles" :can-upload="$canEdit" />

            {{-- Ringkasan Status & Jadwal Ringkas --}}
            <div class="rounded-surface border border-line-100 bg-surface p-4 space-y-3">
                <div class="flex items-center justify-between border-b border-line-100 pb-2.5">
                    <p class="text-[12px] font-semibold text-navy-900">Ringkasan &amp; jadwal</p>
                </div>

                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <span class="text-soft-400">Jenis konten</span>
                        <p class="mt-0.5 font-medium text-navy-900">{{ $content->contentType?->name ?? 'Belum ditentukan' }}</p>
                    </div>
                    <div>
                        <span class="text-soft-400">Pembuat</span>
                        <p class="mt-0.5 font-medium text-navy-900">{{ $creator?->name ?? 'Admin' }}</p>
                    </div>
                </div>

                @if ($content->scheduled_at)
                    <div class="rounded-control bg-primary-50/70 p-3">
                        <p class="text-[13px] font-semibold text-primary-800">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) }}</p>
                        <p class="mt-0.5 text-[11px] text-primary-700">
                            @if ($content->scheduled_at->isPast())
                                <span class="font-semibold text-danger-700">Melewati jadwal tayang</span>
                            @else
                                {{ $content->scheduled_at->diffForHumans() }}
                            @endif
                        </p>
                    </div>
                @else
                    <p class="text-xs text-soft-500">Belum ditentukan jadwal tayang.</p>
                @endif

                @if ($content->schedules->isNotEmpty())
                    <details class="group rounded-control border border-line-200 bg-canvas-100/60 p-3">
                        <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-semibold text-navy-900 hover:text-primary-700">
                            <span>Riwayat jadwal ({{ $content->schedules->count() }})</span>
                            <span class="text-primary-700 group-open:hidden">Tampilkan</span>
                            <span class="hidden text-primary-700 group-open:inline">Sembunyikan</span>
                        </summary>
                        <div class="mt-3 space-y-2 border-t border-line-200 pt-2.5">
                            @foreach ($content->schedules->sortByDesc('created_at') as $schItem)
                                <div class="rounded-control border border-line-100 bg-surface p-2.5 text-xs space-y-1">
                                    <p class="font-medium text-navy-900">
                                        {{ $schItem->old_scheduled_at ? \App\Services\TimezoneService::formatHumanWita($schItem->old_scheduled_at) : 'Awal' }}
                                        ke {{ $schItem->new_scheduled_at ? \App\Services\TimezoneService::formatHumanWita($schItem->new_scheduled_at) : '-' }}
                                    </p>
                                    @if ($schItem->reason)
                                        <p class="text-soft-500">{{ $schItem->reason }}</p>
                                    @endif
                                    <p class="text-[10px] text-soft-400">
                                        {{ \App\Services\TimezoneService::formatHumanWita($schItem->created_at) ?? '-' }} · {{ $schItem->creator?->name ?? 'Admin' }}
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
        </div>

        {{-- Right Column (7 cols): Progress Stepper, 1-Click Action Dock, Konsep, Publikasi & Metrik, Riwayat Berkas --}}
        <div class="lg:col-span-7 space-y-5">

            {{-- Stepper Progres Alur Konten --}}
            @php
                $steps = [
                    ['key' => 'DRAFT', 'label' => 'Draf'],
                    ['key' => 'SUBMITTED', 'label' => 'Tinjauan'],
                    ['key' => 'APPROVED', 'label' => 'Siap Tayang'],
                    ['key' => 'PUBLISHED', 'label' => 'Terbit'],
                ];
                $stepOrder = ['DRAFT' => 0, 'REVISION' => 0, 'SUBMITTED' => 1, 'APPROVED' => 2, 'PUBLISHED' => 3];
                $currentStepIndex = $stepOrder[$content->status] ?? 0;
                $instagramPlatform = $availablePlatforms->first();
            @endphp
            <div class="rounded-surface border border-line-100 bg-surface p-4">
                <ol class="grid grid-cols-4 gap-2">
                    @foreach ($steps as $idx => $step)
                        @php
                            $done = $idx < $currentStepIndex;
                            $active = $idx === $currentStepIndex;
                        @endphp
                        <li class="flex items-center gap-2">
                            <span @class([
                                'flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold tabular-nums',
                                'bg-success-600 text-primary-foreground' => $done,
                                'bg-primary-700 text-primary-foreground' => $active,
                                'border border-line-200 bg-canvas-100 text-soft-500' => ! $done && ! $active,
                            ])>
                                @if ($done)
                                    <x-heroicon-s-check class="size-3.5" aria-hidden="true" />
                                @else
                                    {{ $idx + 1 }}
                                @endif
                            </span>
                            <span @class([
                                'truncate text-[12px] font-medium',
                                'text-navy-900' => $done || $active,
                                'text-soft-400' => ! $done && ! $active,
                            ])>{{ $step['label'] }}</span>
                        </li>
                    @endforeach
                </ol>

                {{-- Contextual 1-Click Action Dock (Satu-satunya pusat aksi status, jadwal, & publikasi) --}}
                @if ($canSubmit)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                        <p class="text-[13px] text-soft-600">Materi siap diperiksa admin? Kirim untuk masuk ke meja tinjauan.</p>
                        <form method="POST" action="{{ route('admin.contents.submit', $content) }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-9 items-center gap-1.5 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                                Kirim tinjauan
                            </button>
                        </form>
                    </div>
                @elseif ($isAdmin && $content->status === 'SUBMITTED')
                    <div class="mt-4 flex flex-col gap-3 border-t border-line-100 pt-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-[13px] font-medium text-navy-900">Konten ini menunggu keputusan tinjauan Anda.</p>
                            <form method="POST" action="{{ route('admin.review.approve', $content) }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-9 items-center gap-1.5 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                    <x-heroicon-o-check class="size-4" aria-hidden="true" />
                                    Setujui &amp; siap tayang
                                </button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('admin.review.revision', $content) }}" class="flex flex-col gap-2 sm:flex-row">
                            @csrf
                            <input
                                type="text"
                                name="review_note"
                                required
                                placeholder="Tulis catatan revisi bila perlu perbaikan..."
                                class="h-9 flex-1 rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none"
                            />
                            <button type="submit" class="inline-flex h-9 shrink-0 items-center justify-center rounded-control border border-danger-200 bg-danger-50 px-3.5 text-[12px] font-medium text-danger-700 transition hover:bg-danger-100">
                                Minta revisi
                            </button>
                        </form>
                    </div>
                @elseif ($canPublish && $content->status === 'APPROVED' && $instagramPlatform)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                        <p class="text-[13px] text-soft-600">Konten siap tayang ke Instagram. Terbitkan langsung atau atur jadwal auto-publish.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" onclick="document.getElementById('schedule-modal').showModal()" class="inline-flex min-h-9 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                                <x-heroicon-o-calendar class="size-4 text-soft-500" aria-hidden="true" />
                                {{ $content->scheduled_at ? 'Ubah jadwal' : 'Jadwalkan' }}
                            </button>
                            <form method="POST" action="{{ route('admin.contents.publications.publish', $content) }}">
                                @csrf
                                <input type="hidden" name="platform_id" value="{{ $instagramPlatform->id }}">
                                <button type="submit" class="inline-flex min-h-9 items-center gap-1.5 rounded-control bg-primary-700 px-4 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                    <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                                    Publikasikan ke Instagram
                                </button>
                            </form>
                            <button type="button" onclick="document.getElementById('publish-modal').showModal()" class="inline-flex min-h-9 items-center px-2 text-[12px] font-medium text-soft-500 transition hover:text-navy-900">
                                Catat manual
                            </button>
                        </div>
                    </div>
                @elseif ($isAdmin && in_array($content->status, ['DRAFT', 'REVISION'], true))
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                        <p class="text-[13px] text-soft-600">Konten masih dikerjakan kreator. Anda tetap dapat mengatur rencana jadwal tayang.</p>
                        <button type="button" onclick="document.getElementById('schedule-modal').showModal()" class="inline-flex min-h-9 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                            <x-heroicon-o-calendar class="size-4 text-soft-500" aria-hidden="true" />
                            {{ $content->scheduled_at ? 'Ubah jadwal' : 'Atur jadwal' }}
                        </button>
                    </div>
                @endif
            </div>

            {{-- 2. Konsep & Deskripsi --}}
            <div class="rounded-surface border border-line-100 bg-surface p-5 space-y-3">
                <div class="flex items-center justify-between border-b border-line-100 pb-3">
                    <h2 class="text-[13px] font-semibold text-navy-900">Konsep materi</h2>
                    <span class="text-xs text-soft-500">Ringkasan konsep</span>
                </div>
                <div class="text-sm text-navy-800 leading-relaxed whitespace-pre-line">
                    {{ $content->description ?: 'Tidak ada catatan deskripsi atau konsep untuk materi ini.' }}
                </div>
                @if ($content->caption)
                    <div class="border-t border-line-100 pt-3">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.1em] text-soft-400">Caption</p>
                        <p class="mt-1 text-sm text-navy-800 leading-relaxed whitespace-pre-line">{{ $content->caption }}</p>
                    </div>
                @endif
                @if ($content->hashtagList() !== [])
                    <div class="border-t border-line-100 pt-3">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.1em] text-soft-400">Hashtag</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($content->hashtagList() as $tag)
                                <x-ui.badge tone="neutral">{{ $tag }}</x-ui.badge>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- 3. Publikasi Platform & Metrik --}}
            <div class="rounded-surface border border-line-100 bg-surface p-5 space-y-6">
                <div class="flex items-center justify-between border-b border-line-100 pb-3">
                    <div>
                        <h2 class="text-[14px] font-semibold text-navy-900">Publikasi &amp; metrik</h2>
                        <p class="text-xs text-soft-500 mt-0.5">Pantau status publikasi dan snapshot performa rilis Instagram</p>
                    </div>
                </div>

                @forelse ($content->publications as $pubIndex => $publication)
                    @php
                        $latestSnapshot = $publication->latestMetric ?? $publication->metrics->sortByDesc('recorded_at')->first();
                        $modalId = 'metric-modal-' . $publication->id;
                    @endphp

                    <div class="rounded-control border border-line-200 bg-canvas-100/50 p-5 space-y-4">
                        {{-- Publication Header --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-line-200 pb-3">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <x-ui.badge tone="primary">{{ $publication->platform?->name ?? 'Platform' }}</x-ui.badge>

                                {{-- Status Badge (tokenized) --}}
                                @if ($publication->status === 'published')
                                    <x-ui.badge tone="success">Terbit</x-ui.badge>
                                @elseif ($publication->status === 'processing')
                                    <x-ui.badge tone="primary">Sedang mempublikasikan</x-ui.badge>
                                @elseif ($publication->status === 'pending')
                                    <x-ui.badge tone="warning">Menunggu antrean</x-ui.badge>
                                @elseif ($publication->status === 'failed')
                                    <x-ui.badge tone="danger">Gagal</x-ui.badge>
                                @else
                                    <x-ui.badge tone="neutral">Draf</x-ui.badge>
                                @endif

                                @if ($publication->published_at)
                                    <span class="text-xs text-structural-500">
                                        Rilis: <strong class="text-structural-700">{{ \App\Services\TimezoneService::formatHumanWita($publication->published_at) }}</strong>
                                    </span>
                                @endif

                                @if ($publication->published_via === 'composio')
                                    <span class="inline-flex items-center rounded bg-structural-100 px-1.5 py-0.5 text-[10px] font-medium text-structural-600" title="Diterbitkan otomatis via Composio">
                                        via Composio
                                    </span>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                @if ($publication->publication_url)
                                    <a
                                        href="{{ $publication->publication_url }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-800 hover:underline"
                                    >
                                        Buka URL Publikasi ↗
                                    </a>
                                @endif

                                {{-- Aksi Retry khusus bila publikasi gagal --}}
                                @if ($publication->status === 'failed' && strtolower($publication->platform?->slug ?? $publication->platform?->name ?? '') === 'instagram' && $canPublish)
                                    <form method="POST" action="{{ route('admin.contents.publications.publish', $content) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="platform_id" value="{{ $publication->platform_id }}">
                                        <button
                                            type="submit"
                                            class="inline-flex items-center rounded-control bg-primary-700 px-3 py-1.5 text-xs font-semibold text-primary-foreground shadow-surface hover:bg-primary-800 transition"
                                        >
                                            Coba Publikasikan Ulang
                                        </button>
                                    </form>
                                @endif

                                @if ($isAdmin && $publication->status === 'published')
                                    <button
                                        type="button"
                                        onclick="document.getElementById('{{ $modalId }}').showModal()"
                                        class="inline-flex items-center rounded-control border border-structural-300 bg-surface px-3 py-1.5 text-xs font-semibold text-structural-700 hover:bg-structural-100 transition"
                                    >
                                        {{ $latestSnapshot ? 'Perbarui Metrik' : 'Tambah Metrik' }}
                                    </button>
                                @endif
                            </div>
                        </div>

                        {{-- Tampilan Error jika Gagal --}}
                        @if ($publication->status === 'failed' && $publication->last_error)
                            <div class="rounded-control border border-danger-200 bg-danger-50 p-3 text-xs text-danger-800">
                                <p class="font-semibold flex items-center gap-1.5">
                                    <svg class="h-4 w-4 shrink-0 text-danger-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                                    Terjadi kesalahan saat publikasi:
                                </p>
                                <p class="mt-1 font-mono text-[11px] text-danger-700 break-all">{{ $publication->last_error }}</p>
                            </div>
                        @endif

                        {{-- Latest Snapshot Metrics --}}
                        @if ($latestSnapshot)
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-xs font-semibold uppercase tracking-wider text-structural-600">Snapshot Performa Terkini</span>
                                    <span class="text-[11px] text-structural-400">
                                        Dicatat: {{ \App\Services\TimezoneService::formatHumanWita($latestSnapshot->recorded_at) ?? '-' }}
                                    </span>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                                    <div class="rounded-control border border-primary-100 bg-primary-50/70 p-3">
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-primary-700">Views</p>
                                        <p class="text-xl font-bold text-structural-900 mt-0.5 tabular-nums">{{ number_format($latestSnapshot->views ?? 0) }}</p>
                                    </div>
                                    <div class="rounded-control border border-danger-100 bg-danger-50/70 p-3">
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-danger-700">Likes</p>
                                        <p class="text-xl font-bold text-structural-900 mt-0.5 tabular-nums">{{ number_format($latestSnapshot->likes ?? 0) }}</p>
                                    </div>
                                    <div class="rounded-control border border-warning-100 bg-warning-50/70 p-3">
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-warning-700">Comments</p>
                                        <p class="text-xl font-bold text-structural-900 mt-0.5 tabular-nums">{{ number_format($latestSnapshot->comments ?? 0) }}</p>
                                    </div>
                                    <div class="rounded-control border border-success-100 bg-success-50/70 p-3">
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-success-700">Shares</p>
                                        <p class="text-xl font-bold text-structural-900 mt-0.5 tabular-nums">{{ number_format($latestSnapshot->shares ?? 0) }}</p>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="rounded-control border border-dashed border-structural-300 p-4 text-center">
                                <p class="text-xs font-medium text-structural-600">Belum ada data performa.</p>
                                <p class="text-[11px] text-structural-400 mt-0.5">Catat views, likes, dan interaksi untuk memantau performa tayang.</p>
                            </div>
                        @endif

                        {{-- Progressive Disclosure: Metric History Accordion --}}
                        @if ($publication->metrics->isNotEmpty())
                            <details class="group rounded-control border border-structural-200 bg-surface p-3.5">
                                <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-semibold text-structural-700 hover:text-primary-700">
                                    <span>Lihat Histori Snapshot Metrik ({{ $publication->metrics->count() }} snapshot)</span>
                                    <span class="text-primary-700 group-open:hidden">Tampilkan ↓</span>
                                    <span class="hidden text-primary-700 group-open:inline">Sembunyikan ↑</span>
                                </summary>
                                <div class="mt-3 overflow-x-auto border-t border-structural-100 pt-3">
                                    <table class="w-full text-left text-xs text-structural-700">
                                        <thead class="bg-structural-50 text-[11px] font-semibold uppercase tracking-wider text-structural-500">
                                            <tr>
                                                <th class="px-3 py-2">Waktu Catat</th>
                                                <th class="px-3 py-2 text-right">Views</th>
                                                <th class="px-3 py-2 text-right">Likes</th>
                                                <th class="px-3 py-2 text-right">Comments</th>
                                                <th class="px-3 py-2 text-right">Shares</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-structural-100">
                                            @foreach ($publication->metrics->sortByDesc('recorded_at') as $metricSnapshot)
                                                <tr>
                                                    <td class="px-3 py-2 font-medium text-structural-900">
                                                        {{ \App\Services\TimezoneService::formatHumanWita($metricSnapshot->recorded_at) ?? '-' }}
                                                    </td>
                                                    <td class="px-3 py-2 text-right">{{ number_format($metricSnapshot->views ?? 0) }}</td>
                                                    <td class="px-3 py-2 text-right">{{ number_format($metricSnapshot->likes ?? 0) }}</td>
                                                    <td class="px-3 py-2 text-right">{{ number_format($metricSnapshot->comments ?? 0) }}</td>
                                                    <td class="px-3 py-2 text-right">{{ number_format($metricSnapshot->shares ?? 0) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        @endif
                    </div>

                    {{-- Modal Perbarui Metrik for this publication (khusus admin) --}}
                    @if ($isAdmin)
                    <dialog id="{{ $modalId }}" class="rounded-surface p-0 backdrop:bg-strong/60 w-full max-w-lg shadow-xl border border-structural-200">
                        <div class="bg-surface p-6 space-y-4">
                            <div class="flex items-center justify-between border-b border-structural-100 pb-3">
                                <h3 class="text-base font-bold text-structural-900">
                                    {{ $latestSnapshot ? 'Perbarui Snapshot Metrik' : 'Catat Metrik Publikasi' }}
                                </h3>
                                <button type="button" onclick="document.getElementById('{{ $modalId }}').close()" class="text-structural-400 hover:text-structural-700 text-lg font-bold">✕</button>
                            </div>
                            <p class="text-xs text-structural-500">
                                Platform: <strong>{{ $publication->platform?->name }}</strong>. Nilai baru akan dicatat sebagai snapshot performa baru tanpa menghapus data sebelumnya.
                            </p>

                            <form method="POST" action="{{ route('admin.contents.publications.metrics.store', [$content, $publication]) }}" class="space-y-4">
                                @csrf
                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Views</label>
                                        <input type="number" name="views" min="0" value="{{ old('views', $latestSnapshot?->views ?? 0) }}" required class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Likes</label>
                                        <input type="number" name="likes" min="0" value="{{ old('likes', $latestSnapshot?->likes ?? 0) }}" required class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Comments</label>
                                        <input type="number" name="comments" min="0" value="{{ old('comments', $latestSnapshot?->comments ?? 0) }}" required class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Shares</label>
                                        <input type="number" name="shares" min="0" value="{{ old('shares', $latestSnapshot?->shares ?? 0) }}" required class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-structural-700">Waktu Pencatatan</label>
                                    <input type="datetime-local" name="recorded_at" value="{{ \App\Services\TimezoneService::formatForDateTimeLocal(now()) }}" class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                </div>

                                <div class="flex items-center justify-end gap-3 pt-3 border-t border-structural-100">
                                    <button type="button" onclick="document.getElementById('{{ $modalId }}').close()" class="rounded-control border border-structural-200 px-4 py-2 text-xs font-medium text-structural-700 hover:bg-structural-50">Batal</button>
                                    <button type="submit" class="rounded-control bg-primary-700 px-5 py-2 text-xs font-semibold text-primary-foreground hover:bg-primary-800">Simpan Snapshot</button>
                                </div>
                            </form>
                        </div>
                    </dialog>
                    @endif
                @empty
                    <div class="rounded-control border border-dashed border-line-200 p-6 text-center">
                        <p class="text-[13px] font-medium text-navy-900">Belum ada riwayat publikasi Instagram.</p>
                        <p class="mt-1 text-[12px] text-soft-500">Status publikasi dan metrik performa akan tampil di sini setelah konten diterbitkan.</p>
                    </div>
                @endforelse
            </div>

            {{-- 4. File & Materi (Compact Summary + Version History) --}}
            <div class="rounded-surface border border-line-100 bg-surface p-5 space-y-4">
                <div class="flex items-center justify-between border-b border-structural-100 pb-3">
                    <div>
                        <h2 class="text-[14px] font-semibold text-navy-900">Materi &amp; berkas</h2>
                        <p class="text-xs text-structural-500 mt-0.5">Kelola berkas materi dan pelacakan versi</p>
                    </div>

                    @if ($canEdit)
                        <button type="button" onclick="document.getElementById('upload-file-modal').showModal()" class="inline-flex items-center rounded-control border border-structural-300 bg-surface px-3 py-1.5 text-xs font-semibold text-structural-700 hover:bg-structural-50 transition">+ Unggah File Baru</button>
                    @endif
                </div>

                @if ($latestFile)
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 rounded-control border border-primary-200 bg-primary-50/50 p-4">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex items-center rounded-md bg-primary-100 px-2.5 py-0.5 text-xs font-bold text-primary-700">
                                    Versi Terbaru · v{{ $latestFile->version }}
                                </span>
                                <span class="text-xs text-structural-500">
                                    ({{ number_format($latestFile->file_size / 1024, 1) }} KB)
                                </span>
                            </div>
                            <p class="mt-1 truncate text-sm font-bold text-structural-900">{{ $latestFile->file_name }}</p>
                            <p class="mt-0.5 text-xs text-structural-500">
                                Diunggah {{ \App\Services\TimezoneService::formatHumanWita($latestFile->uploaded_at) ?? '-' }} oleh {{ $latestFile->uploader?->name ?? 'Admin' }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <a
                                href="{{ route($prefix . '.contents.files.download', [$content, $latestFile]) }}"
                                class="inline-flex items-center justify-center gap-1.5 rounded-control bg-primary-700 px-4 py-2 text-xs font-semibold text-primary-foreground shadow-surface hover:bg-primary-800 transition"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                                Unduh Berkas
                            </a>
                            @can('deleteFile', $content)
                                <form method="POST" action="{{ route($prefix . '.contents.files.destroy', [$content, $latestFile]) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus berkas materi versi {{ $latestFile->version }} ini? File yang dihapus tidak dapat dipulihkan.');" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="inline-flex items-center justify-center gap-1 rounded-control border border-danger-300 bg-surface px-3 py-2 text-xs font-semibold text-danger-700 hover:bg-danger-50 transition" title="Hapus Berkas">
                                        Hapus
                                    </button>
                                </form>
                            @endcan
                        </div>
                    </div>

                    {{-- Progressive Disclosure: File History Accordion --}}
                    @if ($content->files->count() > 1)
                        <details class="group rounded-control border border-structural-200 bg-surface p-3.5">
                            <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-semibold text-structural-700 hover:text-primary-700">
                                <span>Lihat Riwayat Versi File ({{ $content->files->count() }} versi)</span>
                                <span class="text-primary-700 group-open:hidden">Tampilkan ↓</span>
                                <span class="hidden text-primary-700 group-open:inline">Sembunyikan ↑</span>
                            </summary>
                            <div class="mt-3 overflow-x-auto border-t border-structural-100 pt-3">
                                <table class="w-full text-left text-xs text-structural-700">
                                    <thead class="bg-structural-50 text-[11px] font-semibold uppercase tracking-wider text-structural-500">
                                        <tr>
                                            <th class="px-3 py-2">Versi</th>
                                            <th class="px-3 py-2">Nama Berkas</th>
                                            <th class="px-3 py-2">Pengunggah</th>
                                            <th class="px-3 py-2">Waktu Unggah</th>
                                            <th class="px-3 py-2 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-structural-100">
                                        @foreach ($content->files->sortByDesc('version') as $fileItem)
                                            <tr>
                                                <td class="px-3 py-2 font-bold text-structural-900">v{{ $fileItem->version }}</td>
                                                <td class="px-3 py-2 truncate max-w-xs">{{ $fileItem->file_name }}</td>
                                                <td class="px-3 py-2 text-structural-600">{{ $fileItem->uploader?->name ?? '-' }}</td>
                                                <td class="px-3 py-2 text-structural-500">{{ \App\Services\TimezoneService::formatHumanWita($fileItem->uploaded_at) ?? '-' }}</td>
                                                <td class="px-3 py-2 text-right">
                                                    <div class="flex items-center justify-end gap-2.5">
                                                        <a href="{{ route($prefix . '.contents.files.download', [$content, $fileItem]) }}" class="font-semibold text-primary-700 hover:underline">Unduh</a>
                                                        @can('deleteFile', $content)
                                                            <form method="POST" action="{{ route($prefix . '.contents.files.destroy', [$content, $fileItem]) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus berkas materi versi {{ $fileItem->version }} ini? File yang dihapus tidak dapat dipulihkan.');" class="inline">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="font-semibold text-danger-600 hover:underline">Hapus</button>
                                                            </form>
                                                        @endcan
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    @endif
                @else
                    <div class="rounded-control border border-dashed border-structural-300 p-6 text-center">
                        <p class="text-xs font-medium text-structural-600">Belum ada berkas materi yang diunggah.</p>
                        @if ($canEdit)
                            <button type="button" onclick="document.getElementById('upload-file-modal').showModal()" class="mt-2 inline-flex items-center rounded-control bg-strong px-3 py-1.5 text-xs font-semibold text-sidebar-foreground hover:bg-strong-hover transition">Unggah Materi Pertama</button>
                        @endif
                    </div>
                @endif
            </div>

        </div>
    </div>

    {{-- Interactive Modal: PUBLIKASIKAN KONTEN --}}
    @if ($canPublish && $availablePlatforms->isNotEmpty())
        @php
            $instagramPlatform = $availablePlatforms->first(fn($p) => strtolower($p->slug ?? $p->name) === 'instagram');
        @endphp
        <dialog id="publish-modal" class="rounded-surface p-0 backdrop:bg-strong/60 w-full max-w-lg shadow-xl border border-structural-200">
            <div class="bg-surface p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-structural-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-structural-900">Publikasikan Konten ke Platform</h3>
                        <p class="text-xs text-structural-500 mt-0.5">Pilih metode publikasi otomatis atau catat URL secara manual.</p>
                    </div>
                    <button type="button" onclick="document.getElementById('publish-modal').close()" class="text-structural-400 hover:text-structural-700 text-lg font-bold">✕</button>
                </div>

                @if ($instagramPlatform)
                    {{-- Opsi 1: Otomatis via Composio untuk Instagram --}}
                    <div class="rounded-control border border-primary-200 bg-primary-50/50 p-4 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <span class="inline-flex items-center rounded-md bg-primary-100 px-2 py-0.5 text-[11px] font-bold text-primary-800">
                                    Otomatis via Composio
                                </span>
                                <h4 class="mt-1 text-sm font-bold text-structural-900">Publikasikan ke Instagram</h4>
                                <p class="mt-0.5 text-xs text-structural-600">
                                    Kirim materi konten dan berkas terbaru langsung ke akun Instagram yang terhubung.
                                </p>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.contents.publications.publish', $content) }}">
                            @csrf
                            <input type="hidden" name="platform_id" value="{{ $instagramPlatform->id }}">
                            <button
                                type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 rounded-control bg-primary-700 px-4 py-2.5 text-xs font-bold text-primary-foreground shadow-surface hover:bg-primary-800 transition"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5" /></svg>
                                Publikasikan Sekarang ke Instagram
                            </button>
                        </form>
                    </div>
                @endif

                {{-- Opsi 2: Catat Publikasi Manual --}}
                <div class="rounded-control border border-structural-200 bg-structural-50/40 p-4 space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-structural-700">
                        Atau Catat Publikasi Manual
                    </h4>
                    <p class="text-xs text-structural-500">
                        Daftarkan tautan publikasi jika konten dirilis manual di platform lain (Facebook, TikTok, dll).
                    </p>

                    <form method="POST" action="{{ route('admin.contents.publications.store', $content) }}" class="space-y-3.5">
                        @csrf
                        <div>
                            <label for="modal_platform_id" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                Platform Publikasi <span class="text-danger-700">*</span>
                            </label>
                            <select id="modal_platform_id" name="platform_id" required class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                <option value="">-- Pilih Platform Aktif --</option>
                                @foreach ($availablePlatforms as $plat)
                                    <option value="{{ $plat->id }}">{{ $plat->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="modal_instagram_account_id" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                Akun Instagram Tujuan (Opsional)
                            </label>
                            <select id="modal_instagram_account_id" name="instagram_account_id" class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                <option value="">-- Tanpa akun spesifik --</option>
                                @foreach ($instagramAccounts as $account)
                                    <option value="{{ $account->id }}">{{ '@'.ltrim((string) $account->username, '@') }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="modal_status" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                Status Publikasi
                            </label>
                            <select id="modal_status" name="status" class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                                <option value="published">Terbit</option>
                                <option value="draft">Draf</option>
                                <option value="pending">Menunggu antrean</option>
                                <option value="failed">Gagal</option>
                            </select>
                        </div>

                        <div>
                            <label for="modal_publication_url" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                URL Publikasi (Opsional)
                            </label>
                            <input type="url" id="modal_publication_url" name="publication_url" placeholder="https://instagram.com/p/... apabila tersedia" class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                        </div>

                        <div>
                            <label for="modal_published_at" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                                Waktu Rilis Publikasi
                            </label>
                            <input type="datetime-local" id="modal_published_at" name="published_at" value="{{ \App\Services\TimezoneService::formatForDateTimeLocal(now()) }}" class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-2">
                            <button type="button" onclick="document.getElementById('publish-modal').close()" class="rounded-control border border-structural-200 bg-surface px-4 py-2 text-xs font-medium text-structural-700 hover:bg-structural-50">Batal</button>
                            <button type="submit" class="rounded-control bg-strong px-5 py-2 text-xs font-semibold text-sidebar-foreground hover:bg-strong-hover">Simpan Publikasi Manual</button>
                        </div>
                    </form>
                </div>
            </div>
        </dialog>
    @endif

    {{-- Interactive Modal: ATUR JADWAL --}}
    @if ($isAdmin)
    <dialog id="schedule-modal" class="rounded-surface p-0 backdrop:bg-strong/60 w-full max-w-lg shadow-xl border border-structural-200">
        <div class="bg-surface p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-structural-100 pb-3">
                <h3 class="text-base font-bold text-structural-900">Atur Jadwal Penayangan</h3>
                <button type="button" onclick="document.getElementById('schedule-modal').close()" class="text-structural-400 hover:text-structural-700 text-lg font-bold">✕</button>
            </div>

            <form method="POST" action="{{ route('admin.contents.schedules.store', $content) }}" class="space-y-4">
                @csrf
                <div>
                    <label for="modal_new_scheduled_at" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                        Waktu Rilis Baru <span class="text-danger-700">*</span>
                    </label>
                    <input type="datetime-local" id="modal_new_scheduled_at" name="new_scheduled_at" value="{{ old('new_scheduled_at', \App\Services\TimezoneService::formatForDateTimeLocal($content->scheduled_at)) }}" required class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                </div>

                <div>
                    <label for="modal_schedule_instagram_account_id" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                        Akun Instagram Auto-Publish (Opsional)
                    </label>
                    <select id="modal_schedule_instagram_account_id" name="instagram_account_id" class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                        <option value="">-- Gunakan akun default Composio --</option>
                        @foreach ($instagramAccounts as $account)
                            <option value="{{ $account->id }}">{{ '@'.ltrim((string) $account->username, '@') }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="modal_reason" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                        Alasan Perubahan Jadwal <span class="text-danger-700">*</span>
                    </label>
                    <textarea id="modal_reason" name="reason" rows="3" required placeholder="Contoh: Menyesuaikan momentum peringatan hari nasional..." class="mt-1 block w-full rounded-control border border-structural-300 bg-surface px-3 py-2 text-sm text-structural-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600"></textarea>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-structural-100">
                    <button type="button" onclick="document.getElementById('schedule-modal').close()" class="rounded-control border border-structural-200 px-4 py-2 text-xs font-medium text-structural-700 hover:bg-structural-50">Batal</button>
                    <button type="submit" class="rounded-control bg-primary-700 px-5 py-2 text-xs font-semibold text-primary-foreground hover:bg-primary-800">Simpan Perubahan Jadwal</button>
                </div>
            </form>
        </div>
    </dialog>
    @endif

    {{-- Interactive Modal: UNGGAH BERKAS MATERI BARU --}}
    @if ($canEdit)
    <dialog id="upload-file-modal" class="rounded-surface p-0 backdrop:bg-strong/60 w-full max-w-lg shadow-xl border border-structural-200">
        <div class="bg-surface p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-structural-100 pb-3">
                <h3 class="text-base font-bold text-structural-900">Unggah Berkas / Versi Materi Baru</h3>
                <button type="button" onclick="document.getElementById('upload-file-modal').close()" class="text-structural-400 hover:text-structural-700 text-lg font-bold">✕</button>
            </div>
            <p class="text-xs text-structural-500">
                Pilih berkas desain, infografis, dokumen, atau video materi. Versi akan otomatis bertambah jika berkas telah ada sebelumnya.
            </p>

            <form method="POST" action="{{ route('admin.contents.files.store', $content) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label for="modal_file" class="block text-xs font-semibold uppercase tracking-wider text-structural-700">
                        Pilih Berkas <span class="text-danger-700">*</span>
                    </label>
                    <input type="file" id="modal_file" name="file" required class="mt-1 block w-full rounded-control border border-structural-300 p-2 text-sm focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600">
                    <p class="mt-1 text-[11px] text-structural-400">Mendukung file gambar (JPG, PNG), dokumen (PDF, DOCX), dan video.</p>
                </div>

                <div class="flex items-center justify-end gap-3 pt-3 border-t border-structural-100">
                    <button type="button" onclick="document.getElementById('upload-file-modal').close()" class="rounded-control border border-structural-200 px-4 py-2 text-xs font-medium text-structural-700 hover:bg-structural-50">Batal</button>
                    <button type="submit" class="rounded-control bg-primary-700 px-5 py-2 text-xs font-semibold text-primary-foreground hover:bg-primary-800">Unggah Berkas</button>
                </div>
            </form>
        </div>
    </dialog>
    @endif

</div>