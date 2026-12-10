@extends('layouts.app')

@section('title', 'Laporan Riwayat Publikasi')
@section('page-title', 'Laporan Riwayat Publikasi')

@section('content')
<div class="space-y-5">
    @include('admin.reports.partials.header', [
        'active' => 'publications',
        'title' => 'Laporan Riwayat Publikasi',
        'description' => 'Riwayat publikasi konten berdasarkan platform atau akun media sosial tujuan, status, waktu rilis, tautan, dan hasil proses.',
        'totalCount' => $items->count(),
        'periodLabel' => ! empty($filters['status']) ? 'Status: ' . $filters['status'] : 'Semua data',
    ])

    <form data-print-hide method="GET" action="{{ route('admin.reports.publications') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.select name="platform_id">
            <option value="">Semua platform</option>
            @foreach ($platforms as $platform)
                <option value="{{ $platform->id }}" @selected(($filters['platform_id'] ?? '') == $platform->id)>{{ $platform->name }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select name="instagram_account_id">
            <option value="">Semua akun Instagram</option>
            @foreach ($instagramAccounts as $account)
                <option value="{{ $account->id }}" @selected(($filters['instagram_account_id'] ?? '') == $account->id)>{{ '@'.ltrim((string) $account->username, '@') }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select name="status">
            <option value="">Semua status publikasi</option>
            @foreach (['draft' => 'Draf', 'pending' => 'Menunggu', 'processing' => 'Mengirim', 'published' => 'Terbit', 'failed' => 'Gagal'] as $key => $label)
                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </x-ui.select>

        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="primary" class="flex-1">Filter</x-ui.button>
            @if (array_filter($filters))
                <x-ui.button variant="ghost" :href="route('admin.reports.publications')">Reset</x-ui.button>
            @endif
        </div>
    </form>

    @if ($items->isNotEmpty())
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <th scope="col" class="w-10 text-center">No.</th>
                    <th scope="col">Konten</th>
                    <th scope="col">Platform &amp; Akun</th>
                    <th scope="col">Status</th>
                    <th scope="col">Waktu Publikasi (WITA)</th>
                    <th scope="col">Tautan &amp; Hasil Proses</th>
                </tr>
            </x-slot:head>

            @foreach ($items as $publication)
                @php
                    $tone = match ($publication->status) {
                        'published' => 'success',
                        'processing', 'pending' => 'warning',
                        'failed' => 'danger',
                        default => 'neutral',
                    };
                    $statusLabel = match ($publication->status) {
                        'published' => 'Terbit',
                        'processing' => 'Mengirim',
                        'pending' => 'Menunggu',
                        'failed' => 'Gagal',
                        default => 'Draf',
                    };
                @endphp
                <tr>
                    <td class="text-center tabular-nums text-[12px] text-soft-500">{{ $loop->iteration }}</td>
                    <td>
                        @if ($publication->content)
                            <a href="{{ route('admin.contents.show', $publication->content) }}" class="font-semibold text-navy-900 hover:text-primary-700">
                                {{ $publication->content->title }}
                            </a>
                            <p class="mt-0.5 text-[11px] text-soft-400">{{ $publication->content->contentType?->name ?? '-' }}</p>
                        @else
                            <span class="text-xs text-soft-400">-</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        <x-ui.badge tone="primary">{{ $publication->platform?->name ?? '-' }}</x-ui.badge>
                        @if ($publication->instagramAccount)
                            <p class="mt-1 text-[12px] font-medium text-navy-900">{{ '@'.ltrim((string) $publication->instagramAccount->username, '@') }}</p>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">
                        <x-ui.badge :tone="$tone">{{ $statusLabel }}</x-ui.badge>
                        @if ($publication->published_via)
                            <p class="mt-1 text-[11px] text-soft-400">via {{ $publication->published_via }}</p>
                        @endif
                    </td>
                    <td class="whitespace-nowrap text-[12px] tabular-nums text-navy-900">
                        {{ $publication->published_at ? \App\Services\TimezoneService::formatHumanWita($publication->published_at) : '-' }}
                    </td>
                    <td class="max-w-xs">
                        @if ($publication->publication_url)
                            <a href="{{ $publication->publication_url }}" target="_blank" rel="noopener noreferrer" class="text-[12px] font-medium text-primary-700 hover:underline break-all">
                                {{ $publication->publication_url }}
                            </a>
                        @else
                            <span class="text-xs text-soft-400">Belum ada tautan</span>
                        @endif
                        @if ($publication->last_error)
                            <p class="mt-1 text-[11px] text-danger-700 break-words">{{ $publication->last_error }}</p>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @else
        <x-ui.empty-state title="Belum ada riwayat publikasi" description="Catat atau jalankan publikasi konten agar riwayat muncul di sini." />
    @endif

    @include('admin.reports.partials.print-footer')
</div>
@endsection
