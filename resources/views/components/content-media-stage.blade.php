@props(['content', 'files' => collect(), 'canUpload' => false])

@php
    $prefix = 'admin';
    $typeSlug = strtolower((string) ($content->contentType?->slug ?? 'single_image'));
    $typeLabel = $content->contentType?->name ?? 'Single Image';
    $aspectClass = $content->aspectRatioClass();
    $isVertical = $aspectClass === 'aspect-[9/16]';
    $stageFiles = $files->values();
    $slideCount = $stageFiles->count();
    $firstFile = $stageFiles->first();
@endphp

<section
    data-media-stage
    tabindex="0"
    aria-label="Preview media {{ $content->title }}"
    class="overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface focus:outline-none focus:ring-2 focus:ring-primary-600/30"
>
    {{-- Header Panggung Media --}}
    <div class="flex items-center justify-between gap-2 border-b border-line-100 px-4 py-3">
        <div class="flex items-center gap-2">
            <span class="text-[12px] font-semibold text-navy-900">Preview media</span>
            <x-ui.badge tone="neutral">{{ $typeLabel }}</x-ui.badge>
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

            @if ($slideCount > 1)
                <span data-stage-counter class="rounded-control bg-canvas-100 px-2 py-0.5 text-[11px] font-medium tabular-nums text-soft-500">
                    1 / {{ $slideCount }}
                </span>
            @elseif ($firstFile)
                <span class="text-[11px] tabular-nums text-soft-400">v{{ $firstFile->version }}</span>
            @endif
        </div>
    </div>

    {{-- Kanvas Media Utama --}}
    <div class="relative bg-canvas-100 p-3 sm:p-4">
        @if ($slideCount > 0)
            <div class="relative mx-auto w-full overflow-hidden rounded-control border border-line-100 bg-canvas-200 {{ $aspectClass }} {{ $isVertical ? 'max-h-[70vh] max-w-[360px]' : '' }}">
                @foreach ($stageFiles as $index => $file)
                    <div
                        data-stage-slide="{{ $index }}"
                        data-is-image="{{ $file->isImage() ? '1' : '0' }}"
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
                                class="h-full w-full select-none object-contain transition-transform duration-100 ease-out"
                            />
                        @elseif ($file->isVideo())
                            <video
                                src="{{ $file->previewUrl() }}"
                                controls
                                playsinline
                                preload="metadata"
                                class="h-full w-full object-contain"
                            ></video>
                        @else
                            <div class="flex h-full w-full flex-col items-center justify-center gap-2 px-6 text-center text-soft-500">
                                {{-- Heroicons: document --}}
                                <svg aria-hidden="true" class="h-10 w-10 text-soft-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                <p class="max-w-full truncate text-[13px] font-medium text-navy-900">{{ $file->file_name }}</p>
                                <p class="text-[11px] text-soft-400">Preview tidak tersedia untuk format {{ $file->file_type }}.</p>
                            </div>
                        @endif
                    </div>
                @endforeach

                @if ($slideCount > 1)
                    <button
                        type="button"
                        data-stage-prev
                        aria-label="Media sebelumnya"
                        class="absolute left-2 top-1/2 z-10 inline-flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-pill bg-strong/80 text-sidebar-foreground transition hover:bg-strong focus:outline-none focus:ring-2 focus:ring-primary-600"
                    >
                        {{-- Heroicons: chevron-left --}}
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                        </svg>
                    </button>
                    <button
                        type="button"
                        data-stage-next
                        aria-label="Media berikutnya"
                        class="absolute right-2 top-1/2 z-10 inline-flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-pill bg-strong/80 text-sidebar-foreground transition hover:bg-strong focus:outline-none focus:ring-2 focus:ring-primary-600"
                    >
                        {{-- Heroicons: chevron-right --}}
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                        </svg>
                    </button>
                @endif
            </div>

            {{-- Strip Thumbnail untuk Carousel / Banyak Versi --}}
            @if ($slideCount > 1)
                <div class="mt-3 flex items-center gap-2 overflow-x-auto pb-1">
                    @foreach ($stageFiles as $index => $file)
                        <button
                            type="button"
                            data-stage-thumb="{{ $index }}"
                            aria-label="Pilih media {{ $index + 1 }}: {{ $file->file_name }}"
                            aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"
                            @class([
                                'relative h-14 w-14 shrink-0 overflow-hidden rounded-control border transition focus:outline-none focus:ring-2 focus:ring-primary-600',
                                'border-primary-600 ring-2 ring-primary-600/30' => $index === 0,
                                'border-line-200 opacity-75 hover:opacity-100' => $index !== 0,
                            ])
                        >
                            @if ($file->isImage())
                                <img src="{{ $file->previewUrl() }}" alt="" loading="lazy" class="h-full w-full object-cover" />
                            @elseif ($file->isVideo())
                                <div class="flex h-full w-full items-center justify-center bg-strong text-sidebar-foreground">
                                    <svg aria-hidden="true" class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                                        <path fill-rule="evenodd" d="M4.5 5.653c0-1.427 1.529-2.33 2.779-1.643l11.54 6.347c1.295.712 1.295 2.573 0 3.286L7.28 19.99c-1.25.687-2.779-.217-2.779-1.643V5.653Z" clip-rule="evenodd" />
                                    </svg>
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
        @else
            <div class="flex flex-col items-center justify-center rounded-control border border-dashed border-line-300 bg-surface px-6 py-14 text-center {{ $aspectClass }}">
                {{-- Heroicons: photo --}}
                <svg aria-hidden="true" class="h-10 w-10 text-soft-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Z" />
                </svg>
                <p class="mt-3 text-[13px] font-medium text-navy-900">Belum ada media yang diunggah</p>
                <p class="mt-1 text-[12px] text-soft-500">Unggah file materi melalui panel Materi &amp; berkas agar preview tampil di sini.</p>
            </div>
        @endif
    </div>

    {{-- Bar Metadata Media Aktif (aksi unggah/unduh terpusat di panel Materi & berkas) --}}
    @if ($firstFile)
        <div class="flex items-center justify-between gap-3 border-t border-line-100 bg-surface px-4 py-2.5">
            <p data-stage-filename class="min-w-0 flex-1 truncate text-[12px] font-medium text-navy-900">{{ $firstFile->file_name }}</p>
            <p data-stage-filemeta class="shrink-0 text-[11px] tabular-nums text-soft-400">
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
