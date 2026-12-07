@extends('layouts.app')

@section('title', 'Laporan Media Konten')
@section('page-title', 'Laporan Media Konten')

@section('content')
<div class="space-y-5">
    @include('admin.reports.partials.header', [
        'active' => 'media',
        'title' => 'Laporan Media Konten',
        'description' => 'Menampilkan media gambar atau video yang digunakan dalam konten beserta informasi berkas terkait.',
    ])

    <form data-print-hide method="GET" action="{{ route('admin.reports.media') }}" class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex-1">
            <x-ui.input type="search" name="search" :value="$filters['search'] ?? ''" placeholder="Cari nama berkas atau judul konten" />
        </div>
        <div class="sm:w-56">
            <x-ui.select name="content_type_id">
                <option value="">Semua jenis konten</option>
                @foreach ($contentTypes as $type)
                    <option value="{{ $type->id }}" @selected(($filters['content_type_id'] ?? '') == $type->id)>{{ $type->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="primary">Filter</x-ui.button>
            @if (array_filter($filters))
                <x-ui.button variant="ghost" :href="route('admin.reports.media')">Reset</x-ui.button>
            @endif
        </div>
    </form>

    @if ($items->isNotEmpty())
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th scope="col">Preview</th>
                    <th scope="col">Berkas &amp; Format</th>
                    <th scope="col">Konten Terkait</th>
                    <th scope="col">Versi &amp; Ukuran</th>
                    <th scope="col">Pengunggah &amp; Waktu</th>
                </tr>
            </x-slot:head>

            @foreach ($items as $file)
                <tr>
                    <td class="w-20">
                        <div class="h-14 w-14 overflow-hidden rounded-control border border-line-100 bg-canvas-100">
                            @if ($file->isImage())
                                <img src="{{ $file->previewUrl() }}" alt="{{ $file->file_name }}" loading="lazy" class="h-full w-full object-cover" />
                            @elseif ($file->isVideo())
                                <video src="{{ $file->previewUrl() }}" muted playsinline preload="metadata" class="h-full w-full object-cover"></video>
                            @else
                                <div class="flex h-full w-full items-center justify-center text-soft-400">
                                    <x-heroicon-o-document class="size-5" aria-hidden="true" />
                                </div>
                            @endif
                        </div>
                    </td>
                    <td>
                        <p class="font-medium text-navy-900">{{ $file->file_name }}</p>
                        <p class="mt-0.5 text-[11px] text-soft-400">{{ $file->file_type }}</p>
                    </td>
                    <td>
                        @if ($file->content)
                            <a href="{{ route('admin.contents.show', $file->content) }}" class="font-medium text-navy-900 hover:text-primary-700">
                                {{ $file->content->title }}
                            </a>
                            <div class="mt-1">
                                <x-ui.badge tone="neutral">{{ $file->content->contentType?->name ?? '-' }}</x-ui.badge>
                            </div>
                        @else
                            <span class="text-xs text-soft-400">-</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap tabular-nums">
                        <x-ui.badge tone="primary">v{{ $file->version }}</x-ui.badge>
                        <p class="mt-1 text-[11px] text-soft-500">{{ number_format(($file->file_size ?? 0) / 1024, 1) }} KB</p>
                    </td>
                    <td class="whitespace-nowrap">
                        <p class="text-[12px] font-medium text-navy-900">{{ $file->uploader?->name ?? 'Admin' }}</p>
                        <p class="text-[11px] text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($file->uploaded_at) ?? '-' }}</p>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @else
        <x-ui.empty-state title="Belum ada media konten" description="Unggah media pada konten agar tampil dalam laporan media." />
    @endif
</div>
@endsection
