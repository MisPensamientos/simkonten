@props(['active' => 'contents', 'title' => 'Laporan', 'description' => null])

@php
    $tabs = [
        'contents' => ['label' => 'Informasi Konten', 'route' => 'admin.reports.contents'],
        'media' => ['label' => 'Media Konten', 'route' => 'admin.reports.media'],
        'schedules' => ['label' => 'Informasi Jadwal', 'route' => 'admin.reports.schedules'],
        'publications' => ['label' => 'Riwayat Publikasi', 'route' => 'admin.reports.publications'],
        'performance' => ['label' => 'Performa Konten', 'route' => 'admin.reports.performance'],
    ];
@endphp

<div class="space-y-5">
    {{-- Kop Cetak Khusus Print --}}
    <div data-print-only class="hidden border-b border-line-200 pb-4">
        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-soft-500">
            Sistem Informasi Manajemen Konten dan Publikasi Media Sosial (SIMKONTEN)
        </p>
        <h1 class="mt-1 text-xl font-semibold text-navy-900">{{ $title }}</h1>
        <p class="mt-1 text-xs text-soft-500">
            Dicetak pada {{ \App\Services\TimezoneService::formatHumanWita(now()) }}
        </p>
    </div>

    <div data-print-hide>
        <x-ui.page-header
            :title="$title"
            :description="$description"
        >
            {{ $slot ?? '' }}
            <x-ui.button variant="secondary" type="button" onclick="window.print()">
                <x-heroicon-o-printer class="size-4" aria-hidden="true" />
                Cetak Laporan
            </x-ui.button>
        </x-ui.page-header>
    </div>

    @if (session('success'))
        <div data-print-hide>
            <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
        </div>
    @endif

    @if (session('report_warnings'))
        <div data-print-hide>
            <x-ui.alert tone="warning" title="Catatan sinkronisasi">
                <ul class="list-disc pl-4 space-y-0.5 text-xs">
                    @foreach (session('report_warnings') as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        </div>
    @endif

    <nav data-print-hide aria-label="Jenis laporan" class="inline-flex flex-wrap items-center gap-1 rounded-surface border border-line-100 bg-surface p-1">
        @foreach ($tabs as $key => $tab)
            @php $isActive = $active === $key; @endphp
            <a
                href="{{ route($tab['route']) }}"
                @if ($isActive) aria-current="page" @endif
                @class([
                    'inline-flex shrink-0 items-center rounded-control px-3 py-1.5 text-[12px] font-medium transition',
                    'bg-primary-700 text-primary-foreground shadow-xs' => $isActive,
                    'text-soft-600 hover:bg-canvas-100 hover:text-navy-900' => ! $isActive,
                ])
            >
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
