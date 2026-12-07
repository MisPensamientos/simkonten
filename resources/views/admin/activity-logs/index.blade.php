@extends('layouts.app')

@section('title', 'Log Aktivitas')
@section('page-title', 'Log Aktivitas')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Log aktivitas</span>
@endsection

@section('content')
<div class="space-y-5">
    <x-ui.page-header
        title="Log aktivitas"
        description="Riwayat audit tinjauan, penjadwalan, publikasi Instagram, dan administrasi sistem."
    >
        <span class="rounded-pill border border-line-100 bg-surface px-3 py-1 text-[12px] font-medium tabular-nums text-soft-600">{{ number_format($activityLogs->total()) }} aktivitas</span>
    </x-ui.page-header>

    <form method="GET" action="{{ route('admin.activity-logs.index') }}" class="grid gap-3 rounded-surface border border-line-100 bg-surface p-4 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
        <div>
            <label for="activity" class="block text-[11px] font-medium text-soft-500">Aktivitas</label>
            <select id="activity" name="activity" class="mt-1.5 h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[12px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30">
                <option value="">Semua aktivitas</option>
                @foreach ($activities as $act)
                    <option value="{{ $act }}" @selected(($filters['activity'] ?? null) === $act)>{{ str_replace('_', ' ', $act) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="user_id" class="block text-[11px] font-medium text-soft-500">Aktor</label>
            <select id="user_id" name="user_id" class="mt-1.5 h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[12px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30">
                <option value="">Semua aktor</option>
                @foreach ($actors as $actor)
                    <option value="{{ $actor->id }}" @selected((string) ($filters['user_id'] ?? '') === (string) $actor->id)>{{ $actor->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="date_from" class="block text-[11px] font-medium text-soft-500">Dari tanggal</label>
            <input type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="mt-1.5 h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[12px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30">
        </div>

        <div>
            <label for="date_to" class="block text-[11px] font-medium text-soft-500">Sampai tanggal</label>
            <input type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="mt-1.5 h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[12px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30">
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="inline-flex h-9 flex-1 items-center justify-center rounded-control border border-line-200 px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">Terapkan</button>
            @if (request()->hasAny(['activity', 'user_id', 'date_from', 'date_to']))
                <a href="{{ route('admin.activity-logs.index') }}" class="inline-flex h-9 items-center rounded-control px-2 text-[11px] font-medium text-soft-500 transition hover:text-navy-900">Reset</a>
            @endif
        </div>

        @if ($errors->any())
            <p class="text-[11px] text-danger-700 lg:col-span-5">{{ $errors->first() }}</p>
        @endif
    </form>

    <x-ui.table class="hidden md:block">
        <x-slot:head>
            <tr>
                <th scope="col" class="whitespace-nowrap">Waktu</th>
                <th scope="col" class="whitespace-nowrap">Aktor</th>
                <th scope="col" class="whitespace-nowrap">Aktivitas</th>
                <th scope="col">Keterangan</th>
            </tr>
        </x-slot:head>

        @forelse ($activityLogs as $activityLog)
            <tr class="transition hover:bg-canvas-100/50">
                <td class="whitespace-nowrap text-[11px]">
                    <span class="font-medium text-navy-900">{{ \App\Services\TimezoneService::formatHumanWita($activityLog->created_at, 'd M Y, H:i') ?? '-' }}</span>
                    <p class="mt-0.5 text-[10px] text-soft-400">{{ $activityLog->created_at?->locale('id')->diffForHumans() }}</p>
                </td>
                <td class="whitespace-nowrap text-[12px] font-medium text-navy-900">{{ $activityLog->user?->name ?? 'Sistem' }}</td>
                <td class="whitespace-nowrap"><x-ui.badge tone="neutral">{{ str_replace('_', ' ', $activityLog->activity) }}</x-ui.badge></td>
                <td class="text-[12px] leading-relaxed text-soft-500">{{ $activityLog->description ?? '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="py-10 text-center text-[12px] text-soft-500">Belum ada catatan aktivitas.</td></tr>
        @endforelse
    </x-ui.table>

    <div class="space-y-2 md:hidden">
        @forelse ($activityLogs as $activityLog)
            <div class="rounded-surface border border-line-100 bg-surface p-4">
                <div class="flex items-center justify-between gap-3">
                    <x-ui.badge tone="neutral">{{ str_replace('_', ' ', $activityLog->activity) }}</x-ui.badge>
                    <span class="text-[10px] text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($activityLog->created_at, 'd M, H:i') }}</span>
                </div>
                <p class="mt-2 text-[12px] leading-relaxed text-soft-500">{{ $activityLog->description ?? '-' }}</p>
                <p class="mt-1.5 text-[10px] text-soft-400">{{ $activityLog->user?->name ?? 'Sistem' }}</p>
            </div>
        @empty
            <x-ui.empty-state title="Belum ada aktivitas" description="Tidak ada log yang sesuai dengan filter." />
        @endforelse
    </div>

    @if ($activityLogs->hasPages())
        <x-ui.pagination :paginator="$activityLogs" />
    @endif
</div>
@endsection
