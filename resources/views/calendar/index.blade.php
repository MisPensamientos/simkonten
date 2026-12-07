@extends('layouts.app')

@section('title', 'Kalender')
@section('page-title', 'Kalender')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Kalender</span>
@endsection

@section('content')
@php
    $previousMonth = $month->copy()->subMonth();
    $nextMonth = $month->copy()->addMonth();
    $contentRoute = 'admin.contents.show';
    $monthLabel = $month->copy()->locale('id')->translatedFormat('F Y');
    $eventCount = $eventsByDate->flatten()->count();
@endphp

<div class="space-y-5">
    <x-ui.page-header
        title="Kalender tayang"
        description="Pantau jadwal publikasi otomatis dan perencanaan rilis konten Instagram (WITA)."
    >
        <div class="inline-flex items-center rounded-control border border-line-200 bg-surface p-0.5">
            <a href="{{ route($routeName, ['year' => $previousMonth->year, 'month' => $previousMonth->month]) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900" aria-label="Bulan sebelumnya">
                <x-heroicon-o-chevron-left class="h-4 w-4" aria-hidden="true" />
            </a>
            <a href="{{ route($routeName) }}" class="inline-flex h-8 items-center justify-center rounded-[6px] px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                Bulan ini
            </a>
            <a href="{{ route($routeName, ['year' => $nextMonth->year, 'month' => $nextMonth->month]) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900" aria-label="Bulan berikutnya">
                <x-heroicon-o-chevron-right class="h-4 w-4" aria-hidden="true" />
            </a>
        </div>
    </x-ui.page-header>

    <div class="grid items-start gap-5 xl:grid-cols-12">
        <x-ui.panel class="min-w-0 xl:col-span-8" :title="$monthLabel" description="Jadwal aktif penayangan konten" flush>
            <x-slot:actions>
                <span class="rounded-control bg-canvas-200 px-2 py-1 text-[10px] font-medium text-soft-500">{{ $eventCount }} konten</span>
            </x-slot:actions>

            <div class="overflow-x-auto">
                <div class="min-w-[640px]">
                    <div class="grid grid-cols-7 border-b border-line-100 bg-canvas-100/40 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-soft-400">
                        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $dayName)
                            <div class="py-2.5">{{ $dayName }}</div>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-7 divide-x divide-y divide-line-100">
                        @foreach ($calendarDays as $day)
                            @php
                                $isCurrentMonth = $day->isSameMonth($month);
                                $isToday = $day->isToday();
                                $dayEvents = $eventsByDate->get($day->toDateString(), collect());
                            @endphp
                            <div class="min-h-[96px] p-2 {{ $isCurrentMonth ? 'bg-surface' : 'bg-canvas-50/60' }}">
                                <div class="mb-1.5 flex items-center justify-between">
                                    <span @class([
                                        'inline-flex h-5 min-w-5 items-center justify-center rounded-control text-[10px] font-semibold tabular-nums',
                                        'bg-primary-600 px-1 text-primary-foreground' => $isToday,
                                        'text-navy-900' => $isCurrentMonth && ! $isToday,
                                        'text-soft-400' => ! $isCurrentMonth,
                                    ])>
                                        {{ $day->day }}
                                    </span>
                                    @if ($dayEvents->isNotEmpty())
                                        <span class="text-[9px] text-soft-400">{{ $dayEvents->count() }}</span>
                                    @endif
                                </div>

                                <div class="space-y-1">
                                    @foreach ($dayEvents->take(3) as $content)
                                        @php
                                            [$tone, $dot] = match ($content->status) {
                                                'APPROVED' => ['bg-warning-50 text-warning-700', 'bg-warning-600'],
                                                'PUBLISHED' => ['bg-success-50 text-success-700', 'bg-success-600'],
                                                default => ['bg-canvas-100 text-soft-500', 'bg-soft-400'],
                                            };
                                        @endphp
                                        <a
                                            href="{{ route($contentRoute, $content) }}"
                                            class="block rounded-[4px] px-1.5 py-1 transition hover:brightness-110 {{ $tone }}"
                                            title="{{ $content->title }} · {{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }} · {{ $content->status }}"
                                        >
                                            <span class="flex items-center gap-1.5">
                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dot }}"></span>
                                                <span class="truncate text-[10px] font-medium leading-tight">{{ $content->title }}</span>
                                            </span>
                                            <span class="mt-0.5 block pl-3 text-[9px] opacity-70">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }}</span>
                                        </a>
                                    @endforeach
                                    @if ($dayEvents->count() > 3)
                                        <p class="px-1 text-[9px] text-soft-400">+{{ $dayEvents->count() - 3 }} lagi</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-ui.panel>

        <x-ui.panel class="min-w-0 xl:col-span-4" title="Agenda" :description="$monthLabel" flush>
            <div class="divide-y divide-line-100">
                @forelse ($eventsByDate->flatten() as $content)
                    <a href="{{ route($contentRoute, $content) }}" class="flex items-start gap-3 px-5 py-3 transition hover:bg-canvas-100/50">
                        <div class="w-10 shrink-0 text-center">
                            <p class="text-[13px] font-semibold leading-none text-navy-900 tabular-nums">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'd') }}</p>
                            <p class="mt-1 text-[9px] uppercase tracking-wide text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'M') }}</p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="line-clamp-2 text-[12px] font-medium leading-snug text-navy-900">{{ $content->title }}</p>
                            <p class="mt-1 text-[10px] text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }} WITA · {{ $content->contentType?->name ?? 'Materi' }}</p>
                        </div>
                        <x-status-badge :status="$content->status" />
                    </a>
                @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-[12px] font-medium text-navy-900">Belum ada jadwal</p>
                        <p class="mt-1 text-[11px] text-soft-500">Tidak ada konten yang dijadwalkan bulan ini.</p>
                    </div>
                @endforelse
            </div>
        </x-ui.panel>
    </div>
</div>
@endsection
