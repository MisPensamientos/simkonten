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
    $canPublish = $isAdmin && $content->status === 'APPROVED';
@endphp

<article data-content-card="{{ $content->id }}" class="group relative flex h-full flex-col overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface transition duration-150 hover:-translate-y-0.5 hover:border-line-300 focus-within:ring-2 focus-within:ring-primary-600/40">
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
                        <div class="h-full w-full bg-strong pb-[4.25rem]">
                            <video
                                src="{{ $slideFile->previewUrl() }}"
                                @if ($slideFile->coverUrl()) poster="{{ $slideFile->coverUrl() }}" @endif
                                controls
                                playsinline
                                preload="metadata"
                                class="h-full w-full object-cover"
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
            <div class="h-full w-full bg-strong pb-[4.25rem]">
                <video
                    src="{{ $latestFile->previewUrl() }}"
                    @if ($latestFile->coverUrl()) poster="{{ $latestFile->coverUrl() }}" @endif
                    controls
                    playsinline
                    preload="metadata"
                    class="h-full w-full object-cover"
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
                <x-status-badge :status="$content->status" class="shadow-surface" />
            </div>

            <span class="inline-flex items-center gap-1 rounded-control border border-line-200 bg-surface/95 px-2 py-0.5 text-[11px] font-semibold text-navy-900 shadow-surface backdrop-blur-xs">
                @if ($isCarousel)
                    <x-heroicon-o-square-2-stack class="size-3.5 text-primary-700" aria-hidden="true" />
                @elseif ($isVideoType)
                    <x-heroicon-s-play class="size-3 text-primary-700" aria-hidden="true" />
                @else
                    <x-heroicon-o-photo class="size-3.5 text-primary-700" aria-hidden="true" />
                @endif
                <span>{{ $typeLabel }}</span>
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
            @endif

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
