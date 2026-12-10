@props([
    'isAdmin' => false,
    'isEdit' => false,
    'content' => null,
    'contentTypes',
    'statuses' => [],
])

@php
    $indexRoute = 'admin.contents.index';
    $action = $isEdit
        ? route('admin.contents.update', $content)
        : route('admin.contents.store');

    $selectedTypeId = old('content_type_id', $content?->content_type_id);
    $selectedType = $contentTypes->firstWhere('id', (int) $selectedTypeId);
    $selectedRatio = old(
        'aspect_ratio',
        $content?->aspect_ratio ?: \App\Models\Content::defaultAspectRatioForType($selectedType?->slug)
    );
    $existingPreviewFiles = $isEdit
        ? ($content?->files()->orderByDesc('version')->get() ?? collect())
        : collect();
    $existingPreviewPayload = $existingPreviewFiles->map(fn ($file) => [
        'name' => $file->file_name,
        'url' => $file->previewUrl(),
        'isImage' => $file->isImage(),
        'isVideo' => $file->isVideo(),
    ])->values();
    $existingPreviewFile = $existingPreviewFiles->first();
    $canDirectSubmit = ! $isAdmin && (! $isEdit || ($content && $content->isEditable() && $content->files()->exists()));
@endphp

<div class="space-y-5">
    <x-ui.page-header
        :title="$isEdit ? 'Edit konten' : 'Studio konten baru'"
        :description="$isEdit ? 'Perbarui metadata, rasio, dan caption. Perubahan tampil langsung pada pratinjau Instagram.' : 'Susun materi, pilih rasio, unggah media, lalu simpan sebagai draf atau langsung kirim untuk ditinjau.'"
    >
        <a href="{{ route($indexRoute) }}" class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 px-3 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
            Kembali
        </a>
    </x-ui.page-header>

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" data-content-form>
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="grid items-start gap-6 xl:grid-cols-12">
            {{-- Kolom Kiri (55% / 7 col): Form Terstruktur --}}
            <div class="space-y-5 xl:col-span-7">
                <x-ui.panel title="Materi & format" description="Judul, jenis konten Instagram, dan rasio aspek">
                    <div class="space-y-4">
                        <div>
                            <x-ui.label for="title">Judul konten <span class="text-danger-700">*</span></x-ui.label>
                            <x-ui.input
                                id="title"
                                name="title"
                                type="text"
                                :value="old('title', $content?->title)"
                                required
                                autofocus
                                placeholder="Contoh: Infografis panduan pelayanan publik 2026"
                                class="mt-1.5"
                                :invalid="$errors->has('title')"
                                data-preview-title-input
                            />
                            @error('title')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-ui.label for="content_type_id">Jenis konten <span class="text-danger-700">*</span></x-ui.label>
                                <x-ui.select id="content_type_id" name="content_type_id" required class="mt-1.5" :invalid="$errors->has('content_type_id')" data-type-select>
                                    <option value="">Pilih jenis konten</option>
                                    @foreach ($contentTypes as $type)
                                        <option
                                            value="{{ $type->id }}"
                                            data-slug="{{ $type->slug }}"
                                            @selected((string) $selectedTypeId === (string) $type->id)
                                        >
                                            {{ $type->name }}
                                        </option>
                                    @endforeach
                                </x-ui.select>
                                @error('content_type_id')
                                    <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                                @enderror
                            </div>

                            @if ($isEdit)
                                <div>
                                    <x-ui.label for="status">Status konten <span class="text-danger-700">*</span></x-ui.label>
                                    <x-ui.select id="status" name="status" required class="mt-1.5" :invalid="$errors->has('status')">
                                        @foreach ($statuses as $key => $label)
                                            <option value="{{ $key }}" @selected(old('status', $content?->status) === $key)>{{ $label }}</option>
                                        @endforeach
                                    </x-ui.select>
                                    @error('status')
                                        <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                                    @enderror
                                </div>
                            @endif
                        </div>

                        {{-- Pemilih Rasio Aspek --}}
                        <div>
                            <x-ui.label>Rasio aspek media</x-ui.label>
                            <div class="mt-1.5 grid grid-cols-3 gap-2.5" data-ratio-group>
                                @foreach ([
                                    '4/5' => ['label' => '4:5', 'sub' => 'Potret Feed', 'box' => 'h-6 w-5'],
                                    '1/1' => ['label' => '1:1', 'sub' => 'Persegi Feed', 'box' => 'h-5 w-5'],
                                    '9/16' => ['label' => '9:16', 'sub' => 'Reels / Story', 'box' => 'h-7 w-4'],
                                ] as $ratioValue => $meta)
                                    <label
                                        data-ratio-option="{{ $ratioValue }}"
                                        class="group relative flex cursor-pointer items-center gap-2.5 rounded-control border border-line-200 bg-canvas-50 px-3 py-2.5 transition hover:border-primary-400 has-[:checked]:border-primary-700 has-[:checked]:bg-primary-50/80 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-45"
                                    >
                                        <input
                                            type="radio"
                                            name="aspect_ratio"
                                            value="{{ $ratioValue }}"
                                            @checked($selectedRatio === $ratioValue)
                                            class="sr-only"
                                            data-ratio-input
                                        />
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-control border border-line-200 bg-surface">
                                            <span class="rounded-[2px] border-2 border-primary-700 {{ $meta['box'] }}"></span>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-[13px] font-semibold text-navy-900">{{ $meta['label'] }}</span>
                                            <span class="block truncate text-[11px] text-soft-500">{{ $meta['sub'] }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <x-ui.helper>Single Image &amp; Carousel mendukung 4:5 atau 1:1. Reels &amp; Story otomatis 9:16.</x-ui.helper>
                            @error('aspect_ratio')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                        </div>
                    </div>
                </x-ui.panel>

                @if (! $isEdit)
                    <x-ui.panel title="Unggah media" description="Wajib diisi bila ingin langsung mengirim tinjauan dalam 1 klik">
                        <div class="space-y-4">
                            <div class="rounded-control border border-dashed border-line-300 bg-canvas-50 p-5 text-center transition hover:border-primary-400">
                                <x-heroicon-o-cloud-arrow-up class="mx-auto size-8 text-soft-400" aria-hidden="true" />
                                <label for="media" class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-control bg-primary-700 px-3.5 py-2 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                    Pilih file media
                                </label>
                                <input
                                    id="media"
                                    name="media[]"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime"
                                    class="sr-only"
                                    data-media-input
                                />
                                <p class="mt-2 text-[11px] text-soft-500" data-media-hint>
                                    Single Image: JPG, PNG, WEBP, GIF. Carousel &amp; Story: gambar atau video (bisa campur). Reels: MP4/MOV. Maks 50 MB/file.
                                </p>
                            </div>

                            <div class="hidden grid-cols-3 gap-2.5 sm:grid-cols-4" data-media-preview-grid></div>

                            @error('media')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                            @error('media.*')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                        </div>
                    </x-ui.panel>
                @endif

                <x-ui.panel title="Caption, hashtag & catatan" description="Teks yang tampil di Instagram dan ringkasan konsep internal">
                    <div class="space-y-4">
                        <div>
                            <x-ui.label for="caption">Caption publikasi</x-ui.label>
                            <x-ui.textarea
                                id="caption"
                                name="caption"
                                rows="4"
                                placeholder="Tulis caption yang akan tayang bersama konten"
                                class="mt-1.5"
                                :invalid="$errors->has('caption')"
                                data-preview-caption-input
                            >{{ old('caption', $content?->caption) }}</x-ui.textarea>
                            @error('caption')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                        </div>

                        <div>
                            <x-ui.label for="hashtags">Hashtag</x-ui.label>
                            <x-ui.input
                                id="hashtags"
                                name="hashtags"
                                type="text"
                                :value="old('hashtags', $content?->hashtags)"
                                placeholder="#simkonten #informasipublik #media"
                                class="mt-1.5"
                                :invalid="$errors->has('hashtags')"
                                data-preview-hashtags-input
                            />
                            <x-ui.helper>Pisahkan dengan spasi atau koma. Tanda # ditambahkan otomatis.</x-ui.helper>
                            @error('hashtags')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                        </div>

                        <div>
                            <x-ui.label for="description">Deskripsi / catatan konsep internal</x-ui.label>
                            <x-ui.textarea
                                id="description"
                                name="description"
                                rows="2"
                                placeholder="Ringkasan pesan atau catatan pengerjaan untuk editor"
                                class="mt-1.5"
                                :invalid="$errors->has('description')"
                            >{{ old('description', $content?->description) }}</x-ui.textarea>
                            @error('description')
                                <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                            @enderror
                        </div>

                        @if ($isAdmin)
                            <div class="border-t border-line-100 pt-4">
                                <x-ui.label for="scheduled_at">Jadwal tayang Instagram (WITA)</x-ui.label>
                                <x-ui.input
                                    id="scheduled_at"
                                    name="scheduled_at"
                                    type="datetime-local"
                                    :value="old('scheduled_at', \App\Services\TimezoneService::formatForDateTimeLocal($content?->scheduled_at))"
                                    class="mt-1.5"
                                    :invalid="$errors->has('scheduled_at')"
                                />
                                <x-ui.helper>Kosongkan bila belum ada jadwal pasti. Zona waktu WITA.</x-ui.helper>
                                @error('scheduled_at')
                                    <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                                @enderror
                            </div>
                        @endif
                    </div>
                </x-ui.panel>

                {{-- Sticky Action Bar --}}
                <input type="hidden" name="submit_action" value="" data-submit-action-hidden disabled />
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-surface border border-line-100 bg-surface px-4 py-3 shadow-surface">
                    <a href="{{ route($indexRoute) }}" class="text-[13px] font-medium text-soft-500 transition hover:text-navy-900">
                        Batal
                    </a>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($canDirectSubmit)
                            <button
                                type="submit"
                                name="submit_action"
                                value="draft"
                                class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 bg-surface px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100"
                            >
                                {{ $isEdit ? 'Simpan draf' : 'Simpan sebagai draf' }}
                            </button>
                            <button
                                type="submit"
                                name="submit_action"
                                value="submit"
                                class="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800"
                            >
                                <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                                Simpan &amp; kirim tinjauan
                            </button>
                        @else
                            <button
                                type="submit"
                                class="inline-flex min-h-9 items-center justify-center rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800"
                            >
                                {{ $isEdit ? 'Simpan perubahan' : 'Simpan konten' }}
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Kolom Kanan (45% / 5 col): Live Instagram Mockup Preview --}}
            <div class="xl:col-span-5 xl:sticky xl:top-6">
                <div
                    data-instagram-preview
                    data-existing-media='@json($existingPreviewPayload)'
                    class="rounded-surface border border-line-100 bg-surface p-4 shadow-surface"
                >
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-[12px] font-semibold text-navy-900">Pratinjau Instagram</span>
                        <span class="inline-flex items-center gap-1.5 rounded-pill border border-line-100 bg-canvas-100 px-2.5 py-0.5 text-[11px] font-medium text-soft-600" data-live-ratio-badge>
                            {{ str_replace('/', ':', $selectedRatio) }}
                        </span>
                    </div>

                    <div class="mx-auto max-w-[340px] overflow-hidden rounded-surface border border-line-200 bg-surface">
                        {{-- Mockup IG Header --}}
                        <div class="flex items-center justify-between border-b border-line-100 px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-primary-100 text-[11px] font-semibold text-primary-800">
                                    IG
                                </span>
                                <div class="leading-tight">
                                    <p class="text-[12px] font-semibold text-navy-900">{{ auth()->user()?->name ?? 'Akun Instagram' }}</p>
                                    <p class="text-[10px] text-soft-500" data-live-type-label>{{ $selectedType?->name ?? 'Instagram' }}</p>
                                </div>
                            </div>
                            <x-heroicon-o-ellipsis-horizontal class="size-4 text-soft-400" aria-hidden="true" />
                        </div>

                        {{-- Mockup IG Media Stage + Kontrol Carousel --}}
                        <div class="relative">
                            <div
                                data-live-stage
                                class="relative flex w-full select-none items-center justify-center overflow-hidden bg-canvas-100 {{ \App\Models\Content::ASPECT_RATIOS[$selectedRatio]['class'] ?? 'aspect-[4/5]' }}"
                            >
                                @if ($existingPreviewFile && $existingPreviewFile->isImage())
                                    <img src="{{ $existingPreviewFile->previewUrl() }}" alt="{{ $content->title }}" class="h-full w-full object-cover" />
                                @elseif ($existingPreviewFile && $existingPreviewFile->isVideo())
                                    <video src="{{ $existingPreviewFile->previewUrl() }}" playsinline controls preload="metadata" class="h-full w-full bg-strong object-contain"></video>
                                @else
                                    <div class="flex flex-col items-center gap-2 px-6 text-center text-soft-400">
                                        <x-heroicon-o-photo class="size-8" aria-hidden="true" />
                                        <p class="text-[11px] text-soft-500">Pilih media untuk melihat pratinjau langsung</p>
                                    </div>
                                @endif

                                {{-- Grid bantu rule-of-thirds saat sedang drag --}}
                                <div data-crop-grid class="pointer-events-none absolute inset-0 z-10 grid grid-cols-3 grid-rows-3 opacity-0 transition-opacity duration-150">
                                    <span class="border-b border-r border-white/40"></span>
                                    <span class="border-b border-r border-white/40"></span>
                                    <span class="border-b border-white/40"></span>
                                    <span class="border-b border-r border-white/40"></span>
                                    <span class="border-b border-r border-white/40"></span>
                                    <span class="border-b border-white/40"></span>
                                    <span class="border-r border-white/40"></span>
                                    <span class="border-r border-white/40"></span>
                                    <span></span>
                                </div>
                            </div>

                            <span
                                data-live-counter
                                class="pointer-events-none absolute right-2.5 top-2.5 z-20 hidden rounded-pill bg-strong/75 px-2.5 py-0.5 text-[11px] font-medium tabular-nums text-primary-foreground"
                            ></span>
                            <button
                                type="button"
                                data-live-prev
                                aria-label="Slide sebelumnya"
                                class="absolute left-2 top-[42%] z-20 hidden h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-strong/75 text-primary-foreground transition hover:bg-strong"
                            >
                                <x-heroicon-o-chevron-left class="size-4" aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                data-live-next
                                aria-label="Slide berikutnya"
                                class="absolute right-2 top-[42%] z-20 hidden h-8 w-8 -translate-y-1/2 items-center justify-center rounded-full bg-strong/75 text-primary-foreground transition hover:bg-strong"
                            >
                                <x-heroicon-o-chevron-right class="size-4" aria-hidden="true" />
                            </button>
                        </div>

                        {{-- Kontrol Zoom & Drag (hanya aktif untuk gambar saat create) --}}
                        <div data-crop-controls class="hidden space-y-2 border-t border-line-100 bg-canvas-50/80 px-3 py-2.5">
                            <div class="flex items-center gap-2">
                                <span class="text-[11px] font-medium text-soft-600">Zoom</span>
                                <button
                                    type="button"
                                    data-zoom-out
                                    aria-label="Perkecil gambar"
                                    class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-control border border-line-200 bg-surface text-xs font-semibold text-navy-900 transition hover:bg-canvas-100"
                                >−</button>
                                <input
                                    type="range"
                                    min="1"
                                    max="3"
                                    step="0.05"
                                    value="1"
                                    data-zoom-slider
                                    aria-label="Tingkat zoom gambar"
                                    class="h-1.5 flex-1 cursor-pointer accent-primary-700"
                                />
                                <button
                                    type="button"
                                    data-zoom-in
                                    aria-label="Perbesar gambar"
                                    class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-control border border-line-200 bg-surface text-xs font-semibold text-navy-900 transition hover:bg-canvas-100"
                                >+</button>
                                <span data-zoom-label class="w-10 shrink-0 text-right text-[11px] font-semibold tabular-nums text-navy-900">100%</span>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-[11px]">
                                <button
                                    type="button"
                                    data-crop-reset
                                    class="inline-flex items-center gap-1 rounded-control border border-line-200 bg-surface px-2 py-1 font-medium text-soft-600 transition hover:bg-canvas-100 hover:text-navy-900"
                                >
                                    <x-heroicon-o-arrow-path class="size-3" aria-hidden="true" />
                                    Reset posisi
                                </button>
                                <span data-crop-hint class="text-soft-500">Geser gambar untuk atur posisi</span>
                            </div>
                        </div>

                        {{-- Mockup IG Footer --}}
                        <div class="space-y-1.5 px-3 py-2.5">
                            <div class="flex items-center justify-between text-navy-900">
                                <div class="flex items-center gap-3">
                                    <x-heroicon-o-heart class="size-4" aria-hidden="true" />
                                    <x-heroicon-o-chat-bubble-oval-left class="size-4" aria-hidden="true" />
                                    <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                                </div>
                                <div data-live-dots class="hidden items-center gap-1" aria-hidden="true"></div>
                                <x-heroicon-o-bookmark class="size-4" aria-hidden="true" />
                            </div>
                            <p class="text-[12px] leading-relaxed text-navy-900">
                                <span class="font-semibold">{{ \Illuminate\Support\Str::slug(auth()->user()?->name ?? 'simkonten', '_') }}</span>
                                <span data-live-caption class="whitespace-pre-line text-navy-800">{{ old('caption', $content?->caption) ?: 'Caption konten Anda akan tampil di sini secara langsung...' }}</span>
                            </p>
                            <p class="text-[11px] font-medium text-primary-700" data-live-hashtags>{{ old('hashtags', $content?->hashtags) }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.querySelector('[data-content-form]');
            if (!form) return;

            const typeSelect = form.querySelector('[data-type-select]');
            const ratioInputs = Array.from(form.querySelectorAll('[data-ratio-input]'));
            const mediaInput = form.querySelector('[data-media-input]');
            const previewGrid = form.querySelector('[data-media-preview-grid]');
            const liveStage = form.querySelector('[data-live-stage]');
            const livePreviewRoot = form.querySelector('[data-instagram-preview]');
            const livePrevBtn = form.querySelector('[data-live-prev]');
            const liveNextBtn = form.querySelector('[data-live-next]');
            const liveCounter = form.querySelector('[data-live-counter]');
            const liveDots = form.querySelector('[data-live-dots]');
            const liveRatioBadge = form.querySelector('[data-live-ratio-badge]');
            const liveTypeLabel = form.querySelector('[data-live-type-label]');
            const captionInput = form.querySelector('[data-preview-caption-input]');
            const hashtagsInput = form.querySelector('[data-preview-hashtags-input]');
            const liveCaption = form.querySelector('[data-live-caption]');
            const liveHashtags = form.querySelector('[data-live-hashtags]');
            const cropControls = form.querySelector('[data-crop-controls]');
            const cropGrid = form.querySelector('[data-crop-grid]');
            const zoomSlider = form.querySelector('[data-zoom-slider]');
            const zoomInBtn = form.querySelector('[data-zoom-in]');
            const zoomOutBtn = form.querySelector('[data-zoom-out]');
            const zoomLabel = form.querySelector('[data-zoom-label]');
            const cropResetBtn = form.querySelector('[data-crop-reset]');
            const cropHint = form.querySelector('[data-crop-hint]');
            const submitActionHidden = form.querySelector('[data-submit-action-hidden]');

            const ratioClassMap = {
                '4/5': 'aspect-[4/5]',
                '1/1': 'aspect-square',
                '9/16': 'aspect-[9/16]',
            };

            const exportDimensionMap = {
                '4/5': [1080, 1350],
                '1/1': [1080, 1080],
                '9/16': [1080, 1920],
            };

            // State per file untuk mendukung framing/zoom terpisah pada Carousel
            let mediaItems = []; // [{ file, url, isImage, isVideo, zoom, panNormX, panNormY, natW, natH, dirty }]
            let activeIndex = 0;
            let activeImgEl = null;
            let isDragging = false;
            let dragStartX = 0;
            let dragStartY = 0;
            let startOffsetX = 0;
            let startOffsetY = 0;
            let isExporting = false;

            const getSelectedSlug = () => {
                const option = typeSelect?.options[typeSelect.selectedIndex];
                return (option?.dataset.slug || '').toLowerCase();
            };

            const getSelectedRatio = () => {
                const checked = ratioInputs.find((i) => i.checked);
                return checked ? checked.value : '4/5';
            };

            const clampZoom = (value) => Math.max(1, Math.min(3, Math.round(value * 100) / 100));

            const applyActiveImageTransform = () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage || !activeImgEl || !liveStage) return;

                const stageW = liveStage.clientWidth || 320;
                const stageH = liveStage.clientHeight || 400;
                const natW = item.natW || activeImgEl.naturalWidth || stageW;
                const natH = item.natH || activeImgEl.naturalHeight || stageH;
                item.natW = natW;
                item.natH = natH;

                const baseScale = Math.max(stageW / natW, stageH / natH);
                const displayW = natW * baseScale * item.zoom;
                const displayH = natH * baseScale * item.zoom;

                const maxOffsetX = Math.max(0, (displayW - stageW) / 2);
                const maxOffsetY = Math.max(0, (displayH - stageH) / 2);

                const rawOffsetX = item.panNormX * stageW;
                const rawOffsetY = item.panNormY * stageH;
                const clampedX = Math.max(-maxOffsetX, Math.min(maxOffsetX, rawOffsetX));
                const clampedY = Math.max(-maxOffsetY, Math.min(maxOffsetY, rawOffsetY));

                item.panNormX = stageW > 0 ? clampedX / stageW : 0;
                item.panNormY = stageH > 0 ? clampedY / stageH : 0;

                activeImgEl.style.width = `${displayW}px`;
                activeImgEl.style.height = `${displayH}px`;
                activeImgEl.style.transform = `translate(calc(-50% + ${clampedX}px), calc(-50% + ${clampedY}px))`;

                if (zoomSlider) zoomSlider.value = String(item.zoom);
                if (zoomLabel) zoomLabel.textContent = `${Math.round(item.zoom * 100)}%`;
            };

            const highlightActiveThumb = () => {
                if (!previewGrid) return;
                previewGrid.querySelectorAll('[data-thumb-index]').forEach((card) => {
                    const idx = Number(card.dataset.thumbIndex);
                    const isCurrent = idx === activeIndex;
                    card.classList.toggle('border-primary-600', isCurrent);
                    card.classList.toggle('ring-2', isCurrent);
                    card.classList.toggle('ring-primary-600/30', isCurrent);
                    card.classList.toggle('border-line-200', !isCurrent);
                });
            };

            const updateCarouselChrome = () => {
                const count = mediaItems.length;
                const multi = count > 1;

                if (liveCounter) {
                    liveCounter.textContent = multi ? `${activeIndex + 1} / ${count}` : '';
                    liveCounter.classList.toggle('hidden', !multi);
                }

                if (livePrevBtn) {
                    livePrevBtn.classList.toggle('hidden', !multi);
                    livePrevBtn.classList.toggle('inline-flex', multi);
                }

                if (liveNextBtn) {
                    liveNextBtn.classList.toggle('hidden', !multi);
                    liveNextBtn.classList.toggle('inline-flex', multi);
                }

                if (liveDots) {
                    liveDots.innerHTML = '';
                    liveDots.classList.toggle('hidden', !multi);
                    liveDots.classList.toggle('flex', multi);
                    if (multi) {
                        mediaItems.forEach((_, idx) => {
                            const dot = document.createElement('span');
                            dot.className = idx === activeIndex
                                ? 'h-1.5 w-3 rounded-full bg-primary-700 transition-all'
                                : 'h-1.5 w-1.5 rounded-full bg-line-300 transition-all';
                            liveDots.appendChild(dot);
                        });
                    }
                }
            };

            const renderActiveStage = () => {
                if (!liveStage) return;

                // Pause video sebelumnya sebelum mengganti slide
                liveStage.querySelectorAll('video').forEach((video) => video.pause());

                // Bersihkan elemen media sebelumnya, pertahankan overlay cropGrid
                Array.from(liveStage.children).forEach((child) => {
                    if (child !== cropGrid) child.remove();
                });
                activeImgEl = null;
                updateCarouselChrome();

                const item = mediaItems[activeIndex];
                if (!item) {
                    cropControls?.classList.add('hidden');
                    liveStage.classList.remove('cursor-grab', 'cursor-grabbing', 'touch-none');
                    const empty = document.createElement('div');
                    empty.className = 'flex flex-col items-center gap-2 px-6 text-center text-soft-400';
                    empty.innerHTML = '<p class="text-[11px] text-soft-500">Pilih media untuk melihat pratinjau langsung</p>';
                    liveStage.insertBefore(empty, cropGrid);
                    return;
                }

                if (item.isVideo) {
                    cropControls?.classList.add('hidden');
                    liveStage.classList.remove('cursor-grab', 'cursor-grabbing', 'touch-none');
                    const v = document.createElement('video');
                    v.src = item.url;
                    v.playsInline = true;
                    v.controls = true;
                    v.preload = 'metadata';
                    v.className = 'h-full w-full bg-strong object-contain';
                    liveStage.insertBefore(v, cropGrid);
                    highlightActiveThumb();
                    return;
                }

                if (item.isExisting) {
                    cropControls?.classList.add('hidden');
                    liveStage.classList.remove('cursor-grab', 'cursor-grabbing', 'touch-none');
                    const img = document.createElement('img');
                    img.src = item.url;
                    img.alt = item.name || 'Preview';
                    img.className = 'h-full w-full object-cover';
                    liveStage.insertBefore(img, cropGrid);
                    return;
                }

                // Gambar baru (create): aktifkan kontrol Zoom & Drag
                cropControls?.classList.remove('hidden');
                liveStage.classList.add('cursor-grab', 'touch-none');

                if (cropHint) {
                    cropHint.textContent = mediaItems.length > 1
                        ? `Slide ${activeIndex + 1}/${mediaItems.length} · Geser untuk atur`
                        : 'Geser gambar untuk atur posisi';
                }

                const img = document.createElement('img');
                img.src = item.url;
                img.alt = item.file.name;
                img.draggable = false;
                img.className = 'pointer-events-none absolute left-1/2 top-1/2 max-w-none select-none';
                img.addEventListener('load', () => {
                    item.natW = img.naturalWidth;
                    item.natH = img.naturalHeight;
                    applyActiveImageTransform();
                });

                activeImgEl = img;
                liveStage.insertBefore(img, cropGrid);
                if (img.complete && img.naturalWidth > 0) {
                    applyActiveImageTransform();
                }
                highlightActiveThumb();
            };

            const goToSlide = (nextIndex) => {
                if (mediaItems.length <= 1) return;
                activeIndex = (nextIndex + mediaItems.length) % mediaItems.length;
                renderActiveStage();
            };

            livePrevBtn?.addEventListener('click', () => goToSlide(activeIndex - 1));
            liveNextBtn?.addEventListener('click', () => goToSlide(activeIndex + 1));

            const updatePreviewRatio = () => {
                const ratio = getSelectedRatio();
                const cls = ratioClassMap[ratio] || 'aspect-[4/5]';

                if (liveRatioBadge) liveRatioBadge.textContent = ratio.replace('/', ':');

                if (liveStage) {
                    liveStage.classList.remove('aspect-[4/5]', 'aspect-square', 'aspect-[9/16]');
                    liveStage.classList.add(cls);
                }

                if (previewGrid) {
                    previewGrid.querySelectorAll('[data-preview-box]').forEach((box) => {
                        box.classList.remove('aspect-[4/5]', 'aspect-square', 'aspect-[9/16]');
                        box.classList.add(cls);
                    });
                }

                requestAnimationFrame(() => applyActiveImageTransform());
            };

            const syncTypeConstraints = () => {
                const slug = getSelectedSlug();
                const option = typeSelect?.options[typeSelect.selectedIndex];
                const verticalOnly = slug === 'reels' || slug === 'story';

                if (liveTypeLabel && option && option.value) {
                    liveTypeLabel.textContent = option.textContent.trim();
                }

                ratioInputs.forEach((input) => {
                    const allowed = verticalOnly ? input.value === '9/16' : input.value !== '9/16';
                    input.disabled = !allowed;
                });

                const current = ratioInputs.find((i) => i.checked && !i.disabled);
                if (!current) {
                    const fallback = ratioInputs.find((i) => !i.disabled);
                    if (fallback) fallback.checked = true;
                }

                if (mediaInput) {
                    mediaInput.multiple = slug === 'carousel';
                    if (slug === 'single_image') {
                        mediaInput.accept = 'image/jpeg,image/png,image/webp,image/gif';
                    } else if (slug === 'reels') {
                        mediaInput.accept = 'video/mp4,video/quicktime,video/x-msvideo';
                    } else {
                        mediaInput.accept = 'image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/x-msvideo';
                    }
                }

                updatePreviewRatio();
            };

            const renderPreviews = () => {
                if (!mediaInput) return;
                mediaItems.forEach((m) => URL.revokeObjectURL(m.url));
                const files = Array.from(mediaInput.files || []);
                const cls = ratioClassMap[getSelectedRatio()] || 'aspect-[4/5]';

                mediaItems = files.map((file) => ({
                    file,
                    url: URL.createObjectURL(file),
                    isImage: file.type.startsWith('image/'),
                    isVideo: file.type.startsWith('video/'),
                    zoom: 1,
                    panNormX: 0,
                    panNormY: 0,
                    natW: 0,
                    natH: 0,
                    dirty: false,
                }));
                activeIndex = 0;

                if (previewGrid) {
                    previewGrid.innerHTML = '';
                    previewGrid.classList.toggle('hidden', files.length === 0);
                    previewGrid.classList.toggle('grid', files.length > 0);
                }

                renderActiveStage();

                if (previewGrid && mediaItems.length > 0) {
                    mediaItems.forEach((item, idx) => {
                        const wrap = document.createElement('button');
                        wrap.type = 'button';
                        wrap.dataset.thumbIndex = String(idx);
                        wrap.className = 'overflow-hidden rounded-control border border-line-200 bg-surface text-left transition hover:border-primary-400 focus:outline-none';
                        wrap.addEventListener('click', () => {
                            activeIndex = idx;
                            renderActiveStage();
                        });

                        const box = document.createElement('div');
                        box.dataset.previewBox = 'true';
                        box.className = `w-full overflow-hidden bg-canvas-100 ${cls}`;

                        if (item.isVideo) {
                            const video = document.createElement('video');
                            video.src = item.url;
                            video.muted = true;
                            video.playsInline = true;
                            video.className = 'h-full w-full object-cover';
                            box.appendChild(video);
                        } else {
                            const img = document.createElement('img');
                            img.src = item.url;
                            img.alt = item.file.name;
                            img.className = 'h-full w-full object-cover';
                            box.appendChild(img);
                        }

                        const caption = document.createElement('p');
                        caption.className = 'truncate border-t border-line-100 px-2 py-1 text-[10px] text-soft-500';
                        caption.textContent = mediaItems.length > 1 ? `Slide ${idx + 1} · ${item.file.name}` : item.file.name;

                        wrap.appendChild(box);
                        wrap.appendChild(caption);
                        previewGrid.appendChild(wrap);
                    });

                    highlightActiveThumb();
                }
            };

            // Interaksi Drag (Pointer Events) pada Live Stage
            liveStage?.addEventListener('pointerdown', (event) => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage || !activeImgEl) return;

                isDragging = true;
                dragStartX = event.clientX;
                dragStartY = event.clientY;
                startOffsetX = item.panNormX * (liveStage.clientWidth || 1);
                startOffsetY = item.panNormY * (liveStage.clientHeight || 1);

                liveStage.classList.remove('cursor-grab');
                liveStage.classList.add('cursor-grabbing');
                cropGrid?.classList.remove('opacity-0');
                cropGrid?.classList.add('opacity-100');
                liveStage.setPointerCapture(event.pointerId);
            });

            liveStage?.addEventListener('pointermove', (event) => {
                if (!isDragging) return;
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage) return;

                const stageW = liveStage.clientWidth || 1;
                const stageH = liveStage.clientHeight || 1;
                const dx = event.clientX - dragStartX;
                const dy = event.clientY - dragStartY;

                item.panNormX = (startOffsetX + dx) / stageW;
                item.panNormY = (startOffsetY + dy) / stageH;
                item.dirty = true;
                applyActiveImageTransform();
            });

            const endDrag = () => {
                if (!isDragging) return;
                isDragging = false;
                liveStage?.classList.remove('cursor-grabbing');
                liveStage?.classList.add('cursor-grab');
                cropGrid?.classList.remove('opacity-100');
                cropGrid?.classList.add('opacity-0');
            };

            liveStage?.addEventListener('pointerup', endDrag);
            liveStage?.addEventListener('pointercancel', endDrag);

            // Mouse wheel zoom pada stage gambar
            liveStage?.addEventListener('wheel', (event) => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage) return;
                event.preventDefault();
                const delta = event.deltaY < 0 ? 0.1 : -0.1;
                item.zoom = clampZoom(item.zoom + delta);
                item.dirty = true;
                applyActiveImageTransform();
            }, { passive: false });

            // Slider & tombol +/-/Reset
            zoomSlider?.addEventListener('input', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage) return;
                item.zoom = clampZoom(parseFloat(zoomSlider.value));
                item.dirty = true;
                applyActiveImageTransform();
            });

            zoomInBtn?.addEventListener('click', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage) return;
                item.zoom = clampZoom(item.zoom + 0.15);
                item.dirty = true;
                applyActiveImageTransform();
            });

            zoomOutBtn?.addEventListener('click', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage) return;
                item.zoom = clampZoom(item.zoom - 0.15);
                item.dirty = true;
                applyActiveImageTransform();
            });

            cropResetBtn?.addEventListener('click', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isImage) return;
                item.zoom = 1;
                item.panNormX = 0;
                item.panNormY = 0;
                item.dirty = true;
                applyActiveImageTransform();
            });

            // Simpan tombol submit_action yang diklik agar tidak hilang saat programmatic submit
            form.querySelectorAll('button[type="submit"][name="submit_action"]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (submitActionHidden) {
                        submitActionHidden.value = btn.value;
                        submitActionHidden.disabled = false;
                    }
                });
            });

            // Opsi A: Ekspor hasil crop rasio + zoom + drag via Canvas ke resolusi Instagram saat submit
            const cropImageToFile = (item, ratio) => new Promise((resolve) => {
                const [outW, outH] = exportDimensionMap[ratio] || [1080, 1350];
                const img = new Image();
                img.onload = () => {
                    const canvas = document.createElement('canvas');
                    canvas.width = outW;
                    canvas.height = outH;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) {
                        resolve(item.file);
                        return;
                    }

                    const natW = img.naturalWidth;
                    const natH = img.naturalHeight;
                    const baseScale = Math.max(outW / natW, outH / natH);
                    const drawW = natW * baseScale * item.zoom;
                    const drawH = natH * baseScale * item.zoom;

                    const maxX = Math.max(0, (drawW - outW) / 2);
                    const maxY = Math.max(0, (drawH - outH) / 2);
                    const offsetX = Math.max(-maxX, Math.min(maxX, item.panNormX * outW));
                    const offsetY = Math.max(-maxY, Math.min(maxY, item.panNormY * outH));

                    const drawX = (outW - drawW) / 2 + offsetX;
                    const drawY = (outH - drawH) / 2 + offsetY;

                    const outputMime = item.file.type === 'image/png' ? 'image/png' : 'image/jpeg';
                    if (outputMime === 'image/jpeg') {
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, outW, outH);
                    }
                    ctx.drawImage(img, drawX, drawY, drawW, drawH);

                    canvas.toBlob((blob) => {
                        if (!blob) {
                            resolve(item.file);
                            return;
                        }
                        resolve(new File([blob], item.file.name, { type: outputMime, lastModified: Date.now() }));
                    }, outputMime, 0.92);
                };
                img.onerror = () => resolve(item.file);
                img.src = item.url;
            });

            form.addEventListener('submit', async (event) => {
                const hasImages = mediaItems.some((item) => item.isImage && !item.isExisting && item.file);
                if (!hasImages || isExporting || !mediaInput || typeof DataTransfer === 'undefined') {
                    return;
                }

                event.preventDefault();
                isExporting = true;

                try {
                    const ratio = getSelectedRatio();
                    const dt = new DataTransfer();
                    for (const item of mediaItems) {
                        if (item.isImage) {
                            const croppedFile = await cropImageToFile(item, ratio);
                            dt.items.add(croppedFile);
                        } else {
                            dt.items.add(item.file);
                        }
                    }
                    mediaInput.files = dt.files;
                } catch (_) {
                    // Fallback ke file asli bila browser menolak canvas export
                }

                form.submit();
            });

            window.addEventListener('resize', () => applyActiveImageTransform());

            const syncTextPreview = () => {
                if (liveCaption && captionInput) {
                    liveCaption.textContent = captionInput.value.trim() || 'Caption konten Anda akan tampil di sini secara langsung...';
                }
                if (liveHashtags && hashtagsInput) {
                    liveHashtags.textContent = hashtagsInput.value.trim();
                }
            };

            typeSelect?.addEventListener('change', syncTypeConstraints);
            ratioInputs.forEach((input) => input.addEventListener('change', updatePreviewRatio));
            mediaInput?.addEventListener('change', renderPreviews);
            captionInput?.addEventListener('input', syncTextPreview);
            hashtagsInput?.addEventListener('input', syncTextPreview);

            // Inisialisasi slide existing untuk mode edit (mendukung Reels & Carousel campur)
            if (livePreviewRoot?.dataset.existingMedia) {
                try {
                    const existing = JSON.parse(livePreviewRoot.dataset.existingMedia);
                    if (Array.isArray(existing) && existing.length > 0) {
                        mediaItems = existing.map((file) => ({
                            file: null,
                            name: file.name,
                            url: file.url,
                            isImage: Boolean(file.isImage),
                            isVideo: Boolean(file.isVideo),
                            isExisting: true,
                            zoom: 1,
                            panNormX: 0,
                            panNormY: 0,
                            natW: 0,
                            natH: 0,
                            dirty: false,
                        }));
                        activeIndex = 0;
                        renderActiveStage();
                    }
                } catch (_) {
                    // Abaikan bila payload existing tidak valid
                }
            }

            syncTypeConstraints();
            syncTextPreview();
        });
    </script>
@endonce
