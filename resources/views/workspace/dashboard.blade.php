@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('content')
@php
    $revisionItems = $tasks->where('status', 'REVISION')->values();
    $draftItems = $tasks->where('status', 'DRAFT')->values();
    $publicationTotal = collect($publicationTrend)->sum('count');
    $publicationMax = max(1, (int) collect($publicationTrend)->max('count'));
    $statusTotal = max(1, (int) array_sum($donutStatus));
    $statusPercent = fn (int $value): float => round(($value / $statusTotal) * 100, 1);
@endphp

<div class="space-y-6">
    {{-- Sapaan Kreator (Inline Vertikal di Atas KPI) --}}
    <section class="flex flex-col justify-between gap-4 rounded-surface border border-line-200 bg-surface px-6 py-5 shadow-surface sm:flex-row sm:items-center">
        <div>
            <h1 class="font-heading text-[26px] font-medium leading-tight tracking-tight text-navy-900">
                Halo, {{ auth()->user()?->name }}
            </h1>
            <p class="mt-1.5 text-[13px] text-soft-600">
                @if ($revisionItems->isNotEmpty())
                    Ada <strong class="font-semibold text-danger-700">{{ number_format($revisionItems->count()) }} konten perlu revisi</strong> dan {{ number_format((int) ($counts['DRAFT'] ?? 0)) }} draf aktif.
                @else
                    {{ number_format((int) ($counts['DRAFT'] ?? 0)) }} draf aktif · {{ number_format((int) ($counts['SUBMITTED'] ?? 0)) }} menunggu tinjauan admin.
                @endif
            </p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.contents.create') }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" />
                Buat konten baru
            </a>
            <a href="{{ route('admin.contents.index') }}" class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                Semua konten saya
            </a>
        </div>
    </section>

    {{-- 4 Kartu KPI Inline Horizontal dengan Gap --}}
    <section aria-label="Indikator utama" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Draf</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format((int) ($counts['DRAFT'] ?? 0)) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Belum dikirim</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Menunggu</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-primary-700 tabular-nums">{{ number_format((int) ($counts['SUBMITTED'] ?? 0)) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Sedang ditinjau</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Perlu revisi</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight {{ ((int) ($counts['REVISION'] ?? 0)) > 0 ? 'text-danger-700' : 'text-navy-900' }} tabular-nums">{{ number_format((int) ($counts['REVISION'] ?? 0)) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Butuh perbaikan</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Terbit</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-success-700 tabular-nums">{{ number_format((int) ($counts['PUBLISHED'] ?? 0)) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Sudah tayang</p>
        </div>
    </section>

    {{-- Prioritas Revisi (hanya tampil bila ada revisi) --}}
    @if ($revisionItems->isNotEmpty())
        <section class="rounded-surface border border-danger-200 bg-danger-50/70 p-5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-[14px] font-semibold text-danger-800">Perlu segera direvisi ({{ $revisionItems->count() }})</h2>
            </div>
            <ul class="mt-3 divide-y divide-danger-200/70">
                @foreach ($revisionItems as $item)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[13px] font-semibold text-navy-900">{{ $item->title }}</p>
                            <p class="mt-0.5 text-[12px] text-danger-800">{{ $item->review_note ?: 'Perlu penyesuaian sesuai arahan admin.' }}</p>
                        </div>
                        <a href="{{ route('admin.contents.edit', $item) }}" class="inline-flex min-h-8 shrink-0 items-center rounded-control bg-danger-700 px-3 text-[12px] font-medium text-primary-foreground transition hover:bg-danger-800">
                            Perbaiki sekarang
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- 2 Chart Interaktif (Seragam dengan Dashboard Admin) --}}
    <div class="grid items-start gap-5 lg:grid-cols-12">
        {{-- Area Chart: Aktivitas Publikasi Saya 7 Hari Terakhir --}}
        @php
            $chartWidth = 640;
            $chartHeight = 200;
            $padLeft = 34;
            $padRight = 18;
            $padTop = 22;
            $padBottom = 30;
            $plotWidth = $chartWidth - $padLeft - $padRight;
            $plotHeight = $chartHeight - $padTop - $padBottom;
            $trendCount = max(1, count($publicationTrend));
            $stepX = $trendCount > 1 ? $plotWidth / ($trendCount - 1) : 0;

            $areaCoords = [];
            foreach ($publicationTrend as $idx => $point) {
                $x = round($padLeft + ($idx * $stepX), 1);
                $ratio = $publicationMax > 0 ? ($point['count'] / $publicationMax) : 0;
                $y = round($padTop + $plotHeight - ($ratio * $plotHeight), 1);
                $areaCoords[] = [
                    'x' => $x,
                    'y' => $y,
                    'count' => (int) $point['count'],
                    'label' => $point['label'],
                    'short_label' => $point['short_label'],
                ];
            }

            $baselineY = $padTop + $plotHeight;
            $firstX = $areaCoords[0]['x'] ?? $padLeft;
            $lastX = $areaCoords[count($areaCoords) - 1]['x'] ?? ($padLeft + $plotWidth);

            $linePath = '';
            if (count($areaCoords) > 0) {
                $linePath = "M {$areaCoords[0]['x']},{$areaCoords[0]['y']}";
                for ($i = 1, $total = count($areaCoords); $i < $total; $i++) {
                    $prev = $areaCoords[$i - 1];
                    $curr = $areaCoords[$i];
                    $midX = round(($prev['x'] + $curr['x']) / 2, 1);
                    $linePath .= " C {$midX},{$prev['y']} {$midX},{$curr['y']} {$curr['x']},{$curr['y']}";
                }
            }
            $areaPath = $linePath !== ''
                ? "{$linePath} L {$lastX},{$baselineY} L {$firstX},{$baselineY} Z"
                : '';

            $yTicks = $publicationMax > 1
                ? [
                    ['step' => 0.0, 'label' => (int) $publicationMax],
                    ['step' => 0.5, 'label' => (int) round($publicationMax / 2)],
                    ['step' => 1.0, 'label' => 0],
                ]
                : [
                    ['step' => 0.0, 'label' => max(1, (int) $publicationMax)],
                    ['step' => 1.0, 'label' => 0],
                ];

            $areaPointsPayload = array_map(fn ($p) => [
                'count' => $p['count'],
                'label' => $p['label'],
                'short_label' => $p['short_label'],
            ], $areaCoords);
        @endphp

        <x-ui.panel class="lg:col-span-7" title="Aktivitas publikasi saya">
            <x-slot:actions>
                <a href="{{ route('admin.contents.index') }}" class="text-[11px] font-medium text-primary-700 hover:underline">Konten saya</a>
            </x-slot:actions>

            <div class="flex items-baseline justify-between gap-4">
                <p class="text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($publicationTotal) }}</p>
                <p data-area-summary-label data-default-label="7 hari terakhir (WITA)" class="text-[11px] text-soft-500">7 hari terakhir (WITA)</p>
            </div>

            <div
                data-area-chart-wrap
                data-area-points='@json($areaPointsPayload)'
                data-area-max="{{ max(1, (int) $publicationMax) }}"
                class="relative mt-4 w-full select-none"
            >
                <svg
                    data-dashboard-area-chart
                    viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}"
                    class="block h-[200px] w-full overflow-visible"
                    role="img"
                    tabindex="0"
                    aria-label="Area chart aktivitas publikasi saya tujuh hari terakhir"
                >
                    <defs>
                        <linearGradient id="simkontenWorkspaceAreaFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="var(--color-primary-600)" stop-opacity="0.42" />
                            <stop offset="55%" stop-color="var(--color-primary-600)" stop-opacity="0.18" />
                            <stop offset="100%" stop-color="var(--color-primary-600)" stop-opacity="0.02" />
                        </linearGradient>
                    </defs>

                    <g data-area-grid>
                        @foreach ($yTicks as $tick)
                            @php $gy = round($padTop + ($plotHeight * $tick['step']), 1); @endphp
                            <line
                                data-grid-line
                                x1="{{ $padLeft }}"
                                y1="{{ $gy }}"
                                x2="{{ $chartWidth - $padRight }}"
                                y2="{{ $gy }}"
                                stroke="{{ $tick['step'] === 1.0 ? 'var(--color-line-200)' : 'var(--color-line-100)' }}"
                                @if ($tick['step'] < 1.0) stroke-dasharray="3 4" @endif
                                stroke-width="1"
                            />
                            <text
                                x="{{ $padLeft - 8 }}"
                                y="{{ $gy + 3 }}"
                                text-anchor="end"
                                fill="var(--color-soft-500)"
                                font-size="10"
                            >{{ $tick['label'] }}</text>
                        @endforeach
                    </g>

                    @if ($areaPath !== '')
                        <path data-area-fill-path d="{{ $areaPath }}" fill="url(#simkontenWorkspaceAreaFill)" />
                        <path
                            data-area-line-path
                            d="{{ $linePath }}"
                            fill="none"
                            stroke="var(--color-primary-700)"
                            stroke-width="2.25"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    @endif

                    <line
                        data-area-crosshair
                        x1="0"
                        y1="{{ $padTop }}"
                        x2="0"
                        y2="{{ $baselineY }}"
                        stroke="var(--color-primary-600)"
                        stroke-dasharray="3 3"
                        stroke-width="1"
                        opacity="0"
                        class="pointer-events-none transition-opacity duration-150"
                    />
                    <circle
                        data-area-halo
                        cx="0"
                        cy="0"
                        r="10"
                        fill="var(--color-primary-600)"
                        opacity="0"
                        class="pointer-events-none transition-opacity duration-150"
                    />

                    <g data-area-points-layer>
                        @foreach ($areaCoords as $idx => $pt)
                            <g data-area-node="{{ $idx }}" class="cursor-pointer">
                                <title>{{ $pt['label'] }}: {{ $pt['count'] }} publikasi</title>
                                <circle
                                    data-area-dot="{{ $idx }}"
                                    cx="{{ $pt['x'] }}"
                                    cy="{{ $pt['y'] }}"
                                    r="3.5"
                                    fill="var(--color-surface)"
                                    stroke="var(--color-primary-700)"
                                    stroke-width="2"
                                    class="transition-all duration-150"
                                />
                                @if ($pt['count'] > 0)
                                    <text
                                        data-area-val="{{ $idx }}"
                                        x="{{ $pt['x'] }}"
                                        y="{{ max(12, $pt['y'] - 9) }}"
                                        text-anchor="middle"
                                        fill="var(--color-navy-900)"
                                        font-size="10"
                                        font-weight="600"
                                    >{{ $pt['count'] }}</text>
                                @endif
                                <text
                                    data-area-xlabel="{{ $idx }}"
                                    x="{{ $pt['x'] }}"
                                    y="{{ $chartHeight - 8 }}"
                                    text-anchor="middle"
                                    fill="var(--color-soft-500)"
                                    font-size="10"
                                >{{ $pt['short_label'] }}</text>
                            </g>
                        @endforeach
                    </g>
                </svg>

                <div
                    data-area-tooltip
                    role="status"
                    aria-live="polite"
                    class="pointer-events-none absolute top-0 left-0 z-20 hidden -translate-x-1/2 -translate-y-full rounded-control bg-strong px-2.5 py-1.5 text-[11px] leading-tight text-primary-foreground shadow-surface"
                >
                    <p data-area-tooltip-date class="font-medium opacity-85"></p>
                    <p data-area-tooltip-count class="mt-0.5 font-semibold tabular-nums"></p>
                </div>
            </div>
        </x-ui.panel>

        {{-- Donut Chart: Komposisi Status Konten Saya --}}
        @php
            $donutTotalReal = (int) array_sum($donutStatus);
            $donutRadius = 60;
            $donutCircumference = 2 * pi() * $donutRadius;
            $donutSegments = [
                ['key' => 'draft', 'label' => 'Draf', 'value' => (int) $donutStatus['draft'], 'color' => 'var(--color-warning-600)', 'dot' => 'bg-warning-600'],
                ['key' => 'submitted', 'label' => 'Menunggu', 'value' => (int) $donutStatus['submitted'], 'color' => 'var(--color-primary-400)', 'dot' => 'bg-primary-400'],
                ['key' => 'revision', 'label' => 'Revisi', 'value' => (int) $donutStatus['revision'], 'color' => 'var(--color-danger-600)', 'dot' => 'bg-danger-600'],
                ['key' => 'approved', 'label' => 'Disetujui', 'value' => (int) $donutStatus['approved'], 'color' => 'var(--color-primary-700)', 'dot' => 'bg-primary-700'],
                ['key' => 'published', 'label' => 'Terbit', 'value' => (int) $donutStatus['published'], 'color' => 'var(--color-success-600)', 'dot' => 'bg-success-600'],
            ];
            $offsetAccum = 0.0;
        @endphp

        <x-ui.panel class="lg:col-span-5" title="Komposisi status konten saya">
            <div data-donut-chart-wrap class="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
                <div class="relative shrink-0">
                    <svg
                        data-dashboard-donut-chart
                        viewBox="0 0 160 160"
                        class="h-40 w-40 -rotate-90 overflow-visible"
                        role="img"
                        aria-label="Donut chart distribusi status konten saya"
                    >
                        <circle
                            cx="80"
                            cy="80"
                            r="{{ $donutRadius }}"
                            fill="none"
                            stroke="var(--color-canvas-200)"
                            stroke-width="20"
                        />
                        @if ($donutTotalReal > 0)
                            @foreach ($donutSegments as $seg)
                                @if ($seg['value'] > 0)
                                    @php
                                        $segLen = ($seg['value'] / $donutTotalReal) * $donutCircumference;
                                        $dashArray = round($segLen, 2).' '.round($donutCircumference, 2);
                                        $dashOffset = round(-$offsetAccum, 2);
                                        $offsetAccum += $segLen;
                                        $pct = $statusPercent($seg['value']);
                                    @endphp
                                    <circle
                                        data-donut-segment="{{ $seg['key'] }}"
                                        data-label="{{ $seg['label'] }}"
                                        data-value="{{ number_format($seg['value']) }}"
                                        data-percent="{{ $pct }}%"
                                        tabindex="0"
                                        role="button"
                                        aria-label="{{ $seg['label'] }}: {{ $seg['value'] }} konten ({{ $pct }}%)"
                                        aria-pressed="false"
                                        cx="80"
                                        cy="80"
                                        r="{{ $donutRadius }}"
                                        fill="none"
                                        stroke="{{ $seg['color'] }}"
                                        stroke-width="20"
                                        stroke-dasharray="{{ $dashArray }}"
                                        stroke-dashoffset="{{ $dashOffset }}"
                                        class="cursor-pointer transition-all duration-150 focus:outline-none"
                                    >
                                        <title>{{ $seg['label'] }}: {{ $seg['value'] }} ({{ $pct }}%)</title>
                                    </circle>
                                @endif
                            @endforeach
                        @endif
                    </svg>
                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-3 text-center">
                        <span
                            data-donut-center-value
                            data-default-value="{{ number_format($donutTotalReal) }}"
                            class="text-[22px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums"
                        >{{ number_format($donutTotalReal) }}</span>
                        <span
                            data-donut-center-label
                            data-default-label="Konten"
                            class="mt-1 text-[10px] font-medium uppercase tracking-wider text-soft-500"
                        >Konten</span>
                    </div>
                </div>

                <div class="w-full flex-1 space-y-1">
                    @foreach ($donutSegments as $seg)
                        @php $pct = $donutTotalReal > 0 ? $statusPercent($seg['value']) : 0; @endphp
                        <button
                            type="button"
                            data-donut-legend="{{ $seg['key'] }}"
                            data-label="{{ $seg['label'] }}"
                            data-value="{{ number_format($seg['value']) }}"
                            data-percent="{{ $pct }}%"
                            aria-pressed="false"
                            class="flex w-full items-center justify-between gap-3 rounded-control px-2.5 py-1.5 text-left text-[12px] transition hover:bg-canvas-100"
                        >
                            <span class="flex items-center gap-2 text-soft-600">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $seg['dot'] }}"></span>
                                <span>{{ $seg['label'] }}</span>
                            </span>
                            <span class="font-medium text-navy-900 tabular-nums">
                                {{ number_format($seg['value']) }}
                                <span class="ml-1 text-[11px] font-normal text-soft-500">({{ $pct }}%)</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
        </x-ui.panel>
    </div>

    {{-- Panel Operasional Kreator --}}
    <div class="grid items-start gap-5 lg:grid-cols-12">
        <x-ui.panel class="lg:col-span-7" title="Draf aktif" description="Konten yang masih Anda susun sebelum dikirim">
            @if ($draftItems->isEmpty())
                <x-ui.empty-state title="Tidak ada draf aktif" description="Semua draf Anda sudah dikirim atau belum ada draf baru." />
            @else
                <ul class="divide-y divide-line-100">
                    @foreach ($draftItems as $content)
                        <li class="flex flex-wrap items-center gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[13px] font-semibold text-navy-900">{{ $content->title }}</p>
                                <p class="mt-0.5 text-[12px] text-soft-500">{{ $content->contentType?->name }}</p>
                            </div>
                            <x-status-badge :status="$content->status" />
                            <a href="{{ route('admin.contents.show', $content) }}" class="text-[12px] font-semibold text-primary-700 hover:underline">Buka</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel class="lg:col-span-5" title="Menunggu tinjauan" description="Kiriman Anda yang sedang diperiksa admin">
            @if ($submitted->isEmpty())
                <p class="text-[13px] text-soft-500">Tidak ada kiriman yang sedang ditinjau.</p>
            @else
                <ul class="divide-y divide-line-100">
                    @foreach ($submitted as $content)
                        <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="truncate text-[13px] font-medium text-navy-900">{{ $content->title }}</p>
                                <p class="mt-0.5 text-[11px] tabular-nums text-soft-500">{{ \App\Services\TimezoneService::formatHumanWita($content->submitted_at) }}</p>
                            </div>
                            <a href="{{ route('admin.contents.show', $content) }}" class="shrink-0 text-[12px] font-semibold text-primary-700 hover:underline">Buka</a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel class="lg:col-span-7" title="Jadwal tayang Instagram" description="Konten Anda yang sudah disetujui dan dijadwalkan">
            <x-slot:actions>
                <a href="{{ route('workspace.schedules') }}" class="text-[11px] font-medium text-primary-700 hover:underline">Semua jadwal</a>
            </x-slot:actions>

            @if ($schedules->isEmpty())
                <p class="text-[13px] text-soft-500">Belum ada jadwal tayang aktif.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[13px]">
                        <thead class="border-b border-line-100 text-[11px] text-soft-500">
                            <tr>
                                <th class="py-2 pr-4 font-medium">Konten</th>
                                <th class="py-2 pr-4 font-medium">Jadwal (WITA)</th>
                                <th class="py-2 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line-100">
                            @foreach ($schedules as $content)
                                <tr>
                                    <td class="py-2.5 pr-4 font-medium text-navy-900">
                                        <a href="{{ route('admin.contents.show', $content) }}" class="hover:text-primary-700 hover:underline">{{ $content->title }}</a>
                                    </td>
                                    <td class="py-2.5 pr-4 tabular-nums text-soft-600">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) }}</td>
                                    <td class="py-2.5"><x-status-badge :status="$content->status" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panel>

        <x-ui.panel class="lg:col-span-5" title="Notifikasi" description="Aktivitas terbaru untuk akun Anda" flush>
            <x-slot:actions>
                <a href="{{ route('admin.notifications.index') }}" class="text-[11px] font-medium text-primary-700 hover:underline">Semua</a>
            </x-slot:actions>

            @forelse ($recentNotifications as $notification)
                <a href="{{ route('admin.notifications.index') }}" class="flex gap-3 border-b border-line-100 px-5 py-3.5 transition last:border-0 hover:bg-canvas-100/60">
                    <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full {{ $notification->read_at ? 'bg-line-300' : 'bg-primary-600' }}"></span>
                    <div class="min-w-0">
                        <p class="truncate text-[12px] font-medium text-navy-900">{{ $notification->title }}</p>
                        <p class="mt-0.5 line-clamp-2 text-[11px] leading-relaxed text-soft-500">{{ $notification->message }}</p>
                        <p class="mt-1 text-[10px] text-soft-400">{{ $notification->created_at?->locale('id')->diffForHumans() }}</p>
                    </div>
                </a>
            @empty
                <div class="px-5 py-8 text-center text-[12px] text-soft-500">Belum ada notifikasi.</div>
            @endforelse
        </x-ui.panel>
    </div>
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const areaWrap = document.querySelector('[data-area-chart-wrap]');
            if (areaWrap) {
                const svg = areaWrap.querySelector('[data-dashboard-area-chart]');
                const fillPath = areaWrap.querySelector('[data-area-fill-path]');
                const linePath = areaWrap.querySelector('[data-area-line-path]');
                const gridLines = Array.from(areaWrap.querySelectorAll('[data-grid-line]'));
                const crosshair = areaWrap.querySelector('[data-area-crosshair]');
                const halo = areaWrap.querySelector('[data-area-halo]');
                const tooltip = areaWrap.querySelector('[data-area-tooltip]');
                const tooltipDate = areaWrap.querySelector('[data-area-tooltip-date]');
                const tooltipCount = areaWrap.querySelector('[data-area-tooltip-count]');
                const summaryLabel = areaWrap.closest('section, div.rounded-surface')?.querySelector('[data-area-summary-label]');

                const pointsData = JSON.parse(areaWrap.dataset.areaPoints || '[]');
                const maxVal = Math.max(1, Number(areaWrap.dataset.areaMax || 1));
                const chartHeight = 200;
                const padLeft = 34;
                const padRight = 18;
                const padTop = 22;
                const padBottom = 30;
                const plotHeight = chartHeight - padTop - padBottom;
                const baselineY = padTop + plotHeight;

                let currentWidth = 640;
                let coords = [];
                let activeIdx = -1;

                const rebuildGeometry = (width) => {
                    currentWidth = Math.max(280, Math.round(width));
                    const plotWidth = currentWidth - padLeft - padRight;
                    const count = Math.max(1, pointsData.length);
                    const stepX = count > 1 ? plotWidth / (count - 1) : 0;

                    svg?.setAttribute('viewBox', `0 0 ${currentWidth} ${chartHeight}`);
                    gridLines.forEach((line) => line.setAttribute('x2', String(currentWidth - padRight)));

                    coords = pointsData.map((pt, idx) => {
                        const x = Math.round((padLeft + idx * stepX) * 10) / 10;
                        const y = Math.round((padTop + plotHeight - (pt.count / maxVal) * plotHeight) * 10) / 10;
                        return { ...pt, x, y };
                    });

                    if (coords.length > 0 && linePath && fillPath) {
                        let d = `M ${coords[0].x},${coords[0].y}`;
                        for (let i = 1; i < coords.length; i++) {
                            const prev = coords[i - 1];
                            const curr = coords[i];
                            const midX = Math.round(((prev.x + curr.x) / 2) * 10) / 10;
                            d += ` C ${midX},${prev.y} ${midX},${curr.y} ${curr.x},${curr.y}`;
                        }
                        linePath.setAttribute('d', d);
                        fillPath.setAttribute('d', `${d} L ${coords[coords.length - 1].x},${baselineY} L ${coords[0].x},${baselineY} Z`);
                    }

                    coords.forEach((pt, idx) => {
                        const dot = areaWrap.querySelector(`[data-area-dot="${idx}"]`);
                        const val = areaWrap.querySelector(`[data-area-val="${idx}"]`);
                        const xlabel = areaWrap.querySelector(`[data-area-xlabel="${idx}"]`);
                        dot?.setAttribute('cx', String(pt.x));
                        dot?.setAttribute('cy', String(pt.y));
                        val?.setAttribute('x', String(pt.x));
                        val?.setAttribute('y', String(Math.max(12, pt.y - 9)));
                        xlabel?.setAttribute('x', String(pt.x));
                    });

                    if (activeIdx >= 0 && coords[activeIdx]) {
                        showPoint(activeIdx);
                    }
                };

                const hidePoint = () => {
                    activeIdx = -1;
                    crosshair?.setAttribute('opacity', '0');
                    halo?.setAttribute('opacity', '0');
                    tooltip?.classList.add('hidden');
                    coords.forEach((_, idx) => {
                        const dot = areaWrap.querySelector(`[data-area-dot="${idx}"]`);
                        dot?.setAttribute('r', '3.5');
                        dot?.setAttribute('stroke-width', '2');
                    });
                    if (summaryLabel) {
                        summaryLabel.textContent = summaryLabel.dataset.defaultLabel || 'Total 7 hari terakhir';
                    }
                };

                const showPoint = (idx) => {
                    const pt = coords[idx];
                    if (!pt) return;
                    activeIdx = idx;

                    crosshair?.setAttribute('x1', String(pt.x));
                    crosshair?.setAttribute('x2', String(pt.x));
                    crosshair?.setAttribute('opacity', '0.7');

                    halo?.setAttribute('cx', String(pt.x));
                    halo?.setAttribute('cy', String(pt.y));
                    halo?.setAttribute('opacity', '0.2');

                    coords.forEach((_, i) => {
                        const dot = areaWrap.querySelector(`[data-area-dot="${i}"]`);
                        const isCur = i === idx;
                        dot?.setAttribute('r', isCur ? '5.5' : '3.5');
                        dot?.setAttribute('stroke-width', isCur ? '2.5' : '2');
                    });

                    if (tooltip && tooltipDate && tooltipCount) {
                        tooltipDate.textContent = pt.label;
                        tooltipCount.textContent = `${pt.count} publikasi`;
                        tooltip.classList.remove('hidden');

                        const clampedX = Math.max(54, Math.min(currentWidth - 54, pt.x));
                        const topY = Math.max(46, pt.y - 12);
                        tooltip.style.left = `${clampedX}px`;
                        tooltip.style.top = `${topY}px`;
                    }

                    if (summaryLabel) {
                        summaryLabel.textContent = `${pt.label} · ${pt.count} publikasi`;
                    }
                };

                if (typeof ResizeObserver !== 'undefined') {
                    const ro = new ResizeObserver((entries) => {
                        for (const entry of entries) {
                            rebuildGeometry(entry.contentRect.width);
                        }
                    });
                    ro.observe(areaWrap);
                }
                rebuildGeometry(areaWrap.clientWidth || 640);

                svg?.addEventListener('pointermove', (event) => {
                    if (coords.length === 0) return;
                    const rect = svg.getBoundingClientRect();
                    const relX = ((event.clientX - rect.left) / (rect.width || 1)) * currentWidth;
                    let nearest = 0;
                    let bestDist = Infinity;
                    coords.forEach((pt, idx) => {
                        const d = Math.abs(pt.x - relX);
                        if (d < bestDist) {
                            bestDist = d;
                            nearest = idx;
                        }
                    });
                    showPoint(nearest);
                });

                svg?.addEventListener('pointerleave', hidePoint);
                svg?.addEventListener('blur', hidePoint);
                svg?.addEventListener('keydown', (event) => {
                    if (coords.length === 0) return;
                    if (event.key === 'ArrowRight') {
                        event.preventDefault();
                        showPoint(activeIdx < 0 ? 0 : (activeIdx + 1) % coords.length);
                    } else if (event.key === 'ArrowLeft') {
                        event.preventDefault();
                        showPoint(activeIdx <= 0 ? coords.length - 1 : activeIdx - 1);
                    } else if (event.key === 'Escape') {
                        hidePoint();
                    }
                });
            }

            const donutWrap = document.querySelector('[data-donut-chart-wrap]');
            if (donutWrap) {
                const segments = Array.from(donutWrap.querySelectorAll('[data-donut-segment]'));
                const legends = Array.from(donutWrap.querySelectorAll('[data-donut-legend]'));
                const centerVal = donutWrap.querySelector('[data-donut-center-value]');
                const centerLabel = donutWrap.querySelector('[data-donut-center-label]');

                let pinnedKey = null;

                const applyDonutState = (key) => {
                    const activeKey = key ?? pinnedKey;

                    segments.forEach((seg) => {
                        const isMatch = activeKey !== null && seg.dataset.donutSegment === activeKey;
                        seg.setAttribute('stroke-width', isMatch ? '24' : '20');
                        seg.style.opacity = activeKey === null || isMatch ? '1' : '0.35';
                        seg.setAttribute('aria-pressed', pinnedKey === seg.dataset.donutSegment ? 'true' : 'false');
                    });

                    legends.forEach((btn) => {
                        const isMatch = activeKey !== null && btn.dataset.donutLegend === activeKey;
                        btn.classList.toggle('bg-canvas-100', isMatch);
                        btn.classList.toggle('ring-1', isMatch);
                        btn.classList.toggle('ring-line-200', isMatch);
                        btn.setAttribute('aria-pressed', pinnedKey === btn.dataset.donutLegend ? 'true' : 'false');
                    });

                    if (activeKey && centerVal && centerLabel) {
                        const source = legends.find((b) => b.dataset.donutLegend === activeKey)
                            || segments.find((s) => s.dataset.donutSegment === activeKey);
                        if (source) {
                            centerVal.textContent = source.dataset.value || '0';
                            centerLabel.textContent = `${source.dataset.label} · ${source.dataset.percent}`;
                            return;
                        }
                    }

                    if (centerVal && centerLabel) {
                        centerVal.textContent = centerVal.dataset.defaultValue || '0';
                        centerLabel.textContent = centerLabel.dataset.defaultLabel || 'Konten';
                    }
                };

                const togglePin = (key) => {
                    pinnedKey = pinnedKey === key ? null : key;
                    applyDonutState(pinnedKey);
                };

                segments.forEach((seg) => {
                    const key = seg.dataset.donutSegment;
                    seg.addEventListener('pointerenter', () => applyDonutState(key));
                    seg.addEventListener('pointerleave', () => applyDonutState(null));
                    seg.addEventListener('focus', () => applyDonutState(key));
                    seg.addEventListener('blur', () => applyDonutState(null));
                    seg.addEventListener('click', () => togglePin(key));
                    seg.addEventListener('keydown', (event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            togglePin(key);
                        }
                    });
                });

                legends.forEach((btn) => {
                    const key = btn.dataset.donutLegend;
                    btn.addEventListener('pointerenter', () => applyDonutState(key));
                    btn.addEventListener('pointerleave', () => applyDonutState(null));
                    btn.addEventListener('focus', () => applyDonutState(key));
                    btn.addEventListener('blur', () => applyDonutState(null));
                    btn.addEventListener('click', () => togglePin(key));
                });
            }
        });
    </script>
@endonce
@endsection
