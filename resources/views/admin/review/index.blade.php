@extends('layouts.app')

@section('title', 'Tinjauan')
@section('page-title', 'Tinjauan')

@section('content')
<div class="space-y-5">
    <x-ui.page-header
        title="Meja tinjauan konten"
        description="{{ $contents->total() }} konten menunggu keputusan persetujuan atau revisi."
    />

    @if (session('success')) <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert> @endif
    @if ($errors->any()) <x-ui.alert tone="danger">{{ $errors->first() }}</x-ui.alert> @endif

    <div class="grid items-start gap-5 lg:grid-cols-12">
        {{-- Left Queue Column (4 cols) --}}
        <div class="rounded-surface border border-line-100 bg-surface p-4 shadow-surface lg:col-span-4">
            <div class="mb-3 flex items-center justify-between border-b border-line-100 pb-2.5">
                <h2 class="text-[13px] font-semibold text-navy-900">Antrean masuk</h2>
                <span class="rounded-pill bg-canvas-100 px-2 py-0.5 text-[11px] font-medium tabular-nums text-soft-600">{{ $contents->total() }}</span>
            </div>

            @if ($contents->isEmpty())
                <x-ui.empty-state title="Antrean bersih" description="Semua konten yang masuk sudah ditinjau." />
            @else
                <ul class="space-y-2">
                    @foreach ($contents as $item)
                        @php
                            $thumb = $item->files->sortByDesc('version')->first();
                            $isSelected = $selected?->id === $item->id;
                        @endphp
                        <li>
                            <a
                                href="{{ route('admin.review.index', ['content' => $item->id]) }}"
                                @class([
                                    'flex items-center gap-3 rounded-control border p-2.5 transition',
                                    'border-primary-600 bg-primary-50/70' => $isSelected,
                                    'border-line-100 bg-canvas-50/60 hover:border-line-300 hover:bg-canvas-100' => ! $isSelected,
                                ])
                            >
                                <div class="h-12 w-10 shrink-0 overflow-hidden rounded-[6px] border border-line-200 bg-canvas-200">
                                    @if ($thumb && $thumb->isImage())
                                        <img src="{{ $thumb->previewUrl() }}" alt="{{ $item->title }}" class="h-full w-full object-cover" />
                                    @else
                                        <div class="flex h-full w-full items-center justify-center text-soft-400">
                                            <x-heroicon-o-photo class="size-4" aria-hidden="true" />
                                        </div>
                                    @endif
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[13px] font-semibold text-navy-900">{{ $item->title }}</p>
                                    <p class="mt-0.5 truncate text-[11px] text-soft-500">{{ $item->creator?->name }} · {{ $item->contentType?->name }}</p>
                                    <p class="mt-0.5 text-[10px] tabular-nums text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($item->submitted_at) }}</p>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($contents->hasPages())
                    <div class="mt-4">{{ $contents->links() }}</div>
                @endif
            @endif
        </div>

        {{-- Right Master Review Desk (8 cols) --}}
        <div class="rounded-surface border border-line-100 bg-surface p-5 shadow-surface lg:col-span-8">
            @if (! $selected)
                <x-ui.empty-state title="Pilih konten dari antrean" description="Pratinjau media, caption, dan tombol keputusan akan tampil di sini." />
            @else
                @php
                    $selectedMedia = $selected->files->sortByDesc('version')->first();
                @endphp
                <div class="space-y-5">
                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-100 pb-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-status-badge :status="$selected->status" />
                                <x-ui.badge tone="neutral">{{ $selected->contentType?->name }}</x-ui.badge>
                                <x-ui.badge tone="neutral">{{ $selected->aspectRatioLabel() }}</x-ui.badge>
                            </div>
                            <h2 class="mt-2 font-['Lora',serif] text-[22px] font-medium leading-snug text-navy-900">{{ $selected->title }}</h2>
                            <p class="mt-1 text-[12px] text-soft-500">
                                Dikirim oleh <strong class="font-medium text-navy-900">{{ $selected->creator?->name }}</strong>
                                pada {{ \App\Services\TimezoneService::formatHumanWita($selected->submitted_at) }}
                            </p>
                        </div>
                        <a href="{{ route('admin.contents.show', $selected) }}" class="inline-flex min-h-8 items-center rounded-control border border-line-200 px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                            Buka studio penuh →
                        </a>
                    </div>

                    <div class="grid gap-5 md:grid-cols-12">
                        {{-- Media Preview --}}
                        <div class="md:col-span-5">
                            <div class="overflow-hidden rounded-control border border-line-200 bg-canvas-100 {{ $selected->aspectRatioClass() }}">
                                @if ($selectedMedia && $selectedMedia->isImage())
                                    <img src="{{ $selectedMedia->previewUrl() }}" alt="{{ $selected->title }}" class="h-full w-full object-cover" />
                                @elseif ($selectedMedia && $selectedMedia->isVideo())
                                    <video src="{{ $selectedMedia->previewUrl() }}" controls playsinline class="h-full w-full object-cover"></video>
                                @else
                                    <div class="flex h-full w-full flex-col items-center justify-center gap-2 p-6 text-center text-soft-400">
                                        <x-heroicon-o-photo class="size-8" aria-hidden="true" />
                                        <span class="text-xs">Belum ada berkas media</span>
                                    </div>
                                @endif
                            </div>
                            @if ($selected->files->count() > 0)
                                <p class="mt-2 text-[11px] text-soft-500">{{ $selected->files->count() }} berkas terlampir ({{ $selectedMedia?->file_name }})</p>
                            @endif
                        </div>

                        {{-- Copy & Decision Controls --}}
                        <div class="space-y-4 md:col-span-7">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-soft-400">Caption</p>
                                <p class="mt-1 whitespace-pre-line text-[13px] leading-relaxed text-navy-800">{{ $selected->caption ?: 'Tidak ada caption.' }}</p>
                            </div>

                            @if ($selected->hashtagList() !== [])
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($selected->hashtagList() as $tag)
                                        <x-ui.badge tone="neutral">{{ $tag }}</x-ui.badge>
                                    @endforeach
                                </div>
                            @endif

                            @if ($selected->description)
                                <div class="border-t border-line-100 pt-3">
                                    <p class="text-[11px] font-semibold uppercase tracking-[0.08em] text-soft-400">Catatan konsep</p>
                                    <p class="mt-1 whitespace-pre-line text-[13px] text-soft-600">{{ $selected->description }}</p>
                                </div>
                            @endif

                            {{-- 1-Click Approve & Inline Revision Form --}}
                            <div class="space-y-4 border-t border-line-100 pt-4">
                                <form method="POST" action="{{ route('admin.review.approve', $selected) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                                        <x-heroicon-o-check class="size-4" aria-hidden="true" />
                                        Setujui &amp; siap tayang
                                    </button>
                                </form>

                                <form method="POST" action="{{ route('admin.review.revision', $selected) }}" class="space-y-2 rounded-control border border-line-200 bg-canvas-50 p-3.5">
                                    @csrf
                                    <label for="review_note" class="block text-[12px] font-medium text-navy-900">Atau minta revisi dengan catatan</label>
                                    <textarea
                                        id="review_note"
                                        name="review_note"
                                        rows="3"
                                        class="w-full rounded-control border border-line-200 bg-surface px-3 py-2 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none"
                                        placeholder="Jelaskan bagian yang perlu diperbaiki..."
                                    >{{ old('review_note') }}</textarea>
                                    <button type="submit" class="inline-flex min-h-9 items-center justify-center rounded-control border border-danger-200 bg-danger-50 px-3.5 text-[12px] font-medium text-danger-700 transition hover:bg-danger-100">
                                        Kirim catatan revisi
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
