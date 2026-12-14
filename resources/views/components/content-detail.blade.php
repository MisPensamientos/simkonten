@props(['content', 'availablePlatforms' => collect(), 'instagramAccounts' => collect(), 'isAdmin' => true])

@php
    $prefix = 'admin';
    $creator = $content->creator;
    $orderedFiles = $content->files->sortByDesc('version')->values();
    $latestFile = $orderedFiles->first();
    $isCreator = $content->created_by === auth()->id();
    $canEdit = auth()->user()->can('update', $content);
    $canSubmit = $isCreator && $content->isEditable();
    $publishedPublication = $content->publications
        ->where('status', \App\Models\Publication::STATUS_PUBLISHED)
        ->sortByDesc('id')
        ->first();
    $instagramUrl = $publishedPublication?->publication_url;
    $publishedAccountUsername = $publishedPublication?->instagramAccount?->username;
@endphp

<div class="mx-auto max-w-5xl space-y-6">
    {{-- 1. Header Section: Status, Judul, Metadata, Aksi --}}
    <section class="flex flex-col gap-4 border-b border-line-100 pb-5 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge :status="$content->status" />
                @if ($content->scheduled_at)
                    <x-ui.badge tone="primary">
                        {{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) }}
                    </x-ui.badge>
                @endif
            </div>

            <h1 class="mt-2.5 text-[24px] font-semibold leading-tight tracking-tight text-navy-900">
                {{ $content->title }}
            </h1>

            <p class="mt-1.5 text-[12px] text-soft-500">
                {{ $creator?->name ?? 'Admin' }}
                · Dibuat {{ \App\Services\TimezoneService::formatHumanWita($content->created_at) ?? '-' }}
                · Diperbarui {{ $content->updated_at ? $content->updated_at->locale('id')->diffForHumans() : '-' }}
            </p>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2 lg:justify-end">
            @if ($canEdit)
                <a href="{{ route($prefix . '.contents.edit', $content) }}" class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 bg-surface px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                    Edit
                </a>
            @endif

            @can('delete', $content)
                <button
                    type="button"
                    onclick="document.getElementById('detail-delete-modal').showModal()"
                    class="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-control border border-danger-200 bg-surface px-3.5 text-[13px] font-medium text-danger-700 transition hover:bg-danger-50"
                >
                    <x-heroicon-o-trash class="size-4" aria-hidden="true" />
                    Hapus
                </button>
            @endcan

            <a
                href="{{ route($prefix . '.contents.index') }}"
                class="inline-flex min-h-9 items-center justify-center rounded-control px-3 text-[13px] font-medium text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900"
            >
                Kembali
            </a>
        </div>
    </section>

    @if ($content->status === 'REVISION' && $content->review_note)
        <div class="rounded-control border border-danger-200 bg-danger-50 px-4 py-3 text-[13px] text-danger-700">
            <strong class="font-semibold">Catatan revisi:</strong> {{ $content->review_note }}
        </div>
    @endif

    {{-- 2. Main Split Layout: Preview Stage (Left) + Progres & Detail Materi (Right) --}}
    <div class="grid items-start gap-6 lg:grid-cols-12">
        {{-- Kolom Kiri (5 cols): Pratinjau Instagram Bersih --}}
        <div class="lg:sticky lg:top-20 lg:col-span-5">
            <x-content-media-stage :content="$content" :files="$orderedFiles" :can-upload="$canEdit" />
        </div>

        {{-- Kolom Kanan (7 cols): Progres Status & Detail Materi --}}
        <div class="space-y-5 lg:col-span-7">
            {{-- Kartu 1: Progres & Aksi Alur Kerja --}}
            @php
                $steps = [
                    ['key' => 'DRAFT', 'label' => 'Draf'],
                    ['key' => 'SUBMITTED', 'label' => 'Tinjauan'],
                    ['key' => 'APPROVED', 'label' => 'Siap Tayang'],
                    ['key' => 'PUBLISHED', 'label' => 'Terbit'],
                ];
                $stepOrder = ['DRAFT' => 0, 'REVISION' => 0, 'SUBMITTED' => 1, 'APPROVED' => 2, 'PUBLISHED' => 3];
                $currentStepIndex = $stepOrder[$content->status] ?? 0;
            @endphp
            <div class="rounded-surface border border-line-100 bg-surface p-5">
                <ol class="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-2">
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

                @if ($canSubmit)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                        <p class="text-[13px] text-soft-500">Materi siap diperiksa admin? Kirim untuk masuk ke meja tinjauan.</p>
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
                @elseif ($isAdmin && $content->status === 'APPROVED')
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                        <p class="text-[13px] text-soft-500">Konten siap tayang. Terbitkan di menu Konten atau atur waktu di menu Jadwal.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.calendar') }}" class="inline-flex min-h-9 items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                                <x-heroicon-o-calendar class="size-4 text-soft-500" aria-hidden="true" />
                                Menu Jadwal
                            </a>
                            <a href="{{ route('admin.contents.index') }}" class="inline-flex min-h-9 items-center gap-1.5 rounded-control bg-primary-700 px-3.5 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                                Menu Konten
                            </a>
                        </div>
                    </div>
                @elseif ($content->status === 'PUBLISHED')
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line-100 pt-4">
                        <div class="min-w-0">
                            <p class="text-[13px] font-medium text-navy-900">Konten telah terbit di Instagram.</p>
                            @if ($publishedAccountUsername || $publishedPublication?->published_at)
                                <p class="mt-0.5 text-[12px] text-soft-500">
                                    @if ($publishedAccountUsername)
                                        Akun {{ '@'.ltrim((string) $publishedAccountUsername, '@') }}
                                    @endif
                                    @if ($publishedPublication?->published_at)
                                        {{ $publishedAccountUsername ? ' · ' : '' }}{{ \App\Services\TimezoneService::formatHumanWita($publishedPublication->published_at) }}
                                    @endif
                                </p>
                            @endif
                        </div>
                        @if ($instagramUrl)
                            <a
                                href="{{ $instagramUrl }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-control bg-primary-700 px-3.5 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800"
                            >
                                <x-heroicon-o-arrow-top-right-on-square class="size-4" aria-hidden="true" />
                                Buka di Instagram
                            </a>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Kartu 2: Detail Materi (Caption, Hashtag, Catatan Konsep & Info Berkas) --}}
            @php
                $hasAnyCopy = filled($content->caption) || filled($content->description) || $content->hashtagList() !== [];
            @endphp
            <div class="rounded-surface border border-line-100 bg-surface p-5 space-y-4">
                <div class="border-b border-line-100 pb-3">
                    <h2 class="text-[14px] font-semibold text-navy-900">Detail materi</h2>
                </div>

                @if ($hasAnyCopy)
                    @if (filled($content->caption))
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-soft-400">Caption</p>
                            <p class="mt-1.5 whitespace-pre-line text-[13px] leading-relaxed text-navy-800">{{ $content->caption }}</p>
                        </div>
                    @endif

                    @if ($content->hashtagList() !== [])
                        <div class="{{ filled($content->caption) ? 'border-t border-line-100 pt-3.5' : '' }}">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-soft-400">Hashtag</p>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($content->hashtagList() as $tag)
                                    <x-ui.badge tone="neutral">{{ $tag }}</x-ui.badge>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if (filled($content->description))
                        <div class="{{ filled($content->caption) || $content->hashtagList() !== [] ? 'border-t border-line-100 pt-3.5' : '' }}">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-soft-400">Catatan konsep</p>
                            <p class="mt-1.5 whitespace-pre-line text-[13px] leading-relaxed text-navy-800">{{ $content->description }}</p>
                        </div>
                    @endif
                @else
                    <p class="text-[13px] text-soft-500">Belum ada caption, hashtag, atau catatan konsep yang ditambahkan.</p>
                @endif
            </div>
        </div>
    </div>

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
