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

        {{-- Action Buttons (Header hanya untuk navigasi, edit & hapus; semua aksi status/jadwal/publikasi terpusat di Action Dock) --}}
        <div class="flex flex-wrap items-center gap-2 shrink-0 lg:justify-end">
            @if ($canEdit)
                <a href="{{ route($prefix . '.contents.edit', $content) }}" class="inline-flex items-center justify-center rounded-control border border-line-200 bg-surface min-h-9 px-3 text-[13px] font-medium text-navy-900 hover:bg-canvas-100 transition">Edit</a>
            @endif

            @can('delete', $content)
                <button
                    type="button"
                    onclick="document.getElementById('detail-delete-modal').showModal()"
                    class="inline-flex items-center justify-center gap-1.5 rounded-control border border-danger-200 bg-surface min-h-9 px-3 text-[13px] font-medium text-danger-700 hover:bg-danger-50 transition"
                >
                    <x-heroicon-o-trash class="size-4" aria-hidden="true" />
                    Hapus
                </button>
            @endcan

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

            {{-- 3. Publikasi Platform & Metrik (Ringkas + Auto-Refresh Status Job) --}}
            @php
                $hasActivePublicationJob = $content->publications->contains(
                    fn ($pub) => in_array($pub->status, ['pending', 'processing'], true)
                );
            @endphp
            <div
                data-publication-poller
                data-status-url="{{ route('admin.contents.publications.status', $content) }}"
                data-active-job="{{ $hasActivePublicationJob ? '1' : '0' }}"
                class="rounded-surface border border-line-100 bg-surface p-5 space-y-5"
            >
                <div class="flex items-center justify-between gap-2 border-b border-line-100 pb-3">
                    <div>
                        <h2 class="text-[14px] font-semibold text-navy-900">Status publikasi &amp; performa</h2>
                        <p class="mt-0.5 text-xs text-soft-500">Status publikasi diperbarui otomatis tanpa refresh halaman.</p>
                    </div>
                    <span
                        data-poller-indicator
                        @class(['inline-flex items-center gap-1.5 rounded-pill bg-primary-50 px-2.5 py-1 text-[11px] font-medium text-primary-800', 'hidden' => ! $hasActivePublicationJob])
                    >
                        <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-primary-700" aria-hidden="true"></span>
                        Memantau proses...
                    </span>
                </div>

                @forelse ($content->publications as $pubIndex => $publication)
                    @php
                        $latestSnapshot = $publication->latestMetric ?? $publication->metrics->sortByDesc('recorded_at')->first();
                        $modalId = 'metric-modal-' . $publication->id;
                    @endphp

                    <div data-publication-card="{{ $publication->id }}" class="rounded-control border border-line-200 bg-canvas-100/50 p-4 space-y-4">
                        {{-- Publication Header (Ringkas tanpa label teknis) --}}
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-line-200 pb-3">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span data-pub-badge>
                                    @if ($publication->status === 'published')
                                        <x-ui.badge tone="success">Tayang di Instagram</x-ui.badge>
                                    @elseif ($publication->status === 'processing')
                                        <x-ui.badge tone="primary">Sedang menerbitkan...</x-ui.badge>
                                    @elseif ($publication->status === 'pending')
                                        <x-ui.badge tone="warning">Menunggu antrean tayang</x-ui.badge>
                                    @elseif ($publication->status === 'failed')
                                        <x-ui.badge tone="danger">Gagal tayang</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="neutral">Terjadwal</x-ui.badge>
                                    @endif
                                </span>

                                <span data-pub-time class="text-xs text-soft-500 {{ $publication->published_at ? '' : 'hidden' }}">
                                    @if ($publication->published_at)
                                        Rilis <strong class="font-medium text-navy-900">{{ \App\Services\TimezoneService::formatHumanWita($publication->published_at) }}</strong>
                                    @endif
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    data-pub-url
                                    href="{{ $publication->publication_url ?: '#' }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="{{ $publication->publication_url ? 'inline-flex' : 'hidden' }} items-center gap-1 text-xs font-semibold text-primary-700 hover:text-primary-800 hover:underline"
                                >
                                    Buka di Instagram ↗
                                </a>

                                {{-- Aksi Retry khusus bila publikasi gagal --}}
                                @if ($publication->status === 'failed' && strtolower($publication->platform?->slug ?? $publication->platform?->name ?? '') === 'instagram' && $canPublish)
                                    <form method="POST" action="{{ route('admin.contents.publications.publish', $content) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="platform_id" value="{{ $publication->platform_id }}">
                                        <button
                                            type="submit"
                                            class="inline-flex items-center rounded-control bg-primary-700 px-3 py-1.5 text-xs font-semibold text-primary-foreground shadow-surface hover:bg-primary-800 transition"
                                        >
                                            Coba terbitkan ulang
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
                        <div data-pub-error class="{{ $publication->status === 'failed' && $publication->last_error ? '' : 'hidden' }} rounded-control border border-danger-200 bg-danger-50 p-3 text-xs text-danger-800">
                            <p class="font-semibold">Publikasi gagal:</p>
                            <p data-pub-error-text class="mt-1 text-[11px] text-danger-700 break-all">{{ $publication->last_error }}</p>
                        </div>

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
                    <dialog id="{{ $modalId }}" class="m-auto rounded-surface p-0 backdrop:bg-strong/60 w-full max-w-lg shadow-xl border border-structural-200">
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

        </div>
    </div>

    {{-- Interactive Modal: ATUR JADWAL --}}
    @if ($isAdmin)
    <dialog id="schedule-modal" class="m-auto rounded-surface p-0 backdrop:bg-strong/60 w-full max-w-lg shadow-xl border border-structural-200">
        <div class="bg-surface p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-structural-100 pb-3">
                <h3 class="text-base font-bold text-structural-900">Atur Jadwal Penayangan</h3>
                <button type="button" onclick="document.getElementById('schedule-modal').close()" class="text-structural-400 hover:text-structural-700 text-lg font-bold">✕</button>
            </div>

            <form method="POST" action="{{ route('admin.contents.schedules.store', $content) }}" class="space-y-4">
                @csrf
                <div>
                    <label for="modal_new_scheduled_at" class="block text-xs font-semibold text-navy-800">
                        Tanggal &amp; jam tayang (WITA) <span class="text-danger-700">*</span>
                    </label>
                    <input type="datetime-local" id="modal_new_scheduled_at" name="new_scheduled_at" value="{{ old('new_scheduled_at', \App\Services\TimezoneService::formatForDateTimeLocal($content->scheduled_at)) }}" required class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-sm text-navy-900 focus:border-primary-700 focus:bg-surface">
                </div>

                @if ($instagramAccounts->count() > 1)
                    <div>
                        <label for="modal_schedule_instagram_account_id" class="block text-xs font-semibold text-navy-800">
                            Akun Instagram tujuan
                        </label>
                        <select id="modal_schedule_instagram_account_id" name="instagram_account_id" class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-sm text-navy-900 focus:border-primary-700 focus:bg-surface">
                            <option value="">Akun utama yang terhubung</option>
                            @foreach ($instagramAccounts as $account)
                                <option value="{{ $account->id }}">{{ '@'.ltrim((string) $account->username, '@') }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($instagramAccounts->count() === 1)
                    <input type="hidden" name="instagram_account_id" value="{{ $instagramAccounts->first()->id }}">
                @endif

                <div>
                    <label for="modal_reason" class="block text-xs font-semibold text-navy-800">
                        Catatan jadwal @if ($content->scheduled_at) <span class="text-danger-700">*</span> @else <span class="font-normal text-soft-500">(opsional)</span> @endif
                    </label>
                    <textarea id="modal_reason" name="reason" rows="2" @if ($content->scheduled_at) required @endif placeholder="Contoh: Tayang jam makan siang WITA" class="mt-1.5 block w-full rounded-control border border-line-200 bg-canvas-50 px-3 py-2 text-sm text-navy-900 focus:border-primary-700 focus:bg-surface"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2.5 border-t border-line-100 pt-3">
                    <button type="button" onclick="document.getElementById('schedule-modal').close()" class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Batal</button>
                    <button type="submit" class="rounded-control bg-primary-700 px-5 py-2 text-xs font-semibold text-primary-foreground hover:bg-primary-800">Simpan jadwal</button>
                </div>
            </form>
        </div>
    </dialog>
    @endif

    @can('delete', $content)
    <dialog id="detail-delete-modal" class="m-auto w-full max-w-md rounded-surface border border-line-200 p-0 shadow-xl backdrop:bg-strong/60">
        <div class="space-y-4 bg-surface p-6">
            <div class="flex items-center justify-between border-b border-line-100 pb-3">
                <h3 class="text-[15px] font-semibold text-navy-900">Hapus konten ini?</h3>
                <button type="button" onclick="document.getElementById('detail-delete-modal').close()" class="text-lg font-bold text-soft-400 hover:text-navy-900">✕</button>
            </div>
            <p class="text-[13px] leading-relaxed text-soft-500">
                Konten <strong>{{ $content->title }}</strong> beserta berkas media lokalnya akan dihapus permanen dan tidak dapat dipulihkan.
            </p>
            <form method="POST" action="{{ route($prefix . '.contents.destroy', $content) }}" class="flex items-center justify-end gap-2.5 border-t border-line-100 pt-3">
                @csrf
                @method('DELETE')
                <button type="button" onclick="document.getElementById('detail-delete-modal').close()" class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Batal</button>
                <button type="submit" class="rounded-control bg-danger-600 px-4 py-2 text-xs font-semibold text-white hover:bg-danger-700">Ya, hapus</button>
            </form>
        </div>
    </dialog>
    @endcan

</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const poller = document.querySelector('[data-publication-poller]');
            if (!poller || poller.dataset.activeJob !== '1') return;

            const statusUrl = poller.dataset.statusUrl;
            const indicator = poller.querySelector('[data-poller-indicator]');
            if (!statusUrl) return;

            const badgeHtml = (status) => {
                if (status === 'published') return '<span class="inline-flex items-center rounded-control bg-success-100 px-2 py-0.5 text-xs font-semibold text-success-700">Tayang di Instagram</span>';
                if (status === 'processing') return '<span class="inline-flex items-center rounded-control bg-primary-100 px-2 py-0.5 text-xs font-semibold text-primary-800">Sedang menerbitkan...</span>';
                if (status === 'pending') return '<span class="inline-flex items-center rounded-control bg-warning-100 px-2 py-0.5 text-xs font-semibold text-warning-700">Menunggu antrean tayang</span>';
                if (status === 'failed') return '<span class="inline-flex items-center rounded-control bg-danger-100 px-2 py-0.5 text-xs font-semibold text-danger-700">Gagal tayang</span>';
                return '<span class="inline-flex items-center rounded-control bg-canvas-200 px-2 py-0.5 text-xs font-semibold text-soft-600">Terjadwal</span>';
            };

            let timer = null;
            const poll = async () => {
                if (document.hidden) return;
                try {
                    const res = await fetch(statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    if (!res.ok) return;
                    const data = await res.json();

                    (data.publications || []).forEach((pub) => {
                        const card = poller.querySelector(`[data-publication-card="${pub.id}"]`);
                        if (!card) return;

                        const badge = card.querySelector('[data-pub-badge]');
                        if (badge) badge.innerHTML = badgeHtml(pub.status);

                        const timeEl = card.querySelector('[data-pub-time]');
                        if (timeEl && pub.published_at_human) {
                            timeEl.innerHTML = `Rilis <strong class="font-medium text-navy-900">${pub.published_at_human}</strong>`;
                            timeEl.classList.remove('hidden');
                        }

                        const urlEl = card.querySelector('[data-pub-url]');
                        if (urlEl && pub.publication_url) {
                            urlEl.href = pub.publication_url;
                            urlEl.classList.remove('hidden');
                            urlEl.classList.add('inline-flex');
                        }

                        const errBox = card.querySelector('[data-pub-error]');
                        const errText = card.querySelector('[data-pub-error-text]');
                        if (errBox && errText) {
                            const hasErr = pub.status === 'failed' && Boolean(pub.last_error);
                            errBox.classList.toggle('hidden', !hasErr);
                            if (hasErr) errText.textContent = pub.last_error;
                        }
                    });

                    if (!data.has_active_job) {
                        indicator?.classList.add('hidden');
                        if (timer) window.clearInterval(timer);
                    }
                } catch (_) {
                    // Abaikan gangguan jaringan sementara
                }
            };

            timer = window.setInterval(poll, 3000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && poller.dataset.activeJob === '1') poll();
            });
        });
    </script>
@endonce