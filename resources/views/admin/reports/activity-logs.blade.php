@extends('layouts.app')

@section('title', 'Laporan Log Aktivitas')
@section('page-title', 'Laporan Log Aktivitas')

@section('content')
@php
    $periodParts = array_filter([
        ! empty($filters['date_from']) ? 'Dari ' . $filters['date_from'] : null,
        ! empty($filters['date_to']) ? 'Sampai ' . $filters['date_to'] : null,
        ! empty($filters['activity']) ? 'Aktivitas: ' . $filters['activity'] : null,
    ]);
    $periodLabel = $periodParts !== [] ? implode(' · ', $periodParts) : 'Semua data';
@endphp

<div class="space-y-5">
    @include('admin.reports.partials.header', [
        'active' => 'activity-logs',
        'title' => 'Laporan Log Aktivitas',
        'description' => 'Rekap kronologis aktivitas pengguna dan administrator pada sistem SIMKONTEN.',
        'totalCount' => $items->count(),
        'periodLabel' => $periodLabel,
    ])

    <form data-print-hide method="GET" action="{{ route('admin.reports.activity-logs') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <x-ui.input type="search" name="search" :value="$filters['search'] ?? ''" placeholder="Cari aktivitas, keterangan, aktor" />

        <x-ui.select name="activity">
            <option value="">Semua aktivitas</option>
            @foreach ($activities as $activity)
                <option value="{{ $activity }}" @selected(($filters['activity'] ?? '') === $activity)>{{ $activity }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select name="user_id">
            <option value="">Semua pengguna</option>
            @foreach ($users as $user)
                <option value="{{ $user->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $user->id)>{{ $user->name }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.input type="date" name="date_from" :value="$filters['date_from'] ?? ''" aria-label="Tanggal mulai" />

        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="primary" class="flex-1">Filter</x-ui.button>
            @if (array_filter($filters))
                <x-ui.button variant="ghost" :href="route('admin.reports.activity-logs')">Reset</x-ui.button>
            @endif
        </div>
    </form>

    @if ($items->isNotEmpty())
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th scope="col" class="w-10 text-center">No.</th>
                    <th scope="col">Waktu (WITA)</th>
                    <th scope="col">Aktor</th>
                    <th scope="col">Aktivitas</th>
                    <th scope="col">Keterangan</th>
                </tr>
            </x-slot:head>

            @foreach ($items as $log)
                <tr>
                    <td class="text-center tabular-nums text-[12px] text-soft-500">{{ $loop->iteration }}</td>
                    <td class="whitespace-nowrap text-[12px] tabular-nums text-navy-900">
                        {{ $log->created_at ? \App\Services\TimezoneService::formatHumanWita($log->created_at) : '-' }}
                    </td>
                    <td class="whitespace-nowrap">
                        <p class="text-[12px] font-medium text-navy-900">{{ $log->user?->name ?? 'Sistem' }}</p>
                        @if ($log->user?->email)
                            <p class="text-[11px] text-soft-400">{{ $log->user->email }}</p>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        <x-ui.badge tone="neutral">{{ $log->activity }}</x-ui.badge>
                    </td>
                    <td class="text-[12px] text-navy-900">
                        {{ $log->description ?: '-' }}
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @else
        <x-ui.empty-state title="Belum ada data log aktivitas" description="Ubah filter pencarian atau tunggu aktivitas tercatat pada sistem." />
    @endif

    @include('admin.reports.partials.print-footer')
</div>
@endsection
