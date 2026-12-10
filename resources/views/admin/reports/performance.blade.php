@extends('layouts.app')

@section('title', 'Laporan Performa Konten')
@section('page-title', 'Laporan Performa Konten')

@section('content')
<div class="space-y-5">
    @component('admin.reports.partials.header', [
        'active' => 'performance',
        'title' => 'Laporan Performa Konten',
        'description' => 'Data performa publikasi (views, likes, komentar, shares) dari API Composio maupun input manual beserta histori pencatatan.',
        'totalCount' => $publications->count(),
        'periodLabel' => 'Semua data publikasi',
    ])
        <form method="POST" action="{{ route('admin.reports.performance.refresh') }}" class="inline">
            @csrf
            <x-ui.button type="submit" variant="primary">
                <x-heroicon-o-arrow-path class="size-4" aria-hidden="true" />
                Segarkan Metrik Instagram
            </x-ui.button>
        </form>
    @endcomponent

    <form data-print-hide method="GET" action="{{ route('admin.reports.performance') }}" class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="sm:w-56">
            <x-ui.select name="platform_id">
                <option value="">Semua platform</option>
                @foreach ($platforms as $platform)
                    <option value="{{ $platform->id }}" @selected(($filters['platform_id'] ?? '') == $platform->id)>{{ $platform->name }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="sm:w-56">
            <x-ui.select name="instagram_account_id">
                <option value="">Semua akun Instagram</option>
                @foreach ($instagramAccounts as $account)
                    <option value="{{ $account->id }}" @selected(($filters['instagram_account_id'] ?? '') == $account->id)>{{ '@'.ltrim((string) $account->username, '@') }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="primary">Filter</x-ui.button>
            @if (array_filter($filters))
                <x-ui.button variant="ghost" :href="route('admin.reports.performance')">Reset</x-ui.button>
            @endif
        </div>
    </form>

    {{-- Ringkasan KPI Performa --}}
    <div class="print-kpi-grid grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.card padding="p-0"><x-ui.stat label="Total Views" :value="number_format($totals['views'], 0, ',', '.')" meta="Snapshot terakhir per publikasi" /></x-ui.card>
        <x-ui.card padding="p-0"><x-ui.stat label="Total Likes" :value="number_format($totals['likes'], 0, ',', '.')" meta="Interaksi suka" /></x-ui.card>
        <x-ui.card padding="p-0"><x-ui.stat label="Total Komentar" :value="number_format($totals['comments'], 0, ',', '.')" meta="Diskusi audiens" /></x-ui.card>
        <x-ui.card padding="p-0"><x-ui.stat label="Total Shares" :value="number_format($totals['shares'], 0, ',', '.')" meta="Distribusi ulang" /></x-ui.card>
    </div>

    {{-- Ringkasan Per Konten --}}
    <x-ui.panel title="Performa per konten" description="Nilai metrik terbaru dari setiap publikasi" :flush="true">
        @if ($publications->isNotEmpty())
            <x-ui.table class="border-0 shadow-none">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="w-10 text-center">No.</th>
                        <th scope="col">Konten</th>
                        <th scope="col">Platform &amp; Akun</th>
                        <th scope="col" class="text-right">Views</th>
                        <th scope="col" class="text-right">Likes</th>
                        <th scope="col" class="text-right">Komentar</th>
                        <th scope="col" class="text-right">Shares</th>
                        <th scope="col">Terakhir Dicatat</th>
                    </tr>
                </x-slot:head>

                @foreach ($publications as $publication)
                    @php $latest = $publication->latestMetric; @endphp
                    <tr>
                        <td class="text-center tabular-nums text-[12px] text-soft-500">{{ $loop->iteration }}</td>
                        <td>
                            @if ($publication->content)
                                <a href="{{ route('admin.contents.show', $publication->content) }}" class="font-semibold text-navy-900 hover:text-primary-700">
                                    {{ $publication->content->title }}
                                </a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            <x-ui.badge tone="primary">{{ $publication->platform?->name ?? '-' }}</x-ui.badge>
                            @if ($publication->instagramAccount)
                                <span class="ml-1 text-[12px] text-soft-500">{{ '@'.ltrim((string) $publication->instagramAccount->username, '@') }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ number_format($latest?->views ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ number_format($latest?->likes ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ number_format($latest?->comments ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-right font-medium tabular-nums">{{ number_format($latest?->shares ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-[12px] tabular-nums text-soft-500">
                            {{ $latest?->recorded_at ? \App\Services\TimezoneService::formatHumanWita($latest->recorded_at) : 'Belum ada data' }}
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @else
            <div class="p-5">
                <x-ui.empty-state title="Belum ada data performa" description="Publikasikan konten lalu klik Segarkan Metrik Instagram atau catat metrik manual." />
            </div>
        @endif
    </x-ui.panel>

    {{-- Histori Perubahan Metrik --}}
    <x-ui.panel title="Histori pencatatan metrik" description="Kronologi perubahan metrik berdasarkan waktu pencatatan (WITA)" :flush="true">
        @if ($history->isNotEmpty())
            <x-ui.table class="border-0 shadow-none">
                <x-slot:head>
                    <tr>
                        <th scope="col" class="w-10 text-center">No.</th>
                        <th scope="col">Waktu Catat (WITA)</th>
                        <th scope="col">Konten</th>
                        <th scope="col">Platform</th>
                        <th scope="col" class="text-right">Views</th>
                        <th scope="col" class="text-right">Likes</th>
                        <th scope="col" class="text-right">Komentar</th>
                        <th scope="col" class="text-right">Shares</th>
                    </tr>
                </x-slot:head>

                @foreach ($history as $metric)
                    <tr>
                        <td class="text-center tabular-nums text-[12px] text-soft-500">{{ $loop->iteration }}</td>
                        <td class="whitespace-nowrap text-[12px] font-medium tabular-nums text-navy-900">
                            {{ \App\Services\TimezoneService::formatHumanWita($metric->recorded_at) ?? '-' }}
                        </td>
                        <td>{{ $metric->publication?->content?->title ?? '-' }}</td>
                        <td class="whitespace-nowrap">
                            <x-ui.badge tone="neutral">{{ $metric->publication?->platform?->name ?? '-' }}</x-ui.badge>
                        </td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ number_format($metric->views ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ number_format($metric->likes ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ number_format($metric->comments ?? 0, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ number_format($metric->shares ?? 0, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        @else
            <div class="p-5">
                <x-ui.empty-state title="Belum ada histori metrik" description="Histori akan tercatat otomatis setiap kali metrik disegarkan dari API atau diperbarui manual." />
            </div>
        @endif
    </x-ui.panel>

    @include('admin.reports.partials.print-footer')
</div>
@endsection
