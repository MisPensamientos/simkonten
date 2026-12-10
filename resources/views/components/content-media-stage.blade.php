@props([
    'content',
    'files' => collect(),
    'canUpload' => false,
    'showCaption' => true,
    'compact' => false,
])

@php
    $prefix = 'admin';
    $typeSlug = strtolower((string) ($content->contentType?->slug ?? 'single_image'));
    $typeLabel = $content->contentType?->name ?? 'Single Image';
    $ratioLabel = $content->aspectRatioLabel();
    $aspectClass = $content->aspectRatioClass();
    $isVertical = $aspectClass === 'aspect-[9/16]';
    $stageFiles = $files->values();
    $slideCount = $stageFiles->count();
    $firstFile = $stageFiles->first();
    $accountName = $content->creator?->name ?? 'SIMKONTEN';
    $accountHandle = \Illuminate\Support\Str::slug($accountName, '_') ?: 'simkonten';
    $accountInitials = collect(preg_split('/\s+/', trim($accountName)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
        ->implode('') ?: 'IG';
@endphp

<section
    data-media-stage
    data-instagram-preview
    tabindex="0"
    aria-label="Pratinjau Instagram {{ $content->title }}"
    class="overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface focus:outline-none focus:ring-2 focus:ring-primary-600/30"
>
    {{-- Header Panel Pratinjau Instagram --}}
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-100 px-4 py-3">
        <div class="flex items-center gap-2">
            <span class="text-[12px] font-semibold text-navy-900">Pratinjau Instagram</span>
            <x-ui.badge tone="neutral">{{ $typeLabel }}</x-ui.badge>
            <span class="rounded-pill border border-line-100 bg-canvas-100 px-2 py-0.5 text-[10px] font-medium tabular-nums text-soft-600">{{ $ratioLabel }}</span>
        </div>

        <div class="flex items-center gap-2">
            @if ($slideCount > 0)
                <div data-stage-zoom-controls @class(['inline-flex items-center gap-1 rounded-control border border-line-200 bg-canvas-50 p-0.5', 'hidden' => ! ($firstFile && $firstFile->isImage())])>
                    <button type="button" data-stage-zoom-out aria-label="Perkecil preview" class="inline-flex h-6 w-6 items-center justify-center rounded-[5px] text-xs font-semibold text-navy-900 transition hover:bg-canvas-200">−</button>
                    <span data-stage-zoom-label class="min-w-[38px] text-center text-[11px] font-medium tabular-nums text-navy-900">100%</span>
                    <button type="button" data-stage-zoom-in aria-label="Perbesar preview" class="inline-flex h-6 w-6 items-center justify-center rounded-[5px] text-xs font-semibold text-navy-900 transition hover:bg-canvas-200">+</button>
                    <button type="button" data-stage-zoom-reset aria-label="Reset zoom" class="hidden h-6 items-center rounded-[5px] px-1.5 text-[10px] font-medium text-primary-700 transition hover:bg-canvas-200">Reset</button>
                </div>
            @endif

            @if ($slideCount === 1 && $firstFile)
                <span class="text-[11px] tabular-nums text-soft-500">v{{ $firstFile->version }}</span>
            @endif
        </div>
    </div>

    {{-- Bingkai Mockup Instagram --}}
    <div class="bg-canvas-100 {{ $compact ? 'p-3' : 'p-3.5 sm:p-5' }}">
        <div class="mx-auto w-full overflow-hidden rounded-surface border border-line-200 bg-surface shadow-surface {{ $isVertical ? 'max-w-[320px]' : 'max-w-[380px]' }}">
            {{-- Header Akun Instagram --}}
            <div class="flex items-center justify-between border-b border-line-100 px-3 py-2.5">
                <div class="flex min-w-0 items-center gap-2.5">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary-100 text-[11px] font-semibold text-primary-800">
                        {{ $accountInitials }}
                    </span>
                    <div class="min-w-0 leading-tight">
                        <p class="truncate text-[12px] font-semibold text-navy-900">{{ $accountHandle }}</p>
                        <p class="truncate text-[10px] text-soft-500">{{ $typeLabel }} · {{ $ratioLabel }}</p>
                    </div>
                </div>
                <x-heroicon-o-ellipsis-horizontal class="size-4 shrink-0 text-soft-500" aria-hidden="true" />
            </div>

            {{-- Kanvas Media Instagram --}}
            @if ($slideCount > 0)
                <div class="relative w-full overflow-hidden bg-strong {{ $aspectClass }} {{ $isVertical ? 'max-h-[64vh]' : '' }}">
                    @foreach ($stageFiles as $index => $file)
                        <div
                            data-stage-slide="{{ $index }}"
                            data-is-image="{{ $file->isImage() ? '1' : '0' }}"
                            data-is-video="{{ $file->isVideo() ? '1' : '0' }}"
                            data-file-name="{{ $file->file_name }}"
                            data-file-meta="v{{ $file->version }} · {{ number_format($file->file_size / 1024, 1) }} KB"
                            data-download-url="{{ route($prefix . '.contents.files.download', [$content, $file]) }}"
                            @class(['h-full w-full select-none overflow-hidden', 'hidden' => $index !== 0])
                        >
                            @if ($file->isImage())
                                <img
                                    data-stage-zoom-img
                                    draggable="false"
                                    src="{{ $file->previewUrl() }}"
                                    alt="{{ $content->title }} - {{ $file->file_name }}"
                                    class="h-full w-full select-none bg-canvas-200 object-cover transition-transform duration-100 ease-out"
                                />
                            @elseif ($file->isVideo())
                                <video
                                    src="{{ $file->previewUrl() }}"
                                    @if ($file->coverUrl()) poster="{{ $file->coverUrl() }}" @endif
                                    controls
                                    playsinline
                                    preload="metadata"
                                    class="h-full w-full bg-strong object-cover"
                                ></video>
                            @else
                                <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-canvas-100 px-6 text-center text-soft-500">
                                    <x-heroicon-o-document class="size-9 text-soft-500" aria-hidden="true" />
                                    <p class="max-w-full truncate text-[13px] font-medium text-navy-900">{{ $file->file_name }}</p>
                                    <p class="text-[11px] text-soft-500">Preview tidak tersedia untuk format {{ $file->file_type }}.</p>
                                </div>
                            @endif
                        </div>
                    @endforeach

                    {{-- Counter Slide di Sudut Kanan Atas --}}
                    @if ($slideCount > 1)
                        <span
                            data-stage-counter
                            class="pointer-events-none absolute right-2.5 top-2.5 z-10 rounded-pill bg-strong/75 px-2.5 py-0.5 text-[11px] font-medium tabular-nums text-primary-foreground"
                        >
                            1 / {{ $slideCount }}
                        </span>

                        {{-- Tombol Prev/Next diposisikan di atas area kontrol video --}}
                        <button
                            type="button"
                            data-stage-prev
                            aria-label="Slide sebelumnya"
                            class="absolute left-2 top-[42%] z-10 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-strong/75 text-primary-foreground transition hover:bg-strong focus-visible:ring-2 focus-visible:ring-primary-600"
                        >
                            <x-heroicon-o-chevron-left class="size-4" aria-hidden="true" />
                        </button>
                        <button
                            type="button"
                            data-stage-next
                            aria-label="Slide berikutnya"
                            class="absolute right-2 top-[42%] z-10 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-strong/75 text-primary-foreground transition hover:bg-strong focus-visible:ring-2 focus-visible:ring-primary-600"
                        >
                            <x-heroicon-o-chevron-right class="size-4" aria-hidden="true" />
                        </button>
                    @endif
                </div>
            @else
                <div class="flex flex-col items-center justify-center bg-canvas-50 px-6 py-14 text-center {{ $aspectClass }}">
                    <x-heroicon-o-photo class="size-9 text-soft-500" aria-hidden="true" />
                    <p class="mt-3 text-[13px] font-medium text-navy-900">Belum ada media yang diunggah</p>
                    <p class="mt-1 text-[12px] text-soft-500">Unggah materi agar pratinjau Instagram tampil di sini.</p>
                </div>
            @endif

            {{-- Footer Aksi Instagram + Dot Indikator + Caption --}}
            <div class="space-y-2 border-t border-line-100 px-3 py-2.5">
                <div class="relative flex items-center justify-between text-navy-900">
                    <div class="flex items-center gap-3">
                        <x-heroicon-o-heart class="size-4" aria-hidden="true" />
                        <x-heroicon-o-chat-bubble-oval-left class="size-4" aria-hidden="true" />
                        <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                    </div>

                    @if ($slideCount > 1)
                        <div class="flex items-center gap-1" aria-hidden="true">
                            @foreach ($stageFiles as $index => $file)
                                <span
                                    data-stage-dot="{{ $index }}"
                                    @class([
                                        'h-1.5 rounded-full transition-all',
                                        'w-3 bg-primary-700' => $index === 0,
                                        'w-1.5 bg-line-300' => $index !== 0,
                                    ])
                                ></span>
                            @endforeach
                        </div>
                    @endif

                    <x-heroicon-o-bookmark class="size-4" aria-hidden="true" />
                </div>

                @if ($showCaption)
                    <div class="space-y-1 text-[12px] leading-relaxed">
                        <p class="text-navy-900">
                            <span class="font-semibold">{{ $accountHandle }}</span>
                            <span class="whitespace-pre-line text-navy-800">{{ \Illuminate\Support\Str::limit($content->caption ?: $content->title, 180) }}</span>
                        </p>
                        @if ($content->hashtags)
                            <p class="truncate text-[11px] font-medium text-primary-700">{{ $content->hashtags }}</p>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- Strip Thumbnail untuk Carousel / Campuran Foto & Video --}}
        @if ($slideCount > 1)
            <div class="mx-auto mt-3 flex w-full items-center gap-2 overflow-x-auto pb-1 {{ $isVertical ? 'max-w-[320px]' : 'max-w-[380px]' }}">
                @foreach ($stageFiles as $index => $file)
                    <button
                        type="button"
                        data-stage-thumb="{{ $index }}"
                        aria-label="Pilih slide {{ $index + 1 }}: {{ $file->file_name }}"
                        aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"
                        @class([
                            'relative h-14 w-14 shrink-0 overflow-hidden rounded-control border transition focus-visible:ring-2 focus-visible:ring-primary-600',
                            'border-primary-600 ring-2 ring-primary-600/30' => $index === 0,
                            'border-line-200 opacity-75 hover:opacity-100' => $index !== 0,
                        ])
                    >
                        @if ($file->isImage())
                            <img src="{{ $file->previewUrl() }}" alt="" loading="lazy" class="h-full w-full object-cover" />
                        @elseif ($file->isVideo())
                            <div class="relative flex h-full w-full items-center justify-center bg-strong text-primary-foreground">
                                @if ($file->coverUrl())
                                    <img src="{{ $file->coverUrl() }}" alt="" loading="lazy" class="h-full w-full object-cover opacity-85" />
                                @endif
                                <x-heroicon-s-play class="absolute size-4 drop-shadow" aria-hidden="true" />
                                <span class="absolute bottom-0.5 right-0.5 rounded-[3px] bg-strong/80 px-1 text-[9px] font-semibold">VID</span>
                            </div>
                        @else
                            <div class="flex h-full w-full items-center justify-center bg-canvas-200 text-[10px] font-medium text-soft-500">
                                v{{ $file->version }}
                            </div>
                        @endif
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Bar Metadata Media Aktif --}}
    @if ($firstFile)
        <div class="flex items-center justify-between gap-3 border-t border-line-100 bg-surface px-4 py-2.5">
            <p data-stage-filename class="min-w-0 flex-1 truncate text-[12px] font-medium text-navy-900">{{ $firstFile->file_name }}</p>
            <p data-stage-filemeta class="shrink-0 text-[11px] tabular-nums text-soft-500">
                v{{ $firstFile->version }} · {{ number_format($firstFile->file_size / 1024, 1) }} KB
            </p>
        </div>
    @endif
</section>

@if ($slideCount > 0)
    @once
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('[data-media-stage]').forEach((stage) => {
                    const slides = Array.from(stage.querySelectorAll('[data-stage-slide]'));
                    const thumbs = Array.from(stage.querySelectorAll('[data-stage-thumb]'));
                    const dots = Array.from(stage.querySelectorAll('[data-stage-dot]'));
                    const counter = stage.querySelector('[data-stage-counter]');
                    const filenameEl = stage.querySelector('[data-stage-filename]');
                    const filemetaEl = stage.querySelector('[data-stage-filemeta]');
                    const prevBtn = stage.querySelector('[data-stage-prev]');
                    const nextBtn = stage.querySelector('[data-stage-next]');

                    const zoomControls = stage.querySelector('[data-stage-zoom-controls]');
                    const zoomInBtn = stage.querySelector('[data-stage-zoom-in]');
                    const zoomOutBtn = stage.querySelector('[data-stage-zoom-out]');
                    const zoomResetBtn = stage.querySelector('[data-stage-zoom-reset]');
                    const zoomLabel = stage.querySelector('[data-stage-zoom-label]');

                    let activeIndex = 0;
                    let zoom = 1;
                    let panX = 0;
                    let panY = 0;
                    let dragging = false;
                    let dragStartX = 0;
                    let dragStartY = 0;
                    let startPanX = 0;
                    let startPanY = 0;

                    const getActiveSlide = () => slides[activeIndex];
                    const getActiveImg = () => getActiveSlide()?.querySelector('[data-stage-zoom-img]');

                    const applyZoomTransform = () => {
                        const slide = getActiveSlide();
                        const img = getActiveImg();
                        const isImage = slide?.dataset.isImage === '1';

                        if (zoomControls) {
                            zoomControls.classList.toggle('hidden', !isImage);
                        }

                        if (!slide || !img || !isImage) return;

                        const maxX = Math.max(0, (slide.clientWidth * (zoom - 1)) / 2);
                        const maxY = Math.max(0, (slide.clientHeight * (zoom - 1)) / 2);
                        panX = Math.max(-maxX, Math.min(maxX, panX));
                        panY = Math.max(-maxY, Math.min(maxY, panY));

                        img.style.transform = `translate(${panX}px, ${panY}px) scale(${zoom})`;
                        slide.classList.toggle('cursor-grab', zoom > 1 && !dragging);
                        slide.classList.toggle('cursor-grabbing', zoom > 1 && dragging);
                        slide.classList.toggle('touch-none', zoom > 1);

                        if (zoomLabel) zoomLabel.textContent = `${Math.round(zoom * 100)}%`;
                        if (zoomResetBtn) {
                            zoomResetBtn.classList.toggle('hidden', zoom <= 1 && panX === 0 && panY === 0);
                            zoomResetBtn.classList.toggle('inline-flex', zoom > 1 || panX !== 0 || panY !== 0);
                        }
                    };

                    const resetZoom = () => {
                        zoom = 1;
                        panX = 0;
                        panY = 0;
                        dragging = false;
                        applyZoomTransform();
                    };

                    const setZoom = (nextZoom) => {
                        zoom = Math.max(1, Math.min(3, Math.round(nextZoom * 100) / 100));
                        if (zoom === 1) {
                            panX = 0;
                            panY = 0;
                        }
                        applyZoomTransform();
                    };

                    zoomInBtn?.addEventListener('click', () => setZoom(zoom + 0.25));
                    zoomOutBtn?.addEventListener('click', () => setZoom(zoom - 0.25));
                    zoomResetBtn?.addEventListener('click', resetZoom);

                    slides.forEach((slide) => {
                        slide.addEventListener('pointerdown', (event) => {
                            if (slide.dataset.isImage !== '1' || zoom <= 1) return;
                            dragging = true;
                            dragStartX = event.clientX;
                            dragStartY = event.clientY;
                            startPanX = panX;
                            startPanY = panY;
                            slide.setPointerCapture(event.pointerId);
                            applyZoomTransform();
                        });

                        slide.addEventListener('pointermove', (event) => {
                            if (!dragging) return;
                            panX = startPanX + (event.clientX - dragStartX);
                            panY = startPanY + (event.clientY - dragStartY);
                            applyZoomTransform();
                        });

                        const stopDrag = () => {
                            if (!dragging) return;
                            dragging = false;
                            applyZoomTransform();
                        };

                        slide.addEventListener('pointerup', stopDrag);
                        slide.addEventListener('pointercancel', stopDrag);

                        slide.addEventListener('wheel', (event) => {
                            if (slide.dataset.isImage !== '1') return;
                            if (!event.ctrlKey && zoom <= 1 && event.deltaY > 0) return;
                            event.preventDefault();
                            setZoom(zoom + (event.deltaY < 0 ? 0.15 : -0.15));
                        }, { passive: false });
                    });

                    if (slides.length > 1) {
                        const showSlide = (nextIndex) => {
                            resetZoom();
                            activeIndex = (nextIndex + slides.length) % slides.length;

                            slides.forEach((slide, idx) => {
                                const isCurrent = idx === activeIndex;
                                slide.classList.toggle('hidden', !isCurrent);

                                if (!isCurrent) {
                                    const video = slide.querySelector('video');
                                    if (video) video.pause();
                                }
                            });

                            thumbs.forEach((thumb, idx) => {
                                const isCurrent = idx === activeIndex;
                                thumb.setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
                                thumb.classList.toggle('border-primary-600', isCurrent);
                                thumb.classList.toggle('ring-2', isCurrent);
                                thumb.classList.toggle('ring-primary-600/30', isCurrent);
                                thumb.classList.toggle('border-line-200', !isCurrent);
                                thumb.classList.toggle('opacity-75', !isCurrent);
                            });

                            dots.forEach((dot, idx) => {
                                const isCurrent = idx === activeIndex;
                                dot.classList.toggle('w-3', isCurrent);
                                dot.classList.toggle('bg-primary-700', isCurrent);
                                dot.classList.toggle('w-1.5', !isCurrent);
                                dot.classList.toggle('bg-line-300', !isCurrent);
                            });

                            if (counter) counter.textContent = `${activeIndex + 1} / ${slides.length}`;

                            const current = slides[activeIndex];
                            if (current && filenameEl) filenameEl.textContent = current.dataset.fileName || '';
                            if (current && filemetaEl) filemetaEl.textContent = current.dataset.fileMeta || '';
                            applyZoomTransform();
                        };

                        prevBtn?.addEventListener('click', () => showSlide(activeIndex - 1));
                        nextBtn?.addEventListener('click', () => showSlide(activeIndex + 1));
                        thumbs.forEach((thumb, idx) => thumb.addEventListener('click', () => showSlide(idx)));

                        stage.addEventListener('keydown', (event) => {
                            if (event.target instanceof HTMLVideoElement) return;
                            if (event.key === 'ArrowLeft') {
                                event.preventDefault();
                                showSlide(activeIndex - 1);
                            } else if (event.key === 'ArrowRight') {
                                event.preventDefault();
                                showSlide(activeIndex + 1);
                            }
                        });
                    }

                    applyZoomTransform();
                });
            });
        </script>
    @endonce
@endif
