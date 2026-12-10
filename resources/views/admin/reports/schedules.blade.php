@extends('layouts.app')

@section('title', 'Laporan Informasi Jadwal')
@section('page-title', 'Laporan Informasi Jadwal')

@section('content')
<div class="space-y-5">
    @include('admin.reports.partials.header', [
        'active' => 'schedules',
        'title' => 'Laporan Informasi Jadwal',
        'description' => 'Membandingkan tanggal dan waktu publikasi yang direncanakan dengan waktu publikasi aktual.',
        'totalCount' => $items->count(),
        'periodLabel' => ! empty($filters['status']) ? 'Status: ' . $filters['status'] : 'Semua data',
    ])

    <form data-print-hide method="GET" action="{{ route('admin.reports.schedules') }}" class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="sm:w-56">
            <x-ui.select name="content_type_id">
                <option value="">Semua jenis konten</option>
                @foreach ($contentTypes as $type)
                    <option value="{{ $type->id }}" @selected(($filters['content_type_id'] ?? '') == $type->id)>{{ $type->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="sm:w-56">
            <x-ui.select name="status">
                <option value="">Semua status konten</option>
                @foreach (['DRAFT' => 'Draf', 'SUBMITTED' => 'Menunggu tinjauan', 'REVISION' => 'Perlu revisi', 'APPROVED' => 'Disetujui', 'PUBLISHED' => 'Terbit'] as $key => $label)
                    <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="primary">Filter</x-ui.button>
            @if (array_filter($filters))
                <x-ui.button variant="ghost" :href="route('admin.reports.schedules')">Reset</x-ui.button>
            @endif
        </div>
    </form>

    @if ($items->isNotEmpty())
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th scope="col" class="w-10 text-center">No.</th>
                    <th scope="col">Konten</th>
                    <th scope="col">Status Konten</th>
                    <th scope="col">Jadwal Direncanakan (WITA)</th>
                    <th scope="col">Waktu Publikasi Aktual (WITA)</th>
                    <th scope="col">Ketepatan Jadwal</th>
                </tr>
            </x-slot:head>

            @foreach ($items as $row)
                @php $content = $row['content']; @endphp
                <tr>
                    <td class="text-center tabular-nums text-[12px] text-soft-500">{{ $loop->iteration }}</td>
                    <td>
                        <a href="{{ route('admin.contents.show', $content) }}" class="font-semibold text-navy-900 hover:text-primary-700">
                            {{ $content->title }}
                        </a>
                        <p class="mt-0.5 text-[11px] text-soft-400">{{ $content->contentType?->name ?? '-' }}</p>
                    </td>
                    <td class="whitespace-nowrap">
                        <x-status-badge :status="$content->status" />
                    </td>
                    <td class="whitespace-nowrap text-[12px] tabular-nums text-navy-900">
                        {{ $content->scheduled_at ? \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) : 'Belum dijadwalkan' }}
                    </td>
                    <td class="whitespace-nowrap text-[12px] tabular-nums text-navy-900">
                        {{ $row['actual_published_at'] ? \App\Services\TimezoneService::formatHumanWita($row['actual_published_at']) : '-' }}
                    </td>
                    <td class="whitespace-nowrap">
                        <x-ui.badge :tone="$row['comparison_tone']">{{ $row['comparison_label'] }}</x-ui.badge>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @else
        <x-ui.empty-state title="Belum ada data jadwal" description="Tambahkan jadwal pada konten untuk memantau perbandingan rencana dan realisasi." />
    @endif

    @include('admin.reports.partials.print-footer')
</div>
@endsection
