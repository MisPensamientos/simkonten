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
    class="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-line-200/80 bg-surface shadow-surface transition duration-200 hover:-translate-y-0.5 hover:border-line-300 hover:shadow-md focus-within:ring-2 focus-within:ring-primary-600/40"
>
    {{-- Bingkai Media 1:1 Bersih (tanpa scrim gelap & tanpa native video controls) --}}
    <div
        @if ($hasCarouselControls) data-card-carousel @endif
        class="relative aspect-square w-full overflow-hidden bg-canvas-100"
    >
        @if ($hasCarouselControls)
            @foreach ($carouselFiles as $index => $slideFile)
                <a
                    href="{{ route($prefix . '.contents.show', $content) }}"
                    data-card-slide="{{ $index }}"
                    aria-label="Buka detail {{ $content->title }}"
                    @class(['block h-full w-full', 'hidden' => $index !== 0])
                >
                    @if ($slideFile->isImage())
                        <img
                            src="{{ $slideFile->previewUrl() }}"
                            alt="{{ $content->title }} - slide {{ $index + 1 }}"
                            loading="lazy"
                            class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                        />
                    @elseif ($slideFile->isVideo())
                        <div class="relative flex h-full w-full items-center justify-center bg-gradient-to-br from-primary-900/90 via-strong to-strong">
                            <video
                                data-card-video="{{ $slideFile->id }}"
                                src="{{ $slideFile->previewUrl() }}?v={{ $slideFile->file_size }}"
                                @if ($slideFile->coverUrl()) poster="{{ $slideFile->coverUrl() }}?v={{ md5((string) $slideFile->cover_path) }}" @endif
                                muted
                                playsinline
                                preload="metadata"
                                class="pointer-events-none h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                            ></video>
                            <span class="pointer-events-none absolute flex h-11 w-11 items-center justify-center rounded-full border border-white/25 bg-strong/55 text-white shadow-md backdrop-blur-md transition duration-200 group-hover:scale-105 group-hover:bg-primary-700/85">
                                <x-heroicon-s-play class="ml-0.5 size-5" aria-hidden="true" />
                            </span>
                        </div>
                    @else
                        <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-canvas-100 px-4 text-center text-soft-400">
                            <x-heroicon-o-photo class="size-8" aria-hidden="true" />
                            <span class="text-[11px] font-medium text-soft-500">{{ $slideFile->file_name }}</span>
                        </div>
                    @endif
                </a>
            @endforeach

            {{-- Tombol Navigasi Carousel (< dan >) muncul halus saat hover --}}
            <button
                type="button"
                data-card-prev
                aria-label="Slide sebelumnya"
                class="absolute left-2.5 top-1/2 z-20 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full border border-white/20 bg-strong/65 text-white opacity-0 shadow-sm backdrop-blur-md transition duration-150 hover:bg-strong focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-primary-600 group-hover:opacity-100"
            >
                <x-heroicon-o-chevron-left class="size-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                data-card-next
                aria-label="Slide berikutnya"
                class="absolute right-2.5 top-1/2 z-20 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full border border-white/20 bg-strong/65 text-white opacity-0 shadow-sm backdrop-blur-md transition duration-150 hover:bg-strong focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-primary-600 group-hover:opacity-100"
            >
                <x-heroicon-o-chevron-right class="size-4" aria-hidden="true" />
            </button>
        @elseif ($latestFile && $latestFile->isImage())
            <a href="{{ route($prefix . '.contents.show', $content) }}" aria-label="Buka detail {{ $content->title }}" class="block h-full w-full">
                <img
                    src="{{ $latestFile->previewUrl() }}"
                    alt="{{ $content->title }}"
                    loading="lazy"
                    class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                />
            </a>
        @elseif ($latestFile && $latestFile->isVideo())
            <a href="{{ route($prefix . '.contents.show', $content) }}" aria-label="Buka detail {{ $content->title }}" class="relative flex h-full w-full items-center justify-center bg-gradient-to-br from-primary-900/90 via-strong to-strong">
                <video
                    data-card-video="{{ $latestFile->id }}"
                    src="{{ $latestFile->previewUrl() }}?v={{ $latestFile->file_size }}"
                    @if ($latestFile->coverUrl()) poster="{{ $latestFile->coverUrl() }}?v={{ md5((string) $latestFile->cover_path) }}" @endif
                    muted
                    playsinline
                    preload="metadata"
                    class="pointer-events-none h-full w-full object-cover transition duration-300 group-hover:scale-[1.03]"
                ></video>
                <span class="pointer-events-none absolute flex h-11 w-11 items-center justify-center rounded-full border border-white/25 bg-strong/55 text-white shadow-md backdrop-blur-md transition duration-200 group-hover:scale-105 group-hover:bg-primary-700/85">
                    <x-heroicon-s-play class="ml-0.5 size-5" aria-hidden="true" />
                </span>
            </a>
        @else
            <a href="{{ route($prefix . '.contents.show', $content) }}" class="flex h-full w-full flex-col items-center justify-center gap-2 bg-gradient-to-br from-canvas-100 to-canvas-200/70 px-4 text-center text-soft-400 transition hover:text-primary-700">
                @if ($isVideoType)
                    <x-heroicon-o-film class="size-8" aria-hidden="true" />
                @else
                    <x-heroicon-o-photo class="size-8" aria-hidden="true" />
                @endif
                <span class="text-[11px] font-medium text-soft-500">Belum ada media</span>
            </a>
        @endif

        {{-- Overlay Atas Minimalis: Checkbox (muncul saat hover/terpilih) & Pill Jenis/Rasio Frosted Glass --}}
        <div class="pointer-events-none absolute inset-x-2.5 top-2.5 z-10 flex items-start justify-between gap-2">
            <div>
                @if ($canDelete)
                    <label class="pointer-events-auto inline-flex h-6 w-6 cursor-pointer items-center justify-center rounded-control border border-white/30 bg-surface/90 opacity-0 shadow-sm backdrop-blur-md transition duration-150 hover:border-primary-600 group-hover:opacity-100 has-[:checked]:opacity-100 has-[:focus-visible]:opacity-100">
                        <input
                            type="checkbox"
                            data-content-select
                            value="{{ $content->id }}"
                            aria-label="Pilih konten {{ $content->title }}"
                            class="h-3.5 w-3.5 cursor-pointer rounded border-line-300 text-primary-700 accent-primary-700 focus:ring-0"
                        />
                    </label>
                @endif
            </div>

            <span
                title="{{ $typeLabel }} {{ $ratioLabel }}"
                class="inline-flex items-center gap-1 rounded-pill border border-white/15 bg-strong/60 px-2 py-0.5 text-[10px] font-medium text-white backdrop-blur-md"
            >
                @if ($isCarousel)
                    <x-heroicon-o-square-2-stack class="size-3" aria-hidden="true" />
                @elseif ($isVideoType)
                    <x-heroicon-s-play class="size-2.5" aria-hidden="true" />
                @else
                    <x-heroicon-o-photo class="size-3" aria-hidden="true" />
                @endif
                <span class="sr-only">{{ $typeLabel }}</span>
                <span>{{ $ratioLabel }}</span>
                @if ($hasCarouselControls)
                    <span data-card-counter class="tabular-nums opacity-85">1/{{ $carouselFiles->count() }}</span>
                @elseif ($filesCount > 1)
                    <span class="tabular-nums opacity-85">{{ $filesCount }}</span>
                @endif
            </span>
        </div>
    </div>

    {{-- Body Kartu Bersih di Bawah Media --}}
    <div class="flex flex-1 flex-col justify-between gap-3 p-3.5">
        <div class="space-y-2">
            {{-- Baris 1: Status Pill & Waktu Jadwal --}}
            <div class="flex items-center justify-between gap-2">
                <span data-card-status-slot class="inline-flex items-center">
                    @if ($pubStatus === 'pending')
                        <span class="inline-flex items-center gap-1 rounded-pill border border-warning-200 bg-warning-50 px-2 py-0.5 text-[10px] font-semibold text-warning-700">
                            <x-heroicon-o-clock class="size-3 animate-pulse" aria-hidden="true" />
                            <span>Antrean</span>
                        </span>
                    @elseif ($pubStatus === 'processing')
                        <span class="inline-flex items-center gap-1 rounded-pill border border-primary-200 bg-primary-50 px-2 py-0.5 text-[10px] font-semibold text-primary-800">
                            <x-heroicon-o-arrow-path class="size-3 animate-spin" aria-hidden="true" />
                            <span>Mengirim</span>
                        </span>
                    @elseif ($pubStatus === 'failed')
                        <span title="{{ $latestPub?->last_error ?: 'Publikasi gagal' }}" class="inline-flex items-center gap-1 rounded-pill border border-danger-200 bg-danger-50 px-2 py-0.5 text-[10px] font-semibold text-danger-700">
                            <x-heroicon-o-exclamation-triangle class="size-3" aria-hidden="true" />
                            <span>Gagal</span>
                        </span>
                    @else
                        <x-status-badge :status="$content->status" />
                    @endif
                </span>

                <span class="shrink-0 text-[11px] tabular-nums text-soft-500">
                    @if ($content->scheduled_at)
                        {{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'd M, H:i') }}
                    @else
                        Belum terjadwal
                    @endif
                </span>
            </div>

            {{-- Baris 2: Judul (klik langsung ke Detail) --}}
            <a
                href="{{ route($prefix . '.contents.show', $content) }}"
                class="block text-[13.5px] font-semibold leading-snug text-navy-900 line-clamp-2 transition hover:text-primary-700 focus:outline-none"
            >
                {{ $content->title }}
            </a>
        </div>

        {{-- Baris 3: Kreator & Aksi Kontekstual --}}
        <div class="flex items-center justify-between gap-2 border-t border-line-100/80 pt-2.5 text-[12px]">
            <span class="truncate text-[11.5px] text-soft-500">{{ $content->creator?->name ?? 'Admin' }}</span>

            <div class="flex shrink-0 items-center gap-1">
                @if ($canEdit)
                    <a
                        href="{{ route($prefix . '.contents.edit', $content) }}"
                        class="rounded-control px-2 py-1 text-[11.5px] font-medium text-soft-600 transition hover:bg-canvas-100 hover:text-navy-900"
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
                        class="rounded-control bg-primary-700 px-2.5 py-1 text-[11.5px] font-medium text-primary-foreground transition hover:bg-primary-800"
                    >
                        {{ $pubStatus === 'failed' ? 'Coba lagi' : 'Publikasi' }}
                    </button>
                @elseif ($canSubmit)
                    <form method="POST" action="{{ route($prefix . '.contents.submit', $content) }}" class="inline">
                        @csrf
                        <button type="submit" class="rounded-control bg-primary-700 px-2.5 py-1 text-[11.5px] font-medium text-primary-foreground transition hover:bg-primary-800">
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
                        <x-heroicon-o-trash class="size-3.5" aria-hidden="true" />
                    </button>
                @endif
            </div>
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
                        counter.textContent = `${activeIndex + 1}/${slides.length}`;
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
