@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('breadcrumb')
    <span class="font-medium text-soft-500">Ruang kerja</span>
@endsection

@section('content')
@php
    $publicationTotal = collect($publicationTrend)->sum('count');
    $publicationMax = max(1, (int) collect($publicationTrend)->max('count'));
    $statusTotal = max(1, (int) array_sum($donutStatus));
    $statusPercent = fn (int $value): float => round(($value / $statusTotal) * 100, 1);
@endphp

<div class="space-y-6">
    @php
        $pendingReviewCount = (int) ($donutStatus['SUBMITTED'] ?? 0);
    @endphp

    {{-- Asymmetric Editorial Hero Strip (7 col) + Compact 2x2 Metric Rail (5 col) --}}
    <section aria-label="Ringkasan dan indikator utama" class="grid gap-4 lg:grid-cols-12">
        <div class="flex flex-col justify-between gap-5 rounded-surface border border-line-100 bg-surface p-6 shadow-surface lg:col-span-7">
            <div>
                <h1 class="font-['Lora',serif] text-[26px] font-medium leading-tight tracking-tight text-navy-900">
                    Selamat datang, {{ auth()->user()?->name ?? 'Admin' }}
                </h1>
                <p class="mt-1.5 text-[13px] text-soft-600">
                    @if ($pendingReviewCount > 0)
                        <span class="font-semibold text-primary-700 tabular-nums">{{ number_format($pendingReviewCount) }} konten</span> menunggu keputusan tinjauan ·
                    @else
                        Tidak ada antrean tinjauan tertunda ·
                    @endif
                    <span class="font-medium text-navy-900 tabular-nums">{{ number_format($kpis['scheduled']) }} jadwal</span> aktif di kalender Instagram.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('admin.review.index') }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                    <x-heroicon-o-check-badge class="h-4 w-4" aria-hidden="true" />
                    Buka tinjauan
                    @if ($pendingReviewCount > 0)
                        <span class="rounded-pill bg-primary-foreground/20 px-1.5 py-0.5 text-[11px] font-semibold tabular-nums">{{ $pendingReviewCount }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.contents.index') }}" class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 bg-surface px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                    Kelola konten
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 divide-x divide-y divide-line-100 overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface lg:col-span-5">
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Total konten</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($kpis['total_content']) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Seluruh materi</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Disetujui</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($kpis['in_progress']) }}</p>
                <p class="mt-1.5 text-[11px] {{ $kpis['overdue'] > 0 ? 'font-medium text-danger-700' : 'text-soft-400' }}">{{ $kpis['overdue'] > 0 ? $kpis['overdue'].' lewat jadwal' : 'Sesuai jadwal' }}</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Terjadwal</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($kpis['scheduled']) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Auto-publish IG</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Terbit</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none tracking-tight text-success-700 tabular-nums">{{ number_format($kpis['published']) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Sudah tayang</p>
            </div>
        </div>
    </section>

    <div class="grid items-start gap-5 lg:grid-cols-12">
        {{-- Line Chart: Aktivitas Publikasi 7 Hari Terakhir --}}
        @php
            $chartWidth = 560;
            $chartHeight = 180;
            $padLeft = 28;
            $padRight = 20;
            $padTop = 20;
            $padBottom = 30;
            $plotWidth = $chartWidth - $padLeft - $padRight;
            $plotHeight = $chartHeight - $padTop - $padBottom;
            $trendCount = max(1, count($publicationTrend));
            $stepX = $trendCount > 1 ? $plotWidth / ($trendCount - 1) : 0;

            $lineCoords = [];
            foreach ($publicationTrend as $idx => $point) {
                $x = round($padLeft + ($idx * $stepX), 1);
                $ratio = $publicationMax > 0 ? ($point['count'] / $publicationMax) : 0;
                $y = round($padTop + $plotHeight - ($ratio * $plotHeight), 1);
                $lineCoords[] = [
                    'x' => $x,
                    'y' => $y,
                    'count' => (int) $point['count'],
                    'label' => $point['label'],
                    'short_label' => $point['short_label'],
                ];
            }

            $polylinePoints = collect($lineCoords)->map(fn ($p) => "{$p['x']},{$p['y']}")->implode(' ');
            $baselineY = $padTop + $plotHeight;
            $firstX = $lineCoords[0]['x'] ?? $padLeft;
            $lastX = $lineCoords[count($lineCoords) - 1]['x'] ?? ($padLeft + $plotWidth);
            $areaPoints = "{$firstX},{$baselineY} {$polylinePoints} {$lastX},{$baselineY}";
        @endphp

        <x-ui.panel class="lg:col-span-7" title="Aktivitas publikasi" description="Tren publikasi tujuh hari terakhir (WITA)">
            <x-slot:actions>
                <a href="{{ route('admin.reports.performance') }}" class="text-[11px] font-medium text-primary-700 hover:underline">Laporan performa</a>
            </x-slot:actions>

            <div class="flex items-baseline justify-between gap-4">
                <p class="text-[26px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($publicationTotal) }}</p>
                <p class="text-[11px] text-soft-500">Total 7 hari terakhir</p>
            </div>

            <div class="mt-4 w-full overflow-hidden">
                <svg
                    data-dashboard-line-chart
                    viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}"
                    class="h-48 w-full"
                    role="img"
                    aria-label="Line chart aktivitas publikasi tujuh hari terakhir"
                >
                    <defs>
                        <linearGradient id="simkontenLineFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="var(--color-primary-600)" stop-opacity="0.24" />
                            <stop offset="100%" stop-color="var(--color-primary-600)" stop-opacity="0.01" />
                        </linearGradient>
                    </defs>

                    {{-- Grid Horizontal --}}
                    @foreach ([0, 0.5, 1] as $gridStep)
                        @php $gy = round($padTop + ($plotHeight * $gridStep), 1); @endphp
                        <line
                            x1="{{ $padLeft }}"
                            y1="{{ $gy }}"
                            x2="{{ $chartWidth - $padRight }}"
                            y2="{{ $gy }}"
                            stroke="var(--color-line-100)"
                            stroke-dasharray="3 4"
                            stroke-width="1"
                        />
                    @endforeach

                    {{-- Area Gradasi & Garis Tren --}}
                    <polygon points="{{ $areaPoints }}" fill="url(#simkontenLineFill)" />
                    <polyline
                        points="{{ $polylinePoints }}"
                        fill="none"
                        stroke="var(--color-primary-700)"
                        stroke-width="2.5"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />

                    {{-- Titik Data & Label Sumbu X --}}
                    @foreach ($lineCoords as $pt)
                        <g>
                            <title>{{ $pt['label'] }}: {{ $pt['count'] }} publikasi</title>
                            <circle
                                cx="{{ $pt['x'] }}"
                                cy="{{ $pt['y'] }}"
                                r="4"
                                fill="var(--color-surface)"
                                stroke="var(--color-primary-700)"
                                stroke-width="2.2"
                            />
                            @if ($pt['count'] > 0)
                                <text
                                    x="{{ $pt['x'] }}"
                                    y="{{ max(12, $pt['y'] - 9) }}"
                                    text-anchor="middle"
                                    fill="var(--color-navy-900)"
                                    font-size="10"
                                    font-weight="600"
                                >{{ $pt['count'] }}</text>
                            @endif
                            <text
                                x="{{ $pt['x'] }}"
                                y="{{ $chartHeight - 8 }}"
                                text-anchor="middle"
                                fill="var(--color-soft-400)"
                                font-size="10"
                            >{{ $pt['short_label'] }}</text>
                        </g>
                    @endforeach
                </svg>
            </div>
        </x-ui.panel>

        {{-- Donut Chart: Komposisi Status Konten --}}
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

        <x-ui.panel class="lg:col-span-5" title="Komposisi status konten" description="Distribusi seluruh konten saat ini">
            <div class="flex flex-col items-center gap-5 sm:flex-row sm:items-center">
                <div class="relative shrink-0">
                    <svg
                        data-dashboard-donut-chart
                        viewBox="0 0 160 160"
                        class="h-40 w-40 -rotate-90"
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
                                    @endphp
                                    <circle
                                        cx="80"
                                        cy="80"
                                        r="{{ $donutRadius }}"
                                        fill="none"
                                        stroke="{{ $seg['color'] }}"
                                        stroke-width="20"
                                        stroke-dasharray="{{ $dashArray }}"
                                        stroke-dashoffset="{{ $dashOffset }}"
                                    >
                                        <title>{{ $seg['label'] }}: {{ $seg['value'] }} ({{ $statusPercent($seg['value']) }}%)</title>
                                    </circle>
                                @endif
                            @endforeach
                        @endif
                    </svg>
                    <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                        <span class="text-[22px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ number_format($donutTotalReal) }}</span>
                        <span class="mt-1 text-[10px] font-medium uppercase tracking-wider text-soft-400">Konten</span>
                    </div>
                </div>

                <dl class="w-full flex-1 space-y-2.5">
                    @foreach ($donutSegments as $seg)
                        <div class="flex items-center justify-between gap-3 text-[12px]">
                            <dt class="flex items-center gap-2 text-soft-500">
                                <span class="h-2.5 w-2.5 rounded-full {{ $seg['dot'] }}"></span>
                                {{ $seg['label'] }}
                            </dt>
                            <dd class="font-medium text-navy-900 tabular-nums">
                                {{ number_format($seg['value']) }}
                                <span class="ml-1 text-[11px] font-normal text-soft-400">({{ $donutTotalReal > 0 ? $statusPercent($seg['value']) : 0 }}%)</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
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
@endsection
