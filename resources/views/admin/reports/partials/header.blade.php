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
    {{-- Kop Laporan Resmi Khusus Cetak / PDF (Template SIMEDIA — Kantor Imigrasi Kelas I TPI Banjarmasin) --}}
    <div data-print-only class="hidden">
        <div class="print-meta-top">Tanggal Cetak: {{ $printedAt }}</div>

        <div class="print-report-kop">
            <table class="print-report-kop-table" aria-label="Kop surat instansi">
                <tbody>
                    <tr>
                        <td class="print-report-kop-logo-cell">
                            <img
                                src="{{ asset('images/logo-imigrasi-banjarmasin.jpg') }}"
                                alt="Logo Kantor Imigrasi Kelas I TPI Banjarmasin"
                                class="print-report-kop-logo"
                            >
                        </td>
                        <td class="print-report-kop-text-cell">
                            <p class="print-report-kop-org">KANTOR IMIGRASI KELAS I TPI BANJARMASIN</p>
                            <p class="print-report-kop-sub">Kementerian Imigrasi dan Pemasyarakatan Republik Indonesia</p>
                            <p class="print-report-kop-addr">
                                Jl. A. Yani Km. 22, Kel. Landasan Ulin Tengah, Kec. Liang Anggang, Kota Banjarbaru, Kalimantan Selatan 70723 · banjarmasin.imigrasi.go.id
                            </p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="print-report-title-block">
            <h1 class="print-report-title">{{ $title }}</h1>
            <p class="print-report-subtitle">
                Periode / Filter: {{ $periodLabel ?: 'Semua data' }}
                &middot; Jumlah Data: {{ $totalCount !== null ? number_format((int) $totalCount, 0, ',', '.') . ' data' : '-' }}
                &middot; Dicetak oleh: {{ $printerName }}
            </p>
        </div>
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
