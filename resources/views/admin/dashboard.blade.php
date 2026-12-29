@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('breadcrumb')
    <span class="font-medium text-soft-500">Ruang kerja</span>
@endsection

@section('content')
@php
    $publicationTotal = collect($publicationTrend)->sum('count');
    $createdTotal = collect($publicationTrend)->sum('created');
    $publicationMax = max(
        1,
        (int) collect($publicationTrend)->max('count'),
        (int) collect($publicationTrend)->max('created')
    );
    $statusTotal = max(1, (int) array_sum($donutStatus));
    $statusPercent = fn (int $value): float => round(($value / $statusTotal) * 100, 1);
    $pendingReviewCount = (int) ($statusCounts->get(\App\Models\Content::STATUS_SUBMITTED, 0));
@endphp

<div class="space-y-6">
    {{-- Sapaan Administrator (Inline Vertikal di Atas KPI) --}}
    <section class="flex flex-col justify-between gap-4 rounded-surface border border-line-200 bg-surface px-6 py-5 shadow-surface sm:flex-row sm:items-center">
        <div>
            <h1 class="font-heading text-[26px] font-medium leading-tight tracking-tight text-navy-900">
                Halo, {{ auth()->user()?->name }}
            </h1>
            <p class="mt-1.5 text-[13px] text-soft-600">
                @if ($pendingReviewCount > 0)
                    Ada <strong class="font-semibold text-navy-900">{{ number_format($pendingReviewCount) }} konten</strong> menunggu tinjauan dan {{ number_format($kpis['scheduled']) }} jadwal aktif di kalender Instagram.
                @else
                    Tidak ada antrean tinjauan tertunda · {{ number_format($kpis['scheduled']) }} jadwal aktif di kalender Instagram.
                @endif
            </p>
        </div>
        <div class="flex shrink-0 flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.review.index') }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                <x-heroicon-o-clipboard-document-check class="h-4 w-4" aria-hidden="true" />
                Buka tinjauan
            </a>
            <a href="{{ route('admin.contents.index') }}" class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                Kelola konten
            </a>
        </div>
    </section>

    {{-- Inline Horizontal KPI Cards --}}
    <section aria-label="Indikator utama" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Total konten</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($kpis['total_content']) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Seluruh materi</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Disetujui</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($kpis['in_progress']) }}</p>
            <p class="mt-1.5 text-xs {{ $kpis['overdue'] > 0 ? 'font-medium text-danger-700' : 'text-soft-500' }}">{{ $kpis['overdue'] > 0 ? $kpis['overdue'].' lewat jadwal' : 'Sesuai jadwal' }}</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Terjadwal</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($kpis['scheduled']) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Auto-publish IG</p>
        </div>
        <div class="rounded-surface border border-line-200 bg-surface px-5 py-4">
            <p class="text-xs font-medium text-soft-500">Terbit</p>
            <p class="mt-1.5 text-[26px] font-semibold leading-none tracking-tight text-success-700 tabular-nums">{{ number_format($kpis['published']) }}</p>
            <p class="mt-1.5 text-xs text-soft-500">Sudah tayang</p>
        </div>
    </section>

    <div class="grid items-start gap-5 lg:grid-cols-12">
        {{-- Area Chart: Aktivitas Publikasi 7 Hari Terakhir (Fleksibel & Interaktif) --}}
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
                $pubCount = (int) ($point['count'] ?? 0);
                $createdCount = (int) ($point['created'] ?? 0);
                $yPub = round($padTop + $plotHeight - (($pubCount / $publicationMax) * $plotHeight), 1);
                $yCreated = round($padTop + $plotHeight - (($createdCount / $publicationMax) * $plotHeight), 1);
                $areaCoords[] = [
                    'x' => $x,
                    'y' => $yPub,
                    'y_created' => $yCreated,
                    'count' => $pubCount,
                    'created' => $createdCount,
                    'label' => $point['label'],
                    'short_label' => $point['short_label'],
                ];
            }

            $baselineY = $padTop + $plotHeight;
            $firstX = $areaCoords[0]['x'] ?? $padLeft;
            $lastX = $areaCoords[count($areaCoords) - 1]['x'] ?? ($padLeft + $plotWidth);

            $linePath = '';
            $createdLinePath = '';
            if (count($areaCoords) > 0) {
                $linePath = "M {$areaCoords[0]['x']},{$areaCoords[0]['y']}";
                $createdLinePath = "M {$areaCoords[0]['x']},{$areaCoords[0]['y_created']}";
                for ($i = 1, $total = count($areaCoords); $i < $total; $i++) {
                    $curr = $areaCoords[$i];
                    $linePath .= " L {$curr['x']},{$curr['y']}";
                    $createdLinePath .= " L {$curr['x']},{$curr['y_created']}";
                }
            }
            $areaPath = $linePath !== ''
                ? "{$linePath} L {$lastX},{$baselineY} L {$firstX},{$baselineY} Z"
                : '';
            $createdAreaPath = $createdLinePath !== ''
                ? "{$createdLinePath} L {$lastX},{$baselineY} L {$firstX},{$baselineY} Z"
                : '';

            $yTickSteps = $publicationMax >= 4
                ? [0.0, 0.25, 0.5, 0.75, 1.0]
                : ($publicationMax >= 2 ? [0.0, 0.5, 1.0] : [0.0, 1.0]);
            $yTicks = array_map(fn (float $step) => [
                'step' => $step,
                'label' => (int) round($publicationMax * (1 - $step)),
            ], $yTickSteps);

            $areaPointsPayload = array_map(fn ($p) => [
                'count' => $p['count'],
                'created' => $p['created'],
                'label' => $p['label'],
                'short_label' => $p['short_label'],
            ], $areaCoords);
        @endphp

        <x-ui.panel class="lg:col-span-7" title="Aktivitas publikasi">
            <x-slot:actions>
                <a href="{{ route('admin.reports.performance') }}" class="text-[11px] font-medium text-primary-700 hover:underline">Laporan performa</a>
            </x-slot:actions>

            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <div class="flex items-baseline gap-2.5">
                    <p class="text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($createdTotal) }}</p>
                    <span class="text-[11.5px] text-soft-500">konten · <strong class="font-semibold text-navy-900 tabular-nums">{{ number_format($publicationTotal) }}</strong> terbit</span>
                </div>
                <div class="flex items-center gap-3 text-[11px] text-soft-500">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-primary-500" aria-hidden="true"></span>
                        Konten
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="h-2 w-2 rounded-full bg-success-600" aria-hidden="true"></span>
                        Terbit
                    </span>
                    <span data-area-summary-label data-default-label="30 hari (WITA)" class="hidden sm:inline">30 hari (WITA)</span>
                </div>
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
                    class="block h-[220px] w-full overflow-visible"
                    role="img"
                    tabindex="0"
                    aria-label="Area chart aktivitas konten dan publikasi 30 hari terakhir"
                >
                    <defs>
                        <linearGradient id="simkontenCreatedFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="var(--color-primary-500)" stop-opacity="0.32" />
                            <stop offset="100%" stop-color="var(--color-primary-500)" stop-opacity="0" />
                        </linearGradient>
                        <linearGradient id="simkontenAreaFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="var(--color-success-600)" stop-opacity="0.22" />
                            <stop offset="100%" stop-color="var(--color-success-600)" stop-opacity="0" />
                        </linearGradient>
                    </defs>

                    {{-- Grid Horizontal Putus-Putus Halus (Gaya SIMEDIA) --}}
                    <g data-area-grid>
                        @foreach ($yTicks as $tick)
                            @php $gy = round($padTop + ($plotHeight * $tick['step']), 1); @endphp
                            <line
                                data-grid-line
                                x1="{{ $padLeft }}"
                                y1="{{ $gy }}"
                                x2="{{ $chartWidth - $padRight }}"
                                y2="{{ $gy }}"
                                stroke="var(--color-line-100)"
                                stroke-dasharray="3 3"
                                stroke-width="1"
                            />
                            <text
                                x="{{ $padLeft - 8 }}"
                                y="{{ $gy + 3.5 }}"
                                text-anchor="end"
                                fill="var(--color-soft-500)"
                                font-size="10.5"
                            >{{ $tick['label'] }}</text>
                        @endforeach
                    </g>

                    {{-- Seri 1: Konten dibuat + Seri 2: Publikasi terbit (Garis Patah 30 Hari Gaya SIMEDIA) --}}
                    @if ($createdAreaPath !== '')
                        <path data-created-fill-path d="{{ $createdAreaPath }}" fill="url(#simkontenCreatedFill)" />
                        <path
                            data-created-line-path
                            d="{{ $createdLinePath }}"
                            fill="none"
                            stroke="var(--color-primary-500)"
                            stroke-width="2"
                            stroke-linecap="square"
                            stroke-linejoin="miter"
                        />
                    @endif
                    @if ($areaPath !== '')
                        <path data-area-fill-path d="{{ $areaPath }}" fill="url(#simkontenAreaFill)" />
                        <path
                            data-area-line-path
                            d="{{ $linePath }}"
                            fill="none"
                            stroke="var(--color-success-600)"
                            stroke-width="2"
                            stroke-linecap="square"
                            stroke-linejoin="miter"
                        />
                    @endif

                    {{-- Crosshair Vertikal & Active Dots (muncul saat hover) --}}
                    <line
                        data-area-crosshair
                        x1="0"
                        y1="{{ $padTop }}"
                        x2="0"
                        y2="{{ $baselineY }}"
                        stroke="var(--color-line-200)"
                        stroke-width="1"
                        opacity="0"
                        class="pointer-events-none transition-opacity duration-100"
                    />
                    <circle
                        data-created-active-dot
                        cx="0"
                        cy="0"
                        r="4"
                        fill="var(--color-primary-500)"
                        stroke="var(--color-surface)"
                        stroke-width="2"
                        opacity="0"
                        class="pointer-events-none transition-opacity duration-100"
                    />
                    <circle
                        data-area-active-dot
                        cx="0"
                        cy="0"
                        r="4"
                        fill="var(--color-success-600)"
                        stroke="var(--color-surface)"
                        stroke-width="2"
                        opacity="0"
                        class="pointer-events-none transition-opacity duration-100"
                    />

                    {{-- Label Sumbu X Berjarak Rapi (tiap 5 hari + tanggal akhir) --}}
                    <g data-area-points-layer>
                        @foreach ($areaCoords as $idx => $pt)
                            @php
                                $showXLabel = ($idx % 5 === 0 && $idx <= count($areaCoords) - 4) || $idx === count($areaCoords) - 1;
                            @endphp
                            @if ($showXLabel)
                                <text
                                    data-area-xlabel="{{ $idx }}"
                                    x="{{ $pt['x'] }}"
                                    y="{{ $chartHeight - 8 }}"
                                    text-anchor="{{ $idx === count($areaCoords) - 1 ? 'end' : ($idx === 0 ? 'start' : 'middle') }}"
                                    fill="var(--color-soft-500)"
                                    font-size="10.5"
                                >{{ $pt['short_label'] }}</text>
                            @endif
                        @endforeach
                    </g>
                </svg>

                {{-- Floating Tooltip Interaktif 2-Seri (Gaya Popover SIMEDIA) --}}
                <div
                    data-area-tooltip
                    role="status"
                    aria-live="polite"
                    class="pointer-events-none absolute top-0 left-0 z-20 hidden min-w-[168px] -translate-x-1/2 -translate-y-full rounded-lg border border-line-200 bg-surface px-3 py-2 text-[11.5px] leading-snug text-navy-900 shadow-md"
                >
                    <p data-area-tooltip-date class="mb-1.5 font-semibold text-navy-900"></p>
                    <div class="space-y-1">
                        <div class="flex items-center justify-between gap-4">
                            <span class="flex items-center gap-1.5 text-soft-500">
                                <span class="h-2 w-2 rounded-full bg-primary-500" aria-hidden="true"></span>
                                Konten dibuat
                            </span>
                            <span data-area-tooltip-created class="font-semibold tabular-nums text-navy-900"></span>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <span class="flex items-center gap-1.5 text-soft-500">
                                <span class="h-2 w-2 rounded-full bg-success-600" aria-hidden="true"></span>
                                Terbit
                            </span>
                            <span data-area-tooltip-count class="font-semibold tabular-nums text-navy-900"></span>
                        </div>
                    </div>
                </div>
            </div>
        </x-ui.panel>

        {{-- Donut Chart: Komposisi Status Konten (Interaktif Dua Arah) --}}
        @php
            $donutTotalReal = (int) array_sum($donutStatus);
            $donutRadius = 60;
            $donutCircumference = 2 * pi() * $donutRadius;
            $donutSegments = [
                ['key' => 'draft', 'label' => 'Draf', 'value' => (int) $donutStatus['draft'], 'color' => 'var(--color-warning-600)', 'dot' => 'bg-warning-600'],
                ['key' => 'in_progress', 'label' => 'Disetujui', 'value' => (int) $donutStatus['in_progress'], 'color' => 'var(--color-primary-600)', 'dot' => 'bg-primary-600'],
                ['key' => 'published', 'label' => 'Terbit', 'value' => (int) $donutStatus['published'], 'color' => 'var(--color-success-600)', 'dot' => 'bg-success-600'],
            ];
            $offsetAccum = 0.0;
        @endphp

        <x-ui.panel class="lg:col-span-5" title="Komposisi status konten">
            <div data-donut-chart-wrap class="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
                <div class="relative shrink-0">
                    <svg
                        data-dashboard-donut-chart
                        viewBox="0 0 160 160"
                        class="h-40 w-40 -rotate-90 overflow-visible"
                        role="img"
                        aria-label="Donut chart distribusi status konten"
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
                            class="flex w-full items-center justify-between gap-3 rounded-control px-2.5 py-2 text-left text-[12px] transition hover:bg-canvas-100"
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

            @if ($publicationByPlatform->isNotEmpty())
                <div class="mt-5 border-t border-line-100 pt-4">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-soft-400">Publikasi per platform</p>
                    <dl class="mt-2.5 space-y-2">
                        @foreach ($publicationByPlatform as $platform)
                            <div class="flex items-center justify-between gap-3 text-[12px]">
                                <dt class="truncate text-soft-500">{{ $platform->name }}</dt>
                                <dd class="font-medium text-navy-900 tabular-nums">{{ number_format($platform->total) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            @endif
        </x-ui.panel>
    </div>

    <div class="grid items-start gap-5 lg:grid-cols-12">
        <x-ui.panel class="lg:col-span-7" title="Jadwal terdekat" description="Konten yang akan tayang" flush>
            <x-slot:actions>
                <a href="{{ route('admin.calendar') }}" class="text-[11px] font-medium text-primary-700 hover:underline">Kalender</a>
            </x-slot:actions>

            @if ($overdueContents->isNotEmpty())
                <div class="border-b border-line-100 bg-danger-50/60 px-5 py-3">
                    @foreach ($overdueContents as $content)
                        <a href="{{ route('admin.contents.show', $content) }}" class="flex items-center gap-2 text-[12px] font-medium text-danger-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-danger-600"></span>
                            {{ $content->title }} melewati jadwal
                        </a>
                    @endforeach
                </div>
            @endif

            @forelse ($upcomingContents as $content)
                <a href="{{ route('admin.contents.show', $content) }}" class="flex items-center gap-4 border-b border-line-100 px-5 py-3.5 transition last:border-0 hover:bg-canvas-100/60">
                    <div class="w-12 shrink-0 text-center">
                        <p class="text-[15px] font-semibold leading-none text-navy-900 tabular-nums">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'd') }}</p>
                        <p class="mt-1 text-[10px] uppercase tracking-wide text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'M') }}</p>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[13px] font-medium text-navy-900">{{ $content->title }}</p>
                        <p class="mt-0.5 truncate text-[11px] text-soft-500">{{ $content->contentType?->name ?? 'Tanpa jenis' }} · {{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }} WITA</p>
                    </div>
                    @php
                        [$statusLabel, $statusTone] = match ($content->status) {
                            \App\Models\Content::STATUS_PUBLISHED => ['Terbit', 'success'],
                            \App\Models\Content::STATUS_APPROVED => ['Proses', 'warning'],
                            default => ['Draf', 'neutral'],
                        };
                    @endphp
                    <x-ui.badge :tone="$statusTone">{{ $statusLabel }}</x-ui.badge>
                </a>
            @empty
                <div class="px-5 py-8 text-center text-[12px] text-soft-500">Belum ada jadwal tayang.</div>
            @endforelse
        </x-ui.panel>

        <x-ui.panel class="lg:col-span-5" title="Notifikasi" description="Aktivitas terbaru di ruang kerja" flush>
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
            // 1. Area Chart: Responsive Width + Interactive Crosshair & Tooltip
            const areaWrap = document.querySelector('[data-area-chart-wrap]');
            if (areaWrap) {
                const svg = areaWrap.querySelector('[data-dashboard-area-chart]');
                const fillPath = areaWrap.querySelector('[data-area-fill-path]');
                const linePath = areaWrap.querySelector('[data-area-line-path]');
                const createdFillPath = areaWrap.querySelector('[data-created-fill-path]');
                const createdLinePath = areaWrap.querySelector('[data-created-line-path]');
                const gridLines = Array.from(areaWrap.querySelectorAll('[data-grid-line]'));
                const crosshair = areaWrap.querySelector('[data-area-crosshair]');
                const activeDot = areaWrap.querySelector('[data-area-active-dot]');
                const createdActiveDot = areaWrap.querySelector('[data-created-active-dot]');
                const tooltip = areaWrap.querySelector('[data-area-tooltip]');
                const tooltipDate = areaWrap.querySelector('[data-area-tooltip-date]');
                const tooltipCount = areaWrap.querySelector('[data-area-tooltip-count]');
                const tooltipCreated = areaWrap.querySelector('[data-area-tooltip-created]');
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
                        const y = Math.round((padTop + plotHeight - ((pt.count || 0) / maxVal) * plotHeight) * 10) / 10;
                        const yCreated = Math.round((padTop + plotHeight - ((pt.created || 0) / maxVal) * plotHeight) * 10) / 10;
                        return { ...pt, x, y, yCreated };
                    });

                    if (coords.length > 0 && linePath && fillPath) {
                        let dPub = `M ${coords[0].x},${coords[0].y}`;
                        let dCreated = `M ${coords[0].x},${coords[0].yCreated}`;
                        for (let i = 1; i < coords.length; i++) {
                            const curr = coords[i];
                            dPub += ` L ${curr.x},${curr.y}`;
                            dCreated += ` L ${curr.x},${curr.yCreated}`;
                        }
                        linePath.setAttribute('d', dPub);
                        fillPath.setAttribute('d', `${dPub} L ${coords[coords.length - 1].x},${baselineY} L ${coords[0].x},${baselineY} Z`);
                        createdLinePath?.setAttribute('d', dCreated);
                        createdFillPath?.setAttribute('d', `${dCreated} L ${coords[coords.length - 1].x},${baselineY} L ${coords[0].x},${baselineY} Z`);
                    }

                    coords.forEach((pt, idx) => {
                        const xlabel = areaWrap.querySelector(`[data-area-xlabel="${idx}"]`);
                        xlabel?.setAttribute('x', String(pt.x));
                    });

                    if (activeIdx >= 0 && coords[activeIdx]) {
                        showPoint(activeIdx);
                    }
                };

                const hidePoint = () => {
                    activeIdx = -1;
                    crosshair?.setAttribute('opacity', '0');
                    activeDot?.setAttribute('opacity', '0');
                    createdActiveDot?.setAttribute('opacity', '0');
                    tooltip?.classList.add('hidden');
                    if (summaryLabel) {
                        summaryLabel.textContent = summaryLabel.dataset.defaultLabel || '30 hari (WITA)';
                    }
                };

                const showPoint = (idx) => {
                    const pt = coords[idx];
                    if (!pt) return;
                    activeIdx = idx;

                    crosshair?.setAttribute('x1', String(pt.x));
                    crosshair?.setAttribute('x2', String(pt.x));
                    crosshair?.setAttribute('opacity', '1');

                    createdActiveDot?.setAttribute('cx', String(pt.x));
                    createdActiveDot?.setAttribute('cy', String(pt.yCreated));
                    createdActiveDot?.setAttribute('opacity', '1');

                    activeDot?.setAttribute('cx', String(pt.x));
                    activeDot?.setAttribute('cy', String(pt.y));
                    activeDot?.setAttribute('opacity', '1');

                    if (tooltip && tooltipDate && tooltipCount) {
                        tooltipDate.textContent = pt.label;
                        tooltipCount.textContent = String(pt.count ?? 0);
                        if (tooltipCreated) tooltipCreated.textContent = String(pt.created ?? 0);
                        tooltip.classList.remove('hidden');

                        const clampedX = Math.max(92, Math.min(currentWidth - 92, pt.x));
                        const minY = Math.min(pt.y, pt.yCreated);
                        const topY = Math.max(76, minY - 12);
                        tooltip.style.left = `${clampedX}px`;
                        tooltip.style.top = `${topY}px`;
                    }

                    if (summaryLabel) {
                        summaryLabel.textContent = pt.label;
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

            // 2. Donut Chart: Two-Way Interactive Segment <-> Legend Highlight & Pin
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
