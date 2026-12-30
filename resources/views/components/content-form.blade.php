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
    $canDirectSubmit = ! $isAdmin && (! $isEdit || ($content && $content->isEditable()));
@endphp

<div class="space-y-5">
    <x-ui.page-header :title="$isEdit ? 'Edit konten' : 'Buat konten baru'">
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
                <x-ui.panel title="Materi & format">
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

                <x-ui.panel :title="$isEdit ? 'Ganti / edit media' : 'Unggah media'">
                    <div class="space-y-4">
                        <div class="rounded-control border border-dashed border-line-300 bg-canvas-50 p-5 text-center transition hover:border-primary-400">
                            <x-heroicon-o-cloud-arrow-up class="mx-auto size-8 text-soft-400" aria-hidden="true" />
                            <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                                <label for="media" class="inline-flex cursor-pointer items-center gap-1.5 rounded-control bg-primary-700 px-3.5 py-2 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                    {{ $isEdit ? 'Pilih file media baru' : 'Pilih file media' }}
                                </label>
                                <label data-add-slide-btn class="hidden cursor-pointer items-center gap-1.5 rounded-control border border-line-200 bg-surface px-3.5 py-2 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                                    <x-heroicon-o-plus class="size-3.5" aria-hidden="true" />
                                    <span>Tambah slide</span>
                                    <input
                                        type="file"
                                        multiple
                                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/x-msvideo"
                                        class="sr-only"
                                        data-add-slide-input
                                    />
                                </label>
                            </div>
                            <input
                                id="media"
                                name="media[]"
                                type="file"
                                accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime"
                                class="sr-only"
                                data-media-input
                            />
                            <p class="mt-2 text-[11px] text-soft-500" data-media-hint>
                                {{ $isEdit ? 'Opsional — media lama tetap dipakai bila tidak memilih file baru. Maks 50 MB/file.' : 'JPG, PNG, WEBP, GIF, MP4, atau MOV · maks 50 MB/file.' }}
                            </p>
                        </div>

                        <div data-media-grid-bar class="hidden items-center justify-between gap-2 text-[12px]">
                            <span data-media-count-label class="font-medium text-navy-900">0 media terpilih</span>
                            <button
                                type="button"
                                data-media-clear-all
                                class="inline-flex items-center gap-1 rounded-control px-2 py-1 text-[11px] font-medium text-danger-700 transition hover:bg-danger-50"
                            >
                                <x-heroicon-o-trash class="size-3.5" aria-hidden="true" />
                                Hapus semua
                            </button>
                        </div>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/x-msvideo"
                            class="sr-only"
                            data-replace-slide-input
                        />

                        <div class="hidden grid-cols-3 gap-2.5 sm:grid-cols-4" data-media-preview-grid></div>

                        <input type="hidden" name="video_crops" value="{}" data-video-crops-input />
                        <div class="hidden" data-video-cover-inputs></div>

                        @error('media')
                            <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                        @enderror
                        @error('media.*')
                            <x-ui.helper variant="error">{{ $message }}</x-ui.helper>
                        @enderror
                    </div>
                </x-ui.panel>

                <x-ui.panel title="Caption & hashtag">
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
                                <x-ui.helper>Opsional — kosongkan bila belum terjadwal.</x-ui.helper>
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
                                data-form-submit
                                class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 bg-surface px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {{ $isEdit ? 'Simpan draf' : 'Simpan sebagai draf' }}
                            </button>
                            <button
                                type="submit"
                                name="submit_action"
                                value="submit"
                                data-form-submit
                                class="inline-flex min-h-9 items-center justify-center gap-1.5 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <x-heroicon-o-paper-airplane class="size-4" aria-hidden="true" />
                                Simpan &amp; kirim tinjauan
                            </button>
                        @else
                            <button
                                type="submit"
                                data-form-submit
                                class="inline-flex min-h-9 items-center justify-center rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800 disabled:cursor-not-allowed disabled:opacity-50"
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

                        {{-- Kontrol Khusus Video: Pemutar, Framing Rasio, Potong Durasi, & Pilih Cover --}}
                        <div data-video-controls class="hidden space-y-3 border-t border-line-100 bg-canvas-50/90 px-3 py-3 text-[11px]">
                            {{-- Pemutar Video Eksternal (Bebas Terpotong) --}}
                            <div class="flex items-center gap-2 rounded-control border border-line-200 bg-surface px-2.5 py-1.5">
                                <button
                                    type="button"
                                    data-video-play-toggle
                                    aria-label="Putar atau jeda video"
                                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-primary-700 text-primary-foreground transition hover:bg-primary-800"
                                >
                                    <x-heroicon-s-play data-video-icon="play" class="size-3.5" aria-hidden="true" />
                                    <x-heroicon-s-pause data-video-icon="pause" class="hidden size-3.5" aria-hidden="true" />
                                </button>
                                <span data-video-player-time class="shrink-0 text-[10px] font-medium tabular-nums text-navy-900">00:00 / 00:00</span>
                                <input
                                    type="range"
                                    min="0"
                                    max="100"
                                    step="0.1"
                                    value="0"
                                    data-video-player-seek
                                    aria-label="Geser posisi pemutaran video"
                                    class="h-1.5 min-w-0 flex-1 cursor-pointer accent-primary-700"
                                />
                                <button
                                    type="button"
                                    data-video-mute-toggle
                                    aria-label="Bisukan atau aktifkan suara"
                                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-control text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900"
                                >
                                    <x-heroicon-o-speaker-wave data-video-icon="unmuted" class="size-4" aria-hidden="true" />
                                    <x-heroicon-o-speaker-x-mark data-video-icon="muted" class="hidden size-4" aria-hidden="true" />
                                </button>
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-navy-900">Crop rasio video</span>
                                    <span data-video-zoom-label class="font-semibold tabular-nums text-navy-900">100%</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="text-soft-600">Zoom</span>
                                    <input type="range" min="1" max="2.5" step="0.05" value="1" data-video-zoom-slider aria-label="Zoom video" class="h-1.5 flex-1 cursor-pointer accent-primary-700" />
                                    <button type="button" data-video-crop-reset class="inline-flex items-center gap-1 rounded-control border border-line-200 bg-surface px-2 py-0.5 font-medium text-soft-600 hover:bg-canvas-100 hover:text-navy-900">
                                        <x-heroicon-o-arrow-path class="size-3" aria-hidden="true" />
                                        Reset posisi
                                    </button>
                                </div>
                                <p class="text-[10px] text-soft-500">Geser video langsung di atas kanvas untuk mengatur posisi.</p>
                            </div>

                            <div class="space-y-2 border-t border-line-100 pt-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-navy-900">
                                        Potong durasi video
                                        <span data-video-duration-limit class="ml-1 font-normal text-soft-500"></span>
                                    </span>
                                    <span data-video-trim-summary class="tabular-nums font-medium text-primary-700">Durasi penuh</span>
                                </div>
                                <div
                                    data-trim-track
                                    class="relative h-10 w-full select-none touch-none overflow-hidden rounded-control border border-line-200 bg-canvas-100"
                                >
                                    <div class="pointer-events-none absolute inset-0 flex items-center justify-between px-2 opacity-35" aria-hidden="true">
                                        @for ($t = 0; $t < 16; $t++)
                                            <span class="h-4 w-px bg-soft-400"></span>
                                        @endfor
                                    </div>
                                    <div data-trim-mask-left class="pointer-events-none absolute inset-y-0 left-0 bg-strong/45" style="width: 0%;"></div>
                                    <div data-trim-mask-right class="pointer-events-none absolute inset-y-0 right-0 bg-strong/45" style="width: 0%;"></div>
                                    <div
                                        data-trim-window
                                        class="absolute inset-y-0 cursor-grab border-y-2 border-primary-700 bg-primary-700/15 active:cursor-grabbing"
                                        style="left: 0%; width: 100%;"
                                    >
                                        <div
                                            data-trim-handle="start"
                                            role="slider"
                                            aria-label="Geser awal potongan video"
                                            class="absolute inset-y-0 -left-0.5 flex w-3.5 cursor-ew-resize items-center justify-center rounded-l-sm bg-primary-700 text-primary-foreground shadow-xs"
                                        >
                                            <span class="h-3.5 w-0.5 rounded-full bg-primary-foreground/90"></span>
                                        </div>
                                        <div
                                            data-trim-handle="end"
                                            role="slider"
                                            aria-label="Geser akhir potongan video"
                                            class="absolute inset-y-0 -right-0.5 flex w-3.5 cursor-ew-resize items-center justify-center rounded-r-sm bg-primary-700 text-primary-foreground shadow-xs"
                                        >
                                            <span class="h-3.5 w-0.5 rounded-full bg-primary-foreground/90"></span>
                                        </div>
                                    </div>
                                    <div
                                        data-trim-playhead
                                        class="pointer-events-none absolute inset-y-0 w-0.5 bg-surface shadow-[0_0_0_1px_rgba(45,36,30,0.5)]"
                                        style="left: 0%;"
                                    ></div>
                                </div>
                                <div class="flex items-center justify-between text-[10px] tabular-nums text-soft-500">
                                    <span data-trim-start-label>00:00</span>
                                    <span>Geser handle kiri/kanan</span>
                                    <span data-trim-end-label>00:00</span>
                                </div>
                            </div>

                            <div class="space-y-2 border-t border-line-100 pt-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-navy-900">Cover video</span>
                                    <span data-video-cover-time-label class="tabular-nums text-soft-600">Frame 0.0 dtk</span>
                                </div>
                                <div class="flex items-center gap-2.5">
                                    <div class="h-14 w-11 shrink-0 overflow-hidden rounded-control border border-line-200 bg-strong">
                                        <canvas data-video-cover-canvas width="88" height="112" class="h-full w-full object-cover"></canvas>
                                        <img data-video-cover-custom-img alt="Cover custom" class="hidden h-full w-full object-cover" />
                                    </div>
                                    <div class="min-w-0 flex-1 space-y-1.5">
                                        <input type="range" min="0" max="10" step="0.1" value="0" data-video-cover-slider aria-label="Pilih waktu frame cover" class="h-1.5 w-full cursor-pointer accent-primary-700" />
                                        <div class="flex flex-wrap items-center gap-2">
                                            <label class="inline-flex cursor-pointer items-center rounded-control border border-line-200 bg-surface px-2 py-1 text-[11px] font-medium text-navy-900 transition hover:bg-canvas-100">
                                                <span>Unggah cover</span>
                                                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-video-cover-picker />
                                            </label>
                                            <button type="button" data-video-cover-clear class="hidden text-[11px] font-medium text-danger-700 hover:underline">Pakai frame video</button>
                                        </div>
                                    </div>
                                </div>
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
            const submitButtons = Array.from(form.querySelectorAll('[data-form-submit]'));
            const addSlideBtn = form.querySelector('[data-add-slide-btn]');
            const addSlideInput = form.querySelector('[data-add-slide-input]');
            const mediaGridBar = form.querySelector('[data-media-grid-bar]');
            const mediaCountLabel = form.querySelector('[data-media-count-label]');
            const mediaClearAllBtn = form.querySelector('[data-media-clear-all]');
            const replaceSlideInput = form.querySelector('[data-replace-slide-input]');
            let replaceTargetIndex = null;
            const videoCropsInput = form.querySelector('[data-video-crops-input]');
            const videoCoverInputsWrap = form.querySelector('[data-video-cover-inputs]');
            const videoControls = form.querySelector('[data-video-controls]');
            const videoPlayToggleBtn = form.querySelector('[data-video-play-toggle]');
            const videoPlayIcon = videoPlayToggleBtn?.querySelector('[data-video-icon="play"]');
            const videoPauseIcon = videoPlayToggleBtn?.querySelector('[data-video-icon="pause"]');
            const videoPlayerTime = form.querySelector('[data-video-player-time]');
            const videoPlayerSeek = form.querySelector('[data-video-player-seek]');
            const videoMuteToggleBtn = form.querySelector('[data-video-mute-toggle]');
            const videoUnmutedIcon = videoMuteToggleBtn?.querySelector('[data-video-icon="unmuted"]');
            const videoMutedIcon = videoMuteToggleBtn?.querySelector('[data-video-icon="muted"]');
            const videoZoomSlider = form.querySelector('[data-video-zoom-slider]');
            const videoZoomLabel = form.querySelector('[data-video-zoom-label]');
            const videoCropResetBtn = form.querySelector('[data-video-crop-reset]');
            const trimTrack = form.querySelector('[data-trim-track]');
            const trimWindow = form.querySelector('[data-trim-window]');
            const trimMaskLeft = form.querySelector('[data-trim-mask-left]');
            const trimMaskRight = form.querySelector('[data-trim-mask-right]');
            const trimPlayhead = form.querySelector('[data-trim-playhead]');
            const trimStartLabel = form.querySelector('[data-trim-start-label]');
            const trimEndLabel = form.querySelector('[data-trim-end-label]');
            const videoTrimSummary = form.querySelector('[data-video-trim-summary]');
            const videoDurationLimitLabel = form.querySelector('[data-video-duration-limit]');
            const videoCoverSlider = form.querySelector('[data-video-cover-slider]');
            const videoCoverTimeLabel = form.querySelector('[data-video-cover-time-label]');
            const videoCoverCanvas = form.querySelector('[data-video-cover-canvas]');
            const videoCoverCustomImg = form.querySelector('[data-video-cover-custom-img]');
            const videoCoverPicker = form.querySelector('[data-video-cover-picker]');
            const videoCoverClearBtn = form.querySelector('[data-video-cover-clear]');
            let activeVideoEl = null;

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
            let isEditMode = false;
            let mediaModified = true;
            const markMediaModified = () => {
                mediaModified = true;
            };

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

            const syncVideoCropsPayload = () => {
                if (!videoCropsInput) return;
                const payload = {};
                mediaItems.forEach((item, idx) => {
                    if (item.isVideo && !item.isExisting) {
                        payload[idx] = {
                            zoom: item.zoom || 1,
                            panNormX: item.panNormX || 0,
                            panNormY: item.panNormY || 0,
                            trimStart: item.trimStart ?? 0,
                            trimEnd: item.trimEnd ?? null,
                            coverTime: item.coverTime ?? 0,
                        };
                    }
                });
                videoCropsInput.value = JSON.stringify(payload);
            };

            const applyActiveVideoTransform = () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo || !activeVideoEl || !liveStage) return;

                const stageW = liveStage.clientWidth || 320;
                const stageH = liveStage.clientHeight || 400;
                const natW = item.natW || activeVideoEl.videoWidth || stageW;
                const natH = item.natH || activeVideoEl.videoHeight || stageH;
                item.natW = natW;
                item.natH = natH;

                const z = Math.max(1, Math.min(2.5, Number(item.zoom || 1)));
                const baseScale = Math.max(stageW / natW, stageH / natH);
                const displayW = natW * baseScale * z;
                const displayH = natH * baseScale * z;

                const maxOffsetX = Math.max(0, (displayW - stageW) / 2);
                const maxOffsetY = Math.max(0, (displayH - stageH) / 2);

                const rawOffsetX = (item.panNormX || 0) * stageW;
                const rawOffsetY = (item.panNormY || 0) * stageH;
                const clampedX = Math.max(-maxOffsetX, Math.min(maxOffsetX, rawOffsetX));
                const clampedY = Math.max(-maxOffsetY, Math.min(maxOffsetY, rawOffsetY));

                item.panNormX = stageW > 0 ? clampedX / stageW : 0;
                item.panNormY = stageH > 0 ? clampedY / stageH : 0;

                activeVideoEl.style.width = `${displayW}px`;
                activeVideoEl.style.height = `${displayH}px`;
                activeVideoEl.style.transform = `translate(calc(-50% + ${clampedX}px), calc(-50% + ${clampedY}px))`;

                if (videoZoomSlider) videoZoomSlider.value = String(z);
                if (videoZoomLabel) videoZoomLabel.textContent = `${Math.round(z * 100)}%`;
                syncVideoCropsPayload();
            };

            const drawVideoCoverFrame = () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo || !activeVideoEl || !videoCoverCanvas) return;
                if (item.customCoverUrl) return;
                const ctx = videoCoverCanvas.getContext('2d');
                if (!ctx || !activeVideoEl.videoWidth || !activeVideoEl.videoHeight) return;
                const cw = videoCoverCanvas.width;
                const ch = videoCoverCanvas.height;
                const vw = activeVideoEl.videoWidth;
                const vh = activeVideoEl.videoHeight;
                const scale = Math.max(cw / vw, ch / vh);
                const dw = vw * scale;
                const dh = vh * scale;
                ctx.clearRect(0, 0, cw, ch);
                ctx.drawImage(activeVideoEl, (cw - dw) / 2, (ch - dh) / 2, dw, dh);
            };

            const formatTimecode = (sec) => {
                const s = Math.max(0, Number(sec || 0));
                const m = Math.floor(s / 60);
                const r = Math.floor(s % 60);
                return `${String(m).padStart(2, '0')}:${String(r).padStart(2, '0')}`;
            };

            const getVideoDurationBounds = (slug = getSelectedSlug()) => {
                if (slug === 'reels') {
                    return { min: 3, max: 900, label: '(3 dtk – 15 mnt)', maxText: '15 menit' };
                }
                return { min: 3, max: 60, label: '(3–60 dtk)', maxText: '60 detik' };
            };

            const enforceVideoDurationBounds = (item, { notify = false } = {}) => {
                if (!item || !item.isVideo || !item.duration) return;
                const bounds = getVideoDurationBounds();
                const dur = Number(item.duration);
                const start = Math.max(0, Number(item.trimStart ?? 0));
                let end = item.trimEnd === null || item.trimEnd === undefined || item.trimEnd === 0
                    ? dur
                    : Math.min(dur, Number(item.trimEnd));

                let clamped = false;
                if (end - start > bounds.max) {
                    end = Math.min(dur, Math.round((start + bounds.max) * 10) / 10);
                    clamped = true;
                }

                item.trimStart = Math.round(start * 10) / 10;
                item.trimEnd = Math.round(end * 10) / 10;

                if (clamped && notify) {
                    window.simkontenToast?.show({
                        key: 'video-duration-clamp',
                        tone: 'info',
                        title: 'Durasi potong disesuaikan',
                        message: `Batas maksimal jenis konten ini adalah ${bounds.maxText}. Geser jendela timeline untuk memilih bagian video.`,
                        duration: 6000,
                    });
                }
            };

            const syncVideoPlayerUI = () => {
                const v = activeVideoEl;
                const item = mediaItems[activeIndex];
                const isPaused = !v || v.paused;
                const isMuted = Boolean(v?.muted);
                const dur = Number(item?.duration || v?.duration || 0);
                const cur = Number(v?.currentTime || 0);

                videoPlayIcon?.classList.toggle('hidden', !isPaused);
                videoPauseIcon?.classList.toggle('hidden', isPaused);
                videoUnmutedIcon?.classList.toggle('hidden', isMuted);
                videoMutedIcon?.classList.toggle('hidden', !isMuted);

                if (videoPlayerTime) {
                    videoPlayerTime.textContent = `${formatTimecode(cur)} / ${formatTimecode(dur)}`;
                }
                if (videoPlayerSeek && dur > 0) {
                    videoPlayerSeek.max = String(dur);
                    videoPlayerSeek.value = String(Math.min(dur, cur));
                }
            };
            const updateVideoControlsUI = () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo || item.isExisting) {
                    videoControls?.classList.add('hidden');
                    return;
                }
                videoControls?.classList.remove('hidden');

                const bounds = getVideoDurationBounds();
                if (videoDurationLimitLabel) {
                    videoDurationLimitLabel.textContent = bounds.label;
                }

                const dur = Number(item.duration || 0);
                const start = Math.max(0, Number(item.trimStart ?? 0));
                const end = dur > 0 ? Math.min(dur, Number(item.trimEnd ?? dur)) : Number(item.trimEnd ?? 0);
                const coverTime = Number(item.coverTime ?? start);

                if (dur > 0) {
                    const leftPct = Math.max(0, Math.min(100, (start / dur) * 100));
                    const rightPct = Math.max(0, Math.min(100, ((dur - end) / dur) * 100));
                    const widthPct = Math.max(1, 100 - leftPct - rightPct);
                    if (trimMaskLeft) trimMaskLeft.style.width = `${leftPct}%`;
                    if (trimMaskRight) trimMaskRight.style.width = `${rightPct}%`;
                    if (trimWindow) {
                        trimWindow.style.left = `${leftPct}%`;
                        trimWindow.style.width = `${widthPct}%`;
                    }
                    if (trimStartLabel) trimStartLabel.textContent = formatTimecode(start);
                    if (trimEndLabel) trimEndLabel.textContent = formatTimecode(end);
                    if (videoTrimSummary) {
                        const clipped = Math.max(0.5, end - start);
                        videoTrimSummary.textContent = `${formatTimecode(start)} – ${formatTimecode(end)} · ${clipped.toFixed(1)} dtk`;
                    }
                } else if (videoTrimSummary) {
                    videoTrimSummary.textContent = 'Memuat durasi...';
                }
                if (videoCoverSlider) {
                    videoCoverSlider.min = String(start);
                    videoCoverSlider.max = String(Math.max(start + 0.1, end || dur || 10));
                    videoCoverSlider.value = String(coverTime);
                }
                if (videoCoverTimeLabel) {
                    videoCoverTimeLabel.textContent = item.customCoverUrl
                        ? 'Cover unggahan kustom'
                        : `Frame ${coverTime.toFixed(1)} dtk`;
                }
                if (videoCoverCustomImg && videoCoverCanvas) {
                    const hasCustom = Boolean(item.customCoverUrl);
                    videoCoverCustomImg.src = item.customCoverUrl || '';
                    videoCoverCustomImg.classList.toggle('hidden', !hasCustom);
                    videoCoverCanvas.classList.toggle('hidden', hasCustom);
                    videoCoverClearBtn?.classList.toggle('hidden', !hasCustom);
                }

                applyActiveVideoTransform();
                syncVideoPlayerUI();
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
                activeVideoEl = null;
                updateCarouselChrome();

                const item = mediaItems[activeIndex];
                if (!item) {
                    cropControls?.classList.add('hidden');
                    videoControls?.classList.add('hidden');
                    liveStage.classList.remove('cursor-grab', 'cursor-grabbing', 'touch-none');
                    const empty = document.createElement('div');
                    empty.className = 'flex flex-col items-center gap-2 px-6 text-center text-soft-400';
                    empty.innerHTML = '<p class="text-[11px] text-soft-500">Pilih media untuk melihat pratinjau langsung</p>';
                    liveStage.insertBefore(empty, cropGrid);
                    return;
                }

                if (item.isVideo) {
                    cropControls?.classList.add('hidden');
                    liveStage.classList.add('cursor-grab', 'touch-none');
                    liveStage.classList.remove('cursor-grabbing');
                    const v = document.createElement('video');
                    v.src = item.url;
                    v.playsInline = true;
                    v.controls = false;
                    v.preload = 'metadata';
                    v.draggable = false;
                    v.className = 'pointer-events-none absolute left-1/2 top-1/2 max-w-none select-none bg-strong';
                    v.addEventListener('loadedmetadata', () => {
                        if (!item.duration && Number.isFinite(v.duration)) {
                            item.duration = Math.round(v.duration * 10) / 10;
                        }
                        if (v.videoWidth && v.videoHeight) {
                            item.natW = v.videoWidth;
                            item.natH = v.videoHeight;
                        }
                        enforceVideoDurationBounds(item, { notify: true });
                        updateVideoControlsUI();
                        evaluateMediaCompatibility();
                    });
                    v.addEventListener('loadeddata', drawVideoCoverFrame);
                    v.addEventListener('seeked', () => {
                        drawVideoCoverFrame();
                        syncVideoPlayerUI();
                    });
                    v.addEventListener('play', syncVideoPlayerUI);
                    v.addEventListener('pause', syncVideoPlayerUI);
                    v.addEventListener('ended', syncVideoPlayerUI);
                    v.addEventListener('timeupdate', () => {
                        const dur = Number(item.duration || v.duration || 0);
                        const start = Number(item.trimStart ?? 0);
                        const end = Number(item.trimEnd ?? dur);
                        if (end > start && v.currentTime >= end) {
                            v.currentTime = start;
                        }
                        if (trimPlayhead && dur > 0) {
                            const pct = Math.max(0, Math.min(100, (v.currentTime / dur) * 100));
                            trimPlayhead.style.left = `${pct}%`;
                        }
                        syncVideoPlayerUI();
                    });
                    activeVideoEl = v;
                    liveStage.insertBefore(v, cropGrid);
                    updateVideoControlsUI();
                    highlightActiveThumb();
                    return;
                }

                videoControls?.classList.add('hidden');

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

                requestAnimationFrame(() => {
                    applyActiveImageTransform();
                    applyActiveVideoTransform();
                });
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

                mediaItems.forEach((item) => {
                    if (item.isVideo && item.duration > 0) {
                        enforceVideoDurationBounds(item, { notify: true });
                    }
                });
                updateVideoControlsUI();
                updatePreviewRatio();
                evaluateMediaCompatibility();
            };

            const showMediaWarning = (msg) => {
                if (msg) {
                    window.simkontenToast?.show({
                        key: 'media-compatibility',
                        tone: 'danger',
                        title: 'Media tidak sesuai',
                        message: msg,
                        duration: 0,
                    });
                } else {
                    window.simkontenToast?.dismiss('media-compatibility');
                }
                submitButtons.forEach((btn) => {
                    btn.disabled = Boolean(msg);
                });
            };

            const evaluateMediaCompatibility = () => {
                const slug = getSelectedSlug();
                const count = mediaItems.length;
                const hasVideo = mediaItems.some((m) => m.isVideo);
                const hasImage = mediaItems.some((m) => m.isImage);

                // Nonaktifkan opsi jenis konten non-Carousel bila sudah ada lebih dari 1 slide
                if (typeSelect) {
                    Array.from(typeSelect.options).forEach((opt) => {
                        const optSlug = (opt.dataset.slug || '').toLowerCase();
                        if (!optSlug) return;
                        opt.disabled = count > 1 && optSlug !== 'carousel';
                    });
                }

                // Tampilkan tombol + Tambah slide khusus Carousel yang sudah punya 1..4 slide
                if (addSlideBtn) {
                    const showAdd = slug === 'carousel' && count >= 1 && count < 5;
                    addSlideBtn.classList.toggle('hidden', !showAdd);
                    addSlideBtn.classList.toggle('inline-flex', showAdd);
                }

                if (count === 0 || !slug) {
                    showMediaWarning('');
                    return;
                }

                if (count > 1 && slug !== 'carousel') {
                    showMediaWarning('Media lebih dari 1 slide hanya tersedia untuk jenis Carousel.');
                    return;
                }

                if (slug === 'single_image' && hasVideo) {
                    showMediaWarning('Media video tidak didukung untuk Single Image. Ganti jenis konten ke Reels atau Story.');
                    return;
                }

                if (slug === 'reels' && hasImage) {
                    showMediaWarning('Reels hanya menerima media video. Ganti ke Single Image / Story, atau unggah video.');
                    return;
                }

                if (slug === 'carousel' && count === 1) {
                    showMediaWarning(
                        hasVideo
                            ? 'Carousel membutuhkan minimal 2 slide. Tambahkan slide lain untuk Carousel campur, atau ganti ke Reels / Story.'
                            : 'Carousel membutuhkan minimal 2 slide. Tambahkan slide lain atau ganti jenis konten ke Single Image.'
                    );
                    return;
                }

                // Cek batas durasi video Instagram (minimal 3 dtk, maks 60 dtk Story/Carousel, 900 dtk Reels)
                const durationBounds = getVideoDurationBounds(slug);
                for (const item of mediaItems) {
                    if (!item.isVideo || !item.duration) continue;
                    if (item.duration + 0.15 < durationBounds.min) {
                        showMediaWarning(`Durasi video minimal ${durationBounds.min} detik untuk dipublikasikan ke Instagram.`);
                        return;
                    }
                    const clipped = Number(item.trimEnd ?? item.duration) - Number(item.trimStart ?? 0);
                    if (clipped + 0.15 < durationBounds.min) {
                        showMediaWarning(`Panjang potongan video minimal ${durationBounds.min} detik.`);
                        return;
                    }
                    if (clipped - 0.5 > durationBounds.max) {
                        showMediaWarning(`Durasi video melebihi batas maksimal ${durationBounds.maxText} untuk jenis konten ini.`);
                        return;
                    }
                }

                showMediaWarning('');
            };

            const syncMediaInputFiles = () => {
                if (!mediaInput || typeof DataTransfer === 'undefined') return;
                const dt = new DataTransfer();
                mediaItems.forEach((item) => {
                    if (item.file) dt.items.add(item.file);
                });
                mediaInput.files = dt.files;
            };

            const rebuildVideoCoverInputs = () => {
                if (!videoCoverInputsWrap || typeof DataTransfer === 'undefined') return;
                videoCoverInputsWrap.innerHTML = '';
                mediaItems.forEach((item, idx) => {
                    if (item.isVideo && item.customCoverFile) {
                        const input = document.createElement('input');
                        input.type = 'file';
                        input.name = `video_covers[${idx}]`;
                        input.dataset.coverInputIndex = String(idx);
                        const dt = new DataTransfer();
                        dt.items.add(item.customCoverFile);
                        input.files = dt.files;
                        videoCoverInputsWrap.appendChild(input);
                    }
                });
            };

            const removeSlideAt = (idx) => {
                const removed = mediaItems[idx];
                if (!removed) return;
                markMediaModified();
                if (removed.url && !removed.isExisting) URL.revokeObjectURL(removed.url);
                if (removed.customCoverUrl) URL.revokeObjectURL(removed.customCoverUrl);
                mediaItems.splice(idx, 1);
                if (activeIndex >= mediaItems.length) {
                    activeIndex = Math.max(0, mediaItems.length - 1);
                }
                syncMediaInputFiles();
                rebuildVideoCoverInputs();
                rebuildPreviewGrid();
            };

            const rebuildPreviewGrid = () => {
                const cls = ratioClassMap[getSelectedRatio()] || 'aspect-[4/5]';
                if (mediaGridBar) {
                    mediaGridBar.classList.toggle('hidden', mediaItems.length === 0);
                    mediaGridBar.classList.toggle('flex', mediaItems.length > 0);
                }
                if (mediaCountLabel) {
                    mediaCountLabel.textContent = `${mediaItems.length} media terpilih`;
                }
                if (previewGrid) {
                    previewGrid.innerHTML = '';
                    previewGrid.classList.toggle('hidden', mediaItems.length === 0);
                    previewGrid.classList.toggle('grid', mediaItems.length > 0);
                }

                renderActiveStage();

                if (previewGrid && mediaItems.length > 0) {
                    mediaItems.forEach((item, idx) => {
                        const wrap = document.createElement('div');
                        wrap.dataset.thumbIndex = String(idx);
                        wrap.className = 'group relative overflow-hidden rounded-control border border-line-200 bg-surface text-left transition hover:border-primary-400';

                        const selectBtn = document.createElement('button');
                        selectBtn.type = 'button';
                        selectBtn.className = 'block w-full text-left focus:outline-none';
                        selectBtn.addEventListener('click', () => {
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
                            img.alt = item.file?.name || item.name || 'Media';
                            img.className = 'h-full w-full object-cover';
                            box.appendChild(img);
                        }

                        const caption = document.createElement('p');
                        caption.className = 'truncate border-t border-line-100 px-2 py-1 text-[10px] text-soft-500';
                        const labelName = item.file?.name || item.name || '';
                        caption.textContent = mediaItems.length > 1 ? `Slide ${idx + 1} · ${labelName}` : labelName;

                        selectBtn.appendChild(box);
                        selectBtn.appendChild(caption);
                        wrap.appendChild(selectBtn);

                        // Tombol Ganti & Hapus di pojok kanan atas thumbnail
                        const actions = document.createElement('div');
                        actions.className = 'absolute right-1.5 top-1.5 z-10 flex items-center gap-1';

                        const replaceBtn = document.createElement('button');
                        replaceBtn.type = 'button';
                        replaceBtn.title = 'Ganti media ini';
                        replaceBtn.setAttribute('aria-label', `Ganti media slide ${idx + 1}`);
                        replaceBtn.className = 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-surface/95 text-navy-900 shadow-surface transition hover:bg-primary-700 hover:text-primary-foreground';
                        replaceBtn.innerHTML = '<svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" /></svg>';
                        replaceBtn.addEventListener('click', (event) => {
                            event.stopPropagation();
                            if (!replaceSlideInput) return;
                            replaceTargetIndex = idx;
                            replaceSlideInput.accept = mediaInput?.accept || 'image/jpeg,image/png,image/webp,image/gif,video/mp4,video/quicktime,video/x-msvideo';
                            replaceSlideInput.click();
                        });

                        const deleteBtn = document.createElement('button');
                        deleteBtn.type = 'button';
                        deleteBtn.title = 'Hapus media ini';
                        deleteBtn.setAttribute('aria-label', `Hapus media slide ${idx + 1}`);
                        deleteBtn.className = 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-surface/95 text-danger-700 shadow-surface transition hover:bg-danger-600 hover:text-white';
                        deleteBtn.innerHTML = '<svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>';
                        deleteBtn.addEventListener('click', (event) => {
                            event.stopPropagation();
                            removeSlideAt(idx);
                        });

                        actions.appendChild(replaceBtn);
                        actions.appendChild(deleteBtn);
                        wrap.appendChild(actions);

                        previewGrid.appendChild(wrap);
                    });

                    highlightActiveThumb();
                }

                syncVideoCropsPayload();
                evaluateMediaCompatibility();
            };

            const createMediaItemFromFile = (file) => ({
                file,
                url: URL.createObjectURL(file),
                isImage: file.type.startsWith('image/'),
                isVideo: file.type.startsWith('video/'),
                zoom: 1,
                panNormX: 0,
                panNormY: 0,
                natW: 0,
                natH: 0,
                duration: 0,
                trimStart: 0,
                trimEnd: null,
                coverTime: 0,
                customCoverFile: null,
                customCoverUrl: null,
                dirty: false,
            });

            const MAX_MEDIA_BYTES = 50 * 1024 * 1024; // 50 MB
            const MAX_COVER_BYTES = 10 * 1024 * 1024; // 10 MB

            const filterValidSizeFiles = (files, maxBytes = MAX_MEDIA_BYTES, maxLabel = '50 MB') => {
                const accepted = [];
                const rejected = [];

                files.forEach((file) => {
                    if (file.size > maxBytes) {
                        rejected.push(file);
                    } else {
                        accepted.push(file);
                    }
                });

                if (rejected.length > 0) {
                    const first = rejected[0];
                    const sizeMb = (first.size / (1024 * 1024)).toFixed(1);
                    const msg = rejected.length === 1
                        ? `File "${first.name}" (${sizeMb} MB) melebihi batas maksimal ${maxLabel} dan langsung ditolak.`
                        : `${rejected.length} file melebihi batas maksimal ${maxLabel} (termasuk "${first.name}", ${sizeMb} MB) dan langsung ditolak.`;

                    window.simkontenToast?.show({
                        key: 'media-size-limit',
                        tone: 'danger',
                        title: `Ukuran file melebihi ${maxLabel}`,
                        message: msg,
                        duration: 7000,
                    });
                }

                return accepted;
            };

            const renderPreviews = () => {
                if (!mediaInput) return;
                const rawFiles = Array.from(mediaInput.files || []).slice(0, 5);
                const validFiles = filterValidSizeFiles(rawFiles, MAX_MEDIA_BYTES, '50 MB');

                if (validFiles.length === 0) {
                    mediaInput.value = '';
                    syncMediaInputFiles();
                    return;
                }

                mediaItems.forEach((m) => {
                    if (m.url && !m.isExisting) URL.revokeObjectURL(m.url);
                    if (m.customCoverUrl) URL.revokeObjectURL(m.customCoverUrl);
                });
                mediaItems = validFiles.map(createMediaItemFromFile);
                activeIndex = 0;
                if (videoCoverInputsWrap) videoCoverInputsWrap.innerHTML = '';
                syncMediaInputFiles();
                rebuildPreviewGrid();
            };

            addSlideInput?.addEventListener('change', () => {
                const rawExtra = Array.from(addSlideInput.files || []);
                addSlideInput.value = '';
                const extraFiles = filterValidSizeFiles(rawExtra, MAX_MEDIA_BYTES, '50 MB');
                if (!extraFiles.length) return;
                const remaining = Math.max(0, 5 - mediaItems.length);
                extraFiles.slice(0, remaining).forEach((file) => {
                    mediaItems.push(createMediaItemFromFile(file));
                });
                syncMediaInputFiles();
                activeIndex = Math.max(0, mediaItems.length - 1);
                rebuildPreviewGrid();
            });

            replaceSlideInput?.addEventListener('change', () => {
                const nextFile = replaceSlideInput.files?.[0];
                replaceSlideInput.value = '';
                if (!nextFile || replaceTargetIndex === null || !mediaItems[replaceTargetIndex]) {
                    replaceTargetIndex = null;
                    return;
                }
                const valid = filterValidSizeFiles([nextFile], MAX_MEDIA_BYTES, '50 MB');
                if (!valid.length) {
                    replaceTargetIndex = null;
                    return;
                }
                const oldItem = mediaItems[replaceTargetIndex];
                if (oldItem.url && !oldItem.isExisting) URL.revokeObjectURL(oldItem.url);
                if (oldItem.customCoverUrl) URL.revokeObjectURL(oldItem.customCoverUrl);

                mediaItems[replaceTargetIndex] = createMediaItemFromFile(valid[0]);
                activeIndex = replaceTargetIndex;
                replaceTargetIndex = null;
                syncMediaInputFiles();
                rebuildVideoCoverInputs();
                rebuildPreviewGrid();
            });

            mediaClearAllBtn?.addEventListener('click', () => {
                mediaItems.forEach((m) => {
                    if (m.url && !m.isExisting) URL.revokeObjectURL(m.url);
                    if (m.customCoverUrl) URL.revokeObjectURL(m.customCoverUrl);
                });
                mediaItems = [];
                activeIndex = 0;
                if (mediaInput) mediaInput.value = '';
                syncMediaInputFiles();
                rebuildVideoCoverInputs();
                rebuildPreviewGrid();
            });

            // Interaksi Drag (Pointer Events) pada Live Stage (Gambar & Video)
            liveStage?.addEventListener('pointerdown', (event) => {
                const item = mediaItems[activeIndex];
                if (!item || item.isExisting) return;
                if (item.isImage && !activeImgEl) return;
                if (item.isVideo && !activeVideoEl) return;

                isDragging = true;
                dragStartX = event.clientX;
                dragStartY = event.clientY;
                startOffsetX = (item.panNormX || 0) * (liveStage.clientWidth || 1);
                startOffsetY = (item.panNormY || 0) * (liveStage.clientHeight || 1);

                liveStage.classList.remove('cursor-grab');
                liveStage.classList.add('cursor-grabbing');
                cropGrid?.classList.remove('opacity-0');
                cropGrid?.classList.add('opacity-100');
                liveStage.setPointerCapture(event.pointerId);
            });

            liveStage?.addEventListener('pointermove', (event) => {
                if (!isDragging) return;
                const item = mediaItems[activeIndex];
                if (!item || (!item.isImage && !item.isVideo)) return;

                const dx = event.clientX - dragStartX;
                const dy = event.clientY - dragStartY;
                const stageW = liveStage.clientWidth || 1;
                const stageH = liveStage.clientHeight || 1;

                item.panNormX = (startOffsetX + dx) / stageW;
                item.panNormY = (startOffsetY + dy) / stageH;
                item.dirty = true;
                if (item.isImage) {
                    applyActiveImageTransform();
                } else {
                    applyActiveVideoTransform();
                }
            });

            const endDrag = (event) => {
                if (!isDragging) return;
                isDragging = false;
                if (event?.pointerId !== undefined && liveStage?.hasPointerCapture(event.pointerId)) {
                    liveStage.releasePointerCapture(event.pointerId);
                }
                liveStage?.classList.remove('cursor-grabbing');
                liveStage?.classList.add('cursor-grab');
                cropGrid?.classList.remove('opacity-100');
                cropGrid?.classList.add('opacity-0');
            };

            liveStage?.addEventListener('pointerup', endDrag);
            liveStage?.addEventListener('pointercancel', endDrag);

            // Mouse wheel zoom pada stage gambar & video
            liveStage?.addEventListener('wheel', (event) => {
                const item = mediaItems[activeIndex];
                if (!item || item.isExisting || (!item.isImage && !item.isVideo)) return;
                event.preventDefault();
                if (item.isImage) {
                    const delta = event.deltaY < 0 ? 0.1 : -0.1;
                    item.zoom = clampZoom(item.zoom + delta);
                    item.dirty = true;
                    applyActiveImageTransform();
                } else {
                    const delta = event.deltaY < 0 ? 0.1 : -0.1;
                    item.zoom = Math.max(1, Math.min(2.5, Math.round(((item.zoom || 1) + delta) * 100) / 100));
                    applyActiveVideoTransform();
                }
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

            // Kontrol Pemutar, Framing, Trim Durasi, & Cover Khusus Video
            videoPlayToggleBtn?.addEventListener('click', () => {
                const v = activeVideoEl;
                const item = mediaItems[activeIndex];
                if (!v || !item || !item.isVideo) return;
                if (v.paused) {
                    const start = Number(item.trimStart ?? 0);
                    const end = Number(item.trimEnd ?? item.duration ?? 0);
                    if (v.currentTime < start || (end > start && v.currentTime >= end)) {
                        v.currentTime = start;
                    }
                    v.play().catch(() => {});
                } else {
                    v.pause();
                }
            });

            videoPlayerSeek?.addEventListener('input', () => {
                if (!activeVideoEl) return;
                activeVideoEl.currentTime = parseFloat(videoPlayerSeek.value) || 0;
                syncVideoPlayerUI();
            });

            videoMuteToggleBtn?.addEventListener('click', () => {
                if (!activeVideoEl) return;
                activeVideoEl.muted = !activeVideoEl.muted;
                syncVideoPlayerUI();
            });

            videoZoomSlider?.addEventListener('input', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo) return;
                item.zoom = Math.max(1, Math.min(2.5, parseFloat(videoZoomSlider.value) || 1));
                applyActiveVideoTransform();
            });

            videoCropResetBtn?.addEventListener('click', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo) return;
                item.zoom = 1;
                item.panNormX = 0;
                item.panNormY = 0;
                applyActiveVideoTransform();
            });

            // Draggable Timeline Scrubber (handle kiri, handle kanan, atau geser rentang klip)
            let trimDragMode = null; // 'start' | 'end' | 'window'
            let trimDragOriginX = 0;
            let trimDragOrigStart = 0;
            let trimDragOrigEnd = 0;

            trimTrack?.addEventListener('pointerdown', (event) => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo || !item.duration) return;

                const handleEl = event.target.closest('[data-trim-handle]');
                if (handleEl) {
                    trimDragMode = handleEl.dataset.trimHandle;
                } else if (event.target.closest('[data-trim-window]')) {
                    trimDragMode = 'window';
                } else {
                    return;
                }

                trimDragOriginX = event.clientX;
                trimDragOrigStart = Number(item.trimStart ?? 0);
                trimDragOrigEnd = Number(item.trimEnd ?? item.duration);
                trimTrack.setPointerCapture(event.pointerId);
                if (activeVideoEl) activeVideoEl.pause();
            });

            trimTrack?.addEventListener('pointermove', (event) => {
                if (!trimDragMode) return;
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo || !item.duration) return;

                const rect = trimTrack.getBoundingClientRect();
                if (rect.width <= 0) return;

                const dur = Number(item.duration);
                const bounds = getVideoDurationBounds();
                const minClip = Math.min(bounds.min, dur);
                const maxClip = Math.min(bounds.max, dur);
                const deltaSec = ((event.clientX - trimDragOriginX) / rect.width) * dur;

                if (trimDragMode === 'start') {
                    const lowerBound = Math.max(0, trimDragOrigEnd - maxClip);
                    const upperBound = Math.max(lowerBound, trimDragOrigEnd - minClip);
                    const nextStart = Math.max(lowerBound, Math.min(upperBound, trimDragOrigStart + deltaSec));
                    item.trimStart = Math.round(nextStart * 10) / 10;
                    if (activeVideoEl) activeVideoEl.currentTime = item.trimStart;
                } else if (trimDragMode === 'end') {
                    const lowerBound = Math.min(dur, trimDragOrigStart + minClip);
                    const upperBound = Math.min(dur, trimDragOrigStart + maxClip);
                    const nextEnd = Math.min(upperBound, Math.max(lowerBound, trimDragOrigEnd + deltaSec));
                    item.trimEnd = Math.round(nextEnd * 10) / 10;
                    if (activeVideoEl) activeVideoEl.currentTime = item.trimEnd;
                } else if (trimDragMode === 'window') {
                    const span = Math.min(maxClip, trimDragOrigEnd - trimDragOrigStart);
                    const nextStart = Math.max(0, Math.min(dur - span, trimDragOrigStart + deltaSec));
                    item.trimStart = Math.round(nextStart * 10) / 10;
                    item.trimEnd = Math.round((nextStart + span) * 10) / 10;
                    if (activeVideoEl) activeVideoEl.currentTime = item.trimStart;
                }

                updateVideoControlsUI();
                evaluateMediaCompatibility();
            });

            const stopTrimDrag = (event) => {
                if (!trimDragMode) return;
                trimDragMode = null;
                if (event?.pointerId !== undefined && trimTrack?.hasPointerCapture(event.pointerId)) {
                    trimTrack.releasePointerCapture(event.pointerId);
                }
            };

            trimTrack?.addEventListener('pointerup', stopTrimDrag);
            trimTrack?.addEventListener('pointercancel', stopTrimDrag);

            videoCoverSlider?.addEventListener('input', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo) return;
                item.coverTime = Math.max(0, parseFloat(videoCoverSlider.value) || 0);
                if (activeVideoEl) {
                    activeVideoEl.pause();
                    activeVideoEl.currentTime = item.coverTime;
                }
                if (videoCoverTimeLabel && !item.customCoverUrl) {
                    videoCoverTimeLabel.textContent = `Frame ${item.coverTime.toFixed(1)} dtk`;
                }
                syncVideoCropsPayload();
            });

            videoCoverPicker?.addEventListener('change', () => {
                const item = mediaItems[activeIndex];
                const coverFile = videoCoverPicker.files?.[0];
                videoCoverPicker.value = '';
                if (!item || !item.isVideo || !coverFile || !videoCoverInputsWrap) return;
                const validCover = filterValidSizeFiles([coverFile], MAX_COVER_BYTES, '10 MB');
                if (!validCover.length) return;

                if (item.customCoverUrl) URL.revokeObjectURL(item.customCoverUrl);
                item.customCoverFile = coverFile;
                item.customCoverUrl = URL.createObjectURL(coverFile);

                const existingInput = videoCoverInputsWrap.querySelector(`[data-cover-input-index="${activeIndex}"]`);
                if (existingInput) existingInput.remove();

                if (typeof DataTransfer !== 'undefined') {
                    const input = document.createElement('input');
                    input.type = 'file';
                    input.name = `video_covers[${activeIndex}]`;
                    input.dataset.coverInputIndex = String(activeIndex);
                    const dt = new DataTransfer();
                    dt.items.add(coverFile);
                    input.files = dt.files;
                    videoCoverInputsWrap.appendChild(input);
                }

                videoCoverPicker.value = '';
                updateVideoControlsUI();
            });

            videoCoverClearBtn?.addEventListener('click', () => {
                const item = mediaItems[activeIndex];
                if (!item || !item.isVideo) return;
                if (item.customCoverUrl) URL.revokeObjectURL(item.customCoverUrl);
                item.customCoverFile = null;
                item.customCoverUrl = null;
                videoCoverInputsWrap?.querySelector(`[data-cover-input-index="${activeIndex}"]`)?.remove();
                updateVideoControlsUI();
                drawVideoCoverFrame();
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
                syncVideoCropsPayload();

                if (isEditMode && !mediaModified) {
                    if (mediaInput && typeof DataTransfer !== 'undefined') {
                        mediaInput.files = new DataTransfer().files;
                    }
                    return;
                }

                const uploadableItems = mediaItems.filter((item) => !item.isExisting && item.file);
                if (uploadableItems.length === 0 || isExporting || !mediaInput || typeof DataTransfer === 'undefined') {
                    return;
                }

                const hasImages = uploadableItems.some((item) => item.isImage);
                if (!hasImages) {
                    syncMediaInputFiles();
                    return;
                }

                event.preventDefault();
                isExporting = true;

                try {
                    const ratio = getSelectedRatio();
                    const dt = new DataTransfer();
                    for (const item of uploadableItems) {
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

            window.addEventListener('resize', () => {
                applyActiveImageTransform();
                applyActiveVideoTransform();
            });

            const syncTextPreview = () => {
                if (liveCaption && captionInput) {
                    liveCaption.textContent = captionInput.value.trim() || 'Caption konten Anda akan tampil di sini secara langsung...';
                }
                if (liveHashtags && hashtagsInput) {
                    liveHashtags.textContent = hashtagsInput.value.trim();
                }
            };

            typeSelect?.addEventListener('change', syncTypeConstraints);
            ratioInputs.forEach((input) => input.addEventListener('change', () => {
                markMediaModified();
                updatePreviewRatio();
            }));
            mediaInput?.addEventListener('change', () => {
                markMediaModified();
                renderPreviews();
            });
            addSlideInput?.addEventListener('change', markMediaModified);
            replaceSlideInput?.addEventListener('change', markMediaModified);
            mediaClearAllBtn?.addEventListener('click', markMediaModified);
            [zoomSlider, videoZoomSlider, videoCoverSlider].forEach((el) => el?.addEventListener('input', markMediaModified));
            [zoomInBtn, zoomOutBtn, cropResetBtn, videoCropResetBtn, videoCoverClearBtn].forEach((el) => el?.addEventListener('click', markMediaModified));
            videoCoverPicker?.addEventListener('change', markMediaModified);
            trimTrack?.addEventListener('pointerdown', markMediaModified);
            liveStage?.addEventListener('pointerdown', () => {
                if (mediaItems[activeIndex] && !mediaItems[activeIndex].isExisting) {
                    markMediaModified();
                }
            });
            captionInput?.addEventListener('input', syncTextPreview);
            hashtagsInput?.addEventListener('input', syncTextPreview);

            // Inisialisasi & hydrate slide existing untuk mode edit agar kontrol crop/trim/ganti langsung aktif
            if (livePreviewRoot?.dataset.existingMedia) {
                try {
                    const existing = JSON.parse(livePreviewRoot.dataset.existingMedia);
                    if (Array.isArray(existing) && existing.length > 0) {
                        isEditMode = true;
                        mediaModified = false;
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
                            videoDuration: 0,
                            trimStart: 0,
                            trimEnd: 0,
                            coverTime: 0,
                            customCoverFile: null,
                            customCoverUrl: null,
                        }));
                        activeIndex = 0;
                        rebuildPreviewGrid();

                        (async () => {
                            let hydratedAny = false;
                            await Promise.all(mediaItems.map(async (item) => {
                                try {
                                    const res = await fetch(item.url, { credentials: 'same-origin' });
                                    if (!res.ok) return;
                                    const blob = await res.blob();
                                    if (!blob || blob.size === 0) return;
                                    const fallbackMime = item.isVideo ? 'video/mp4' : 'image/jpeg';
                                    const hydratedFile = new File([blob], item.name || 'media', {
                                        type: blob.type || fallbackMime,
                                        lastModified: Date.now(),
                                    });
                                    item.file = hydratedFile;
                                    item.url = URL.createObjectURL(hydratedFile);
                                    item.isExisting = false;
                                    hydratedAny = true;
                                } catch (_) {
                                    // URL eksternal (CORS): tetap tampil di grid agar bisa diganti/dihapus
                                }
                            }));
                            if (hydratedAny) {
                                rebuildPreviewGrid();
                            }
                        })();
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
