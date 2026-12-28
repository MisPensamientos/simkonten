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
    $carouselFiles = $isCarousel && $content->relationLoaded('files')
        ? $content->files->values()
        : collect($latestFile ? [$latestFile] : []);
    $hasCarouselControls = $isCarousel && $carouselFiles->count() > 1;
    $canEdit = in_array($content->status, ['DRAFT', 'REVISION'], true) && ($isAdmin || $isCreator);
    $canDelete = auth()->user()?->can('delete', $content) ?? false;
    $canSubmit = $isCreator && in_array($content->status, ['DRAFT', 'REVISION'], true);
    $latestPub = $content->relationLoaded('publications') ? $content->publications->first() : null;
    $publishedPub = $content->relationLoaded('publications')
        ? $content->publications->first(fn ($pub) => $pub->status === \App\Models\Publication::STATUS_PUBLISHED && filled($pub->publication_url))
        : null;
    $pubStatus = $latestPub?->status;
    $isPublishedCard = $content->status === \App\Models\Content::STATUS_PUBLISHED || $pubStatus === \App\Models\Publication::STATUS_PUBLISHED;
    $instagramUrl = $isPublishedCard ? $publishedPub?->publication_url : null;
    $canPublish = $isAdmin && ($content->status === 'APPROVED' || $pubStatus === 'failed');
    $filesForSig = $content->relationLoaded('files') && $content->files->isNotEmpty()
        ? $content->files->values()
        : collect($latestFile ? [$latestFile] : []);
    $mediaSig = md5($filesForSig->map(
        fn ($f) => $f->id.'|'.$f->file_path.'|'.$f->cover_path.'|'.$f->file_size
    )->implode(';'));
    $isRecentVideoProcessing = $filesForSig->contains(
        fn ($f) => $f->isVideo() && $f->uploaded_at?->gt(now()->subSeconds(35))
    );
@endphp

<article
    data-content-card="{{ $content->id }}"
    data-content-status="{{ $content->status }}"
    data-content-title="{{ $content->title }}"
    data-pub-status="{{ $pubStatus ?? '' }}"
    data-media-sig="{{ $mediaSig }}"
    data-video-processing="{{ $isRecentVideoProcessing ? '1' : '0' }}"
    data-has-schedule="{{ $content->scheduled_at ? '1' : '0' }}"
    class="group relative flex h-full flex-col overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface transition duration-150 hover:-translate-y-0.5 hover:border-line-300 focus-within:ring-2 focus-within:ring-primary-600/40"
>
    {{-- Bingkai Media Seragam (aspect-[4/5]) agar grid konsisten tanpa lubang --}}
    <div
        @if ($hasCarouselControls) data-card-carousel @endif
        class="relative aspect-[4/5] w-full overflow-hidden bg-canvas-100"
    >
        @if ($hasCarouselControls)
            @foreach ($carouselFiles as $index => $slideFile)
                <div
                    data-card-slide="{{ $index }}"
                    @class(['h-full w-full', 'hidden' => $index !== 0])
                >
                    @if ($slideFile->isImage())
                        <img
                            src="{{ $slideFile->previewUrl() }}"
                            alt="{{ $content->title }} - slide {{ $index + 1 }}"
                            loading="lazy"
                            class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.02]"
                        />
                    @elseif ($slideFile->isVideo())
                        <div class="flex h-full w-full items-center justify-center bg-strong pb-[4.25rem]">
                            <video
                                data-card-video="{{ $slideFile->id }}"
                                src="{{ $slideFile->previewUrl() }}?v={{ $slideFile->file_size }}"
                                @if ($slideFile->coverUrl()) poster="{{ $slideFile->coverUrl() }}?v={{ md5((string) $slideFile->cover_path) }}" @endif
                                controls
                                playsinline
                                preload="metadata"
                                class="h-full w-full bg-strong object-contain"
                            ></video>
                        </div>
                    @else
                        <div class="flex h-full w-full flex-col items-center justify-center gap-2 px-4 text-center text-soft-400">
                            <x-heroicon-o-photo class="size-8" aria-hidden="true" />
                            <span class="text-[11px] font-medium text-soft-500">{{ $slideFile->file_name }}</span>
                        </div>
                    @endif
                </div>
            @endforeach

            {{-- Tombol Navigasi Carousel (< dan >) --}}
            <button
                type="button"
                data-card-prev
                aria-label="Slide sebelumnya"
                class="absolute left-2 top-[42%] z-20 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-strong/80 text-primary-foreground shadow-surface transition hover:bg-strong focus-visible:ring-2 focus-visible:ring-primary-600"
            >
                <x-heroicon-o-chevron-left class="size-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                data-card-next
                aria-label="Slide berikutnya"
                class="absolute right-2 top-[42%] z-20 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-strong/80 text-primary-foreground shadow-surface transition hover:bg-strong focus-visible:ring-2 focus-visible:ring-primary-600"
            >
                <x-heroicon-o-chevron-right class="size-4" aria-hidden="true" />
            </button>
        @elseif ($latestFile && $latestFile->isImage())
            <img
                src="{{ $latestFile->previewUrl() }}"
                alt="{{ $content->title }}"
                loading="lazy"
                class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.02]"
            />
        @elseif ($latestFile && $latestFile->isVideo())
            <div class="flex h-full w-full items-center justify-center bg-strong pb-[4.25rem]">
                <video
                    data-card-video="{{ $latestFile->id }}"
                    src="{{ $latestFile->previewUrl() }}?v={{ $latestFile->file_size }}"
                    @if ($latestFile->coverUrl()) poster="{{ $latestFile->coverUrl() }}?v={{ md5((string) $latestFile->cover_path) }}" @endif
                    controls
                    playsinline
                    preload="metadata"
                    class="h-full w-full bg-strong object-contain"
                ></video>
            </div>
        @else
            <div class="flex h-full w-full flex-col items-center justify-center gap-2 px-4 text-center text-soft-400">
                @if ($isVideoType)
                    <x-heroicon-o-film class="size-8" aria-hidden="true" />
                @else
                    <x-heroicon-o-photo class="size-8" aria-hidden="true" />
                @endif
                <span class="text-[11px] font-medium text-soft-500">Belum ada media</span>
            </div>
        @endif

        {{-- Chip Atas: Checkbox Seleksi, Status & Badge Jenis Konten Kontras Tinggi --}}
        <div class="pointer-events-none absolute inset-x-2.5 top-2.5 z-10 flex items-start justify-between gap-2">
            <div class="flex items-center gap-1.5">
                @if ($canDelete)
                    <label class="pointer-events-auto inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-control border border-line-200 bg-surface/95 shadow-surface backdrop-blur-xs transition hover:border-primary-600">
                        <input
                            type="checkbox"
                            data-content-select
                            value="{{ $content->id }}"
                            aria-label="Pilih konten {{ $content->title }}"
                            class="h-3.5 w-3.5 cursor-pointer rounded border-line-300 text-primary-700 accent-primary-700 focus:ring-0"
                        />
                    </label>
                @endif
                <span data-card-status-slot class="pointer-events-auto">
                    @if ($pubStatus === 'pending')
                        <span
                            title="Menunggu antrean publikasi"
                            class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-warning-200 bg-warning-50 text-warning-700 shadow-surface"
                        >
                            <x-heroicon-o-clock class="size-3.5 animate-pulse" aria-hidden="true" />
                            <span class="sr-only">Menunggu antrean publikasi</span>
                        </span>
                    @elseif ($pubStatus === 'processing')
                        <span
                            title="Sedang mempublikasikan ke Instagram"
                            class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-primary-200 bg-primary-50 text-primary-800 shadow-surface"
                        >
                            <x-heroicon-o-arrow-path class="size-3.5 animate-spin" aria-hidden="true" />
                            <span class="sr-only">Sedang mempublikasikan</span>
                        </span>
                    @elseif ($pubStatus === 'failed')
                        <span
                            title="Gagal tayang{{ $latestPub?->last_error ? ': '.$latestPub->last_error : '' }}"
                            class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-danger-200 bg-danger-50 text-danger-700 shadow-surface"
                        >
                            <x-heroicon-o-exclamation-triangle class="size-3.5" aria-hidden="true" />
                            <span class="sr-only">Gagal tayang: {{ $latestPub?->last_error ?: 'Publikasi gagal' }}</span>
                        </span>
                    @else
                        <x-status-badge :status="$content->status" :icon-only="true" class="shadow-surface" />
                    @endif
                </span>
            </div>

            <span
                title="{{ $typeLabel }} {{ $ratioLabel }}"
                class="inline-flex items-center gap-1 rounded-control border border-line-200 bg-surface/95 px-2 py-0.5 text-[11px] font-semibold text-navy-900 shadow-surface backdrop-blur-xs"
            >
                @if ($isCarousel)
                    <x-heroicon-o-square-2-stack class="size-3.5 text-primary-700" aria-hidden="true" />
                @elseif ($isVideoType)
                    <x-heroicon-s-play class="size-3 text-primary-700" aria-hidden="true" />
                @else
                    <x-heroicon-o-photo class="size-3.5 text-primary-700" aria-hidden="true" />
                @endif
                <span class="sr-only">{{ $typeLabel }}</span>
                <span class="text-[10px] font-medium text-soft-500">{{ $ratioLabel }}</span>
                @if ($hasCarouselControls)
                    <span data-card-counter class="tabular-nums text-soft-500">(1/{{ $carouselFiles->count() }})</span>
                @elseif ($filesCount > 1)
                    <span class="tabular-nums text-soft-500">({{ $filesCount }})</span>
                @endif
            </span>
        </div>

        {{-- Scrim Bawah dengan Judul dan Metadata Kontras Tinggi --}}
        <div class="pointer-events-none absolute inset-x-0 bottom-0 z-10 bg-gradient-to-t from-strong/92 via-strong/70 to-transparent px-3 pb-3 pt-10 text-primary-foreground">
            <a
                href="{{ route($prefix . '.contents.show', $content) }}"
                class="pointer-events-auto block text-[13px] font-semibold leading-snug line-clamp-2 hover:underline focus:outline-none"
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
            <x-heroicon-o-arrow-right class="size-3.5" aria-hidden="true" />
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
                <button
                    type="button"
                    data-single-publish-btn
                    data-content-id="{{ $content->id }}"
                    data-content-title="{{ $content->title }}"
                    class="rounded-control bg-primary-700 px-2.5 py-1 font-medium text-primary-foreground transition hover:bg-primary-800"
                >
                    {{ $pubStatus === 'failed' ? 'Coba lagi' : 'Publikasi' }}
                </button>
            @elseif ($canSubmit)
                <form method="POST" action="{{ route($prefix . '.contents.submit', $content) }}" class="inline">
                    @csrf
                    <button type="submit" class="rounded-control bg-primary-700 px-2.5 py-1 font-medium text-primary-foreground transition hover:bg-primary-800">
                        Kirim
                    </button>
                </form>
            @endif

            <a
                href="{{ $instagramUrl ?? '#' }}"
                target="_blank"
                rel="noopener noreferrer"
                data-open-instagram-link
                title="Buka di Instagram"
                aria-label="Buka di Instagram"
                @if (! $instagramUrl) hidden @endif
                @class([
                    'h-7 w-7 items-center justify-center rounded-control border border-line-200 bg-surface text-navy-900 transition hover:border-primary-600 hover:text-primary-700',
                    'inline-flex' => (bool) $instagramUrl,
                    'hidden' => ! $instagramUrl,
                ])
            >
                <x-heroicon-o-arrow-top-right-on-square class="size-3.5 shrink-0" aria-hidden="true" />
                <span class="sr-only">Buka di Instagram</span>
            </a>

            @if ($canDelete)
                <button
                    type="button"
                    data-single-delete-btn
                    data-delete-url="{{ route($prefix . '.contents.destroy', $content) }}"
                    data-delete-title="{{ $content->title }}"
                    title="Hapus konten"
                    aria-label="Hapus konten {{ $content->title }}"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-control text-soft-400 transition hover:bg-danger-50 hover:text-danger-700"
                >
                    <x-heroicon-o-trash class="size-4" aria-hidden="true" />
                </button>
            @endif
        </div>
    </div>
</article>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-card-carousel]').forEach((carousel) => {
                const slides = Array.from(carousel.querySelectorAll('[data-card-slide]'));
                const prevBtn = carousel.querySelector('[data-card-prev]');
                const nextBtn = carousel.querySelector('[data-card-next]');
                const counter = carousel.querySelector('[data-card-counter]');

                if (slides.length <= 1) return;

                let activeIndex = 0;

                const showSlide = (nextIndex) => {
                    activeIndex = (nextIndex + slides.length) % slides.length;

                    slides.forEach((slide, idx) => {
                        const isCurrent = idx === activeIndex;
                        slide.classList.toggle('hidden', !isCurrent);

                        if (!isCurrent) {
                            const video = slide.querySelector('video');
                            if (video) video.pause();
                        }
                    });

                    if (counter) {
                        counter.textContent = `(${activeIndex + 1}/${slides.length})`;
                    }
                };

                prevBtn?.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    showSlide(activeIndex - 1);
                });

                nextBtn?.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    showSlide(activeIndex + 1);
                });
            });
        });
    </script>
@endonce
