@props([
    'active' => 'contents',
    'title' => 'Laporan',
    'description' => null,
    'totalCount' => null,
    'periodLabel' => null,
])

@php
    $tabs = [
        'contents' => ['label' => 'Informasi Konten', 'route' => 'admin.reports.contents'],
        'activity-logs' => ['label' => 'Log Aktivitas', 'route' => 'admin.reports.activity-logs'],
        'schedules' => ['label' => 'Informasi Jadwal', 'route' => 'admin.reports.schedules'],
        'publications' => ['label' => 'Riwayat Publikasi', 'route' => 'admin.reports.publications'],
        'performance' => ['label' => 'Performa Konten', 'route' => 'admin.reports.performance'],
    ];

    $printedAt = \App\Services\TimezoneService::formatHumanWita(now());
    $printerName = auth()->user()?->name ?? 'Administrator';
@endphp

<div class="space-y-5">
    {{-- Kop Laporan Resmi Khusus Cetak / PDF --}}
    <div data-print-only class="hidden">
        <div class="print-report-kop">
            <p class="print-report-kop-org">Sistem Informasi Manajemen Konten dan Publikasi Media Sosial</p>
            <p class="print-report-kop-sub">SIMKONTEN · Laporan Administrasi &amp; Operasional Resmi</p>
        </div>

        <h1 class="print-report-title">{{ $title }}</h1>

        <table class="print-report-meta" aria-label="Metadata laporan">
            <tbody>
                <tr>
                    <td style="width: 18%; font-weight: 700;">Periode / Filter</td>
                    <td style="width: 34%;">: {{ $periodLabel ?: 'Semua data' }}</td>
                    <td style="width: 18%; font-weight: 700;">Tanggal Cetak</td>
                    <td style="width: 30%;">: {{ $printedAt }}</td>
                </tr>
                <tr>
                    <td style="font-weight: 700;">Jumlah Data</td>
                    <td>: {{ $totalCount !== null ? number_format((int) $totalCount, 0, ',', '.') . ' data' : '-' }}</td>
                    <td style="font-weight: 700;">Dicetak Oleh</td>
                    <td>: {{ $printerName }}</td>
                </tr>
            </tbody>
        </table>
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
