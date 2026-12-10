@extends('layouts.app')

@section('title', 'Laporan Informasi Konten')
@section('page-title', 'Laporan Informasi Konten')

@section('content')
<div class="space-y-5">
    @include('admin.reports.partials.header', [
        'active' => 'contents',
        'title' => 'Laporan Informasi Konten',
        'description' => 'Menampilkan judul, caption atau deskripsi, hashtag, jenis konten, status, dan informasi pembuat konten.',
        'totalCount' => $items->count(),
        'periodLabel' => ! empty($filters['date_from']) ? 'Mulai ' . $filters['date_from'] : 'Semua data',
    ])

    <form data-print-hide method="GET" action="{{ route('admin.reports.contents') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <x-ui.input type="search" name="search" :value="$filters['search'] ?? ''" placeholder="Cari judul, caption, hashtag" />

        <x-ui.select name="content_type_id">
            <option value="">Semua jenis konten</option>
            @foreach ($contentTypes as $type)
                <option value="{{ $type->id }}" @selected(($filters['content_type_id'] ?? '') == $type->id)>{{ $type->name }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select name="status">
            <option value="">Semua status</option>
            @foreach (['DRAFT' => 'Draf', 'SUBMITTED' => 'Menunggu tinjauan', 'REVISION' => 'Perlu revisi', 'APPROVED' => 'Disetujui', 'PUBLISHED' => 'Terbit'] as $key => $label)
                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.input type="date" name="date_from" :value="$filters['date_from'] ?? ''" aria-label="Tanggal mulai" />

        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="primary" class="flex-1">Filter</x-ui.button>
            @if (array_filter($filters))
                <x-ui.button variant="ghost" :href="route('admin.reports.contents')">Reset</x-ui.button>
            @endif
        </div>
    </form>

    @if ($items->isNotEmpty())
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th scope="col" class="w-10 text-center">No.</th>
                    <th scope="col">Judul &amp; Caption</th>
                    <th scope="col">Hashtag</th>
                    <th scope="col">Jenis</th>
                    <th scope="col">Status</th>
                    <th scope="col">Pembuat</th>
                </tr>
            </x-slot:head>

            @foreach ($items as $content)
                <tr>
                    <td class="text-center tabular-nums text-[12px] text-soft-500">{{ $loop->iteration }}</td>
                    <td class="max-w-md">
                        <a href="{{ route('admin.contents.show', $content) }}" class="font-semibold text-navy-900 hover:text-primary-700">
                            {{ $content->title }}
                        </a>
                        @if ($content->caption || $content->description)
                            <p class="mt-1 line-clamp-2 text-[12px] text-soft-500">
                                {{ $content->caption ?: $content->description }}
                            </p>
                        @endif
                    </td>
                    <td class="max-w-xs">
                        @if ($content->hashtagList() !== [])
                            <div class="flex flex-wrap gap-1">
                                @foreach ($content->hashtagList() as $tag)
                                    <x-ui.badge tone="neutral">{{ $tag }}</x-ui.badge>
                                @endforeach
                            </div>
                        @else
                            <span class="text-xs text-soft-400">-</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        <x-ui.badge tone="neutral">{{ $content->contentType?->name ?? '-' }}</x-ui.badge>
                    </td>
                    <td class="whitespace-nowrap">
                        <x-status-badge :status="$content->status" />
                    </td>
                    <td class="whitespace-nowrap">
                        <p class="text-[12px] font-medium text-navy-900">{{ $content->creator?->name ?? 'Sistem / AI' }}</p>
                        @if ($content->creator?->email)
                            <p class="text-[11px] text-soft-400">{{ $content->creator->email }}</p>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @else
        <x-ui.empty-state title="Belum ada data konten" description="Ubah filter atau buat konten baru untuk melihat laporan informasi konten." />
    @endif

    @include('admin.reports.partials.print-footer')
</div>
@endsection
