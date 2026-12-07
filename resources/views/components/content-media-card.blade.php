@props(['content', 'isAdmin' => true])

@php
    $prefix = 'admin';
    $isCreator = $content->created_by === auth()->id();
    $latestFile = $content->latestFile;
    $filesCount = (int) ($content->files_count ?? 0);
    $typeSlug = strtolower((string) ($content->contentType?->slug ?? 'single_image'));
    $typeLabel = $content->contentType?->name ?? 'Single Image';
    $ratioLabel = $content->aspectRatioLabel();
    $isVideoType = in_array($typeSlug, ['reels', 'story'], true);
    $isCarousel = $typeSlug === 'carousel';
    $canEdit = in_array($content->status, ['DRAFT', 'REVISION'], true) && ($isAdmin || $isCreator);
    $canDelete = $content->status === 'DRAFT' && ($isAdmin || $isCreator);
    $canSubmit = $isCreator && in_array($content->status, ['DRAFT', 'REVISION'], true);
    $canPublish = $isAdmin && $content->status === 'APPROVED';
@endphp

<article class="group relative flex h-full flex-col overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface transition duration-150 hover:-translate-y-0.5 hover:border-line-300 focus-within:ring-2 focus-within:ring-primary-600/40">
    {{-- Bingkai Media Seragam (aspect-[4/5]) agar grid konsisten tanpa lubang --}}
    <div class="relative aspect-[4/5] w-full overflow-hidden bg-canvas-100">
        @if ($latestFile && $latestFile->isImage())
            <img
                src="{{ $latestFile->previewUrl() }}"
                alt="{{ $content->title }}"
                loading="lazy"
                class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.02]"
            />
        @elseif ($latestFile && $latestFile->isVideo())
            <video
                src="{{ $latestFile->previewUrl() }}"
                muted
                playsinline
                preload="metadata"
                class="h-full w-full object-cover"
            ></video>
        @else
            <div class="flex h-full w-full flex-col items-center justify-center gap-2 px-4 text-center text-soft-400">
                @if ($isVideoType)
                    {{-- Heroicons: film --}}
                    <svg aria-hidden="true" class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 0 1-1.125-1.125M3.375 19.5h1.5C5.496 19.5 6 18.996 6 18.375m-3.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-1.5A1.125 1.125 0 0 1 18 18.375M20.625 4.5H3.375m17.25 0c.621 0 1.125.504 1.125 1.125M20.625 4.5h-1.5C18.504 4.5 18 5.004 18 5.625m3.75 0v1.5c0 .621-.504 1.125-1.125 1.125M3.375 4.5c-.621 0-1.125.504-1.125 1.125M3.375 4.5h1.5C5.496 4.5 6 5.004 6 5.625m-3.75 0v1.5c0 .621.504 1.125 1.125 1.125m0 0h1.5m-1.5 0c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125m1.5-3.75C5.496 8.25 6 7.746 6 7.125v-1.5M4.875 8.25C5.496 8.25 6 8.754 6 9.375v1.5m0-5.25v5.25m0-5.25C6 5.004 6.504 4.5 7.125 4.5h9.75c.621 0 1.125.504 1.125 1.125m1.125 2.625h1.5m-1.5 0A1.125 1.125 0 0 1 18 7.125v-1.5m1.125 2.625c-.621 0-1.125.504-1.125 1.125v1.5m2.625-2.625c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125M18 5.625v5.25M7.125 12h9.75m-9.75 0A1.125 1.125 0 0 1 6 10.875M7.125 12C6.504 12 6 12.504 6 13.125m0-2.25C6 11.496 5.496 12 4.875 12M18 10.875c0 .621-.504 1.125-1.125 1.125M18 10.875c0 .621.504 1.125 1.125 1.125m-2.25 0c.621 0 1.125.504 1.125 1.125m-12 5.25v-5.25m0 5.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125m-12 0v-1.5c0-.621-.504-1.125-1.125-1.125M18 18.375v-5.25m0 5.25v-1.5c0-.621.504-1.125 1.125-1.125M18 13.125v1.5c0 .621.504 1.125 1.125 1.125M18 13.125c0-.621.504-1.125 1.125-1.125M6 13.125v1.5c0 .621-.504 1.125-1.125 1.125M6 13.125C6 12.504 5.496 12 4.875 12m-1.5 0h1.5m-1.5 0c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125M19.125 12h1.5m0 0c.621 0 1.125.504 1.125 1.125v1.5c0 .621-.504 1.125-1.125 1.125m-17.25 0h1.5m14.25 0h1.5" />
                    </svg>
                @else
                    {{-- Heroicons: photo --}}
                    <svg aria-hidden="true" class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                    </svg>
                @endif
                <span class="text-[11px] font-medium text-soft-500">Belum ada media</span>
            </div>
        @endif

        {{-- Chip Atas: Status & Badge Jenis Konten Kontras Tinggi --}}
        <div class="pointer-events-none absolute inset-x-2.5 top-2.5 z-10 flex items-start justify-between gap-2">
            <x-status-badge :status="$content->status" class="shadow-surface" />

            <span class="inline-flex items-center gap-1 rounded-control border border-line-200 bg-surface/95 px-2 py-0.5 text-[11px] font-semibold text-navy-900 shadow-surface backdrop-blur-xs">
                @if ($isCarousel)
                    {{-- Heroicons: square-2-stack --}}
                    <svg aria-hidden="true" class="h-3.5 w-3.5 text-primary-700" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 8.25V6a2.25 2.25 0 0 0-2.25-2.25H6A2.25 2.25 0 0 0 3.75 6v8.25A2.25 2.25 0 0 0 6 16.5h2.25m8.25-8.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-7.5A2.25 2.25 0 0 1 8.25 18v-1.5m8.25-8.25h-6a2.25 2.25 0 0 0-2.25 2.25v6" />
                    </svg>
                @elseif ($isVideoType)
                    {{-- Heroicons: play --}}
                    <svg aria-hidden="true" class="h-3.5 w-3.5 text-primary-700" fill="currentColor" viewBox="0 0 24 24">
                        <path fill-rule="evenodd" d="M4.5 5.653c0-1.427 1.529-2.33 2.779-1.643l11.54 6.347c1.295.712 1.295 2.573 0 3.286L7.28 19.99c-1.25.687-2.779-.217-2.779-1.643V5.653Z" clip-rule="evenodd" />
                    </svg>
                @else
                    {{-- Heroicons: photo --}}
                    <svg aria-hidden="true" class="h-3.5 w-3.5 text-primary-700" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Z" />
                    </svg>
                @endif
                <span>{{ $typeLabel }}</span>
                <span class="text-[10px] font-medium text-soft-500">{{ $ratioLabel }}</span>
                @if ($filesCount > 1)
                    <span class="tabular-nums text-soft-500">({{ $filesCount }})</span>
                @endif
            </span>
        </div>

        {{-- Scrim Bawah dengan Judul dan Metadata Kontras Tinggi --}}
        <div class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-strong/92 via-strong/65 to-transparent px-3 pb-3 pt-12 text-primary-foreground">
            <a
                href="{{ route($prefix . '.contents.show', $content) }}"
                class="pointer-events-auto block text-[13px] font-semibold leading-snug line-clamp-2 after:absolute after:inset-0 after:content-[''] focus:outline-none"
            >
                {{ $content->title }}
            </a>
            <div class="mt-1 flex items-center justify-between gap-2 text-[11px] opacity-85">
                <span class="truncate">{{ $content->creator?->name ?? 'Admin' }}</span>
                <span class="shrink-0 tabular-nums">
                    @if ($content->scheduled_at)
                        {{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'd M, H:i') }}
                    @else
                        Belum terjadwal
                    @endif
                </span>
            </div>
        </div>
    </div>

    {{-- Bar Aksi Ringkas di Luar Tautan Kartu (tanpa nested interactive element) --}}
    <div class="relative z-10 flex items-center justify-between gap-2 border-t border-line-100 bg-surface px-3 py-2 text-[12px]">
        <a
            href="{{ route($prefix . '.contents.show', $content) }}"
            class="inline-flex items-center gap-1 font-medium text-navy-900 transition hover:text-primary-700"
        >
            <span>Detail</span>
            <svg aria-hidden="true" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
            </svg>
        </a>

        <div class="flex items-center gap-1.5">
            @if ($canEdit)
                <a
                    href="{{ route($prefix . '.contents.edit', $content) }}"
                    class="rounded-control px-2 py-1 font-medium text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900"
                >
                    Edit
                </a>
            @endif

            @if ($canPublish)
                <a
                    href="{{ route($prefix . '.contents.publications.index', $content) }}"
                    class="rounded-control bg-primary-700 px-2.5 py-1 font-medium text-primary-foreground transition hover:bg-primary-800"
                >
                    Publikasi
                </a>
            @elseif ($canSubmit)
                <form method="POST" action="{{ route($prefix . '.contents.submit', $content) }}" class="inline">
                    @csrf
                    <button type="submit" class="rounded-control bg-primary-700 px-2.5 py-1 font-medium text-primary-foreground transition hover:bg-primary-800">
                        Kirim
                    </button>
                </form>
            @elseif ($canDelete)
                <form method="POST" action="{{ route($prefix . '.contents.destroy', $content) }}" onsubmit="return confirm('Hapus draf konten ini?');" class="inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="rounded-control px-2 py-1 font-medium text-danger-700 transition hover:bg-danger-50">
                        Hapus
                    </button>
                </form>
            @endif
        </div>
    </div>
</article>
