@props(['isAdmin' => true, 'contents', 'contentTypes', 'allStatuses', 'stats'])

@php
    $prefix = 'admin';
    $indexRoute = 'admin.contents.index';
    $createRoute = 'admin.contents.create';
    $currentStatus = request('status');

    $statusTabs = [
        '' => ['label' => 'Semua', 'count' => $stats['total'] ?? 0],
        'DRAFT' => ['label' => 'Draf', 'count' => $stats['draft'] ?? 0],
        'SUBMITTED' => ['label' => 'Menunggu', 'count' => $stats['submitted'] ?? 0],
        'REVISION' => ['label' => 'Revisi', 'count' => $stats['revision'] ?? 0],
        'APPROVED' => ['label' => 'Disetujui', 'count' => $stats['approved'] ?? 0],
        'PUBLISHED' => ['label' => 'Terbit', 'count' => $stats['published'] ?? 0],
    ];
@endphp

<div class="space-y-5">
    @if (session('success'))
        <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if (session('error'))
        <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert>
    @endif

    <x-ui.page-header
        title="Konten"
        :description="$isAdmin ? 'Pantau, tinjau, jadwalkan, dan terbitkan konten Instagram tim.' : 'Susun materi, unggah media, dan kirim konten Anda untuk ditinjau admin.'"
    >
        @can('create', \App\Models\Content::class)
            <a href="{{ route($createRoute) }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-control bg-primary-700 px-3.5 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" />
                Buat konten
            </a>
        @endcan
    </x-ui.page-header>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap items-center gap-1 rounded-surface border border-line-100 bg-surface p-1">
            @foreach ($statusTabs as $tabKey => $tab)
                @php
                    $isActiveTab = (string) $currentStatus === (string) $tabKey;
                    $queryParams = array_merge(request()->except(['status', 'page']), $tabKey !== '' ? ['status' => $tabKey] : []);
                @endphp
                <a
                    href="{{ route($indexRoute, $queryParams) }}"
                    @class([
                        'inline-flex shrink-0 items-center gap-1.5 rounded-control px-3 py-1.5 text-[12px] font-medium transition',
                        'bg-primary-700 text-primary-foreground shadow-xs' => $isActiveTab,
                        'text-soft-600 hover:bg-canvas-100 hover:text-navy-900' => ! $isActiveTab,
                    ])
                >
                    <span>{{ $tab['label'] }}</span>
                    <span @class(['text-[11px] tabular-nums', 'text-primary-foreground/85' => $isActiveTab, 'text-soft-400' => ! $isActiveTab])>
                        {{ number_format($tab['count']) }}
                    </span>
                </a>
            @endforeach
        </div>
        <span class="hidden shrink-0 text-[12px] tabular-nums text-soft-500 sm:block">Total Konten {{ number_format($stats['total'] ?? 0) }}</span>
    </div>

    <form method="GET" action="{{ route($indexRoute) }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        @if ($currentStatus)
            <input type="hidden" name="status" value="{{ $currentStatus }}">
        @endif

        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-soft-400">
                <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" /></svg>
            </span>
            <input
                type="search"
                name="search"
                value="{{ request('search') }}"
                placeholder="Cari judul atau deskripsi"
                class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 pl-9 pr-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
            />
        </div>

        <select
            name="content_type_id"
            class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30 sm:w-56"
        >
            <option value="">Semua jenis konten</option>
            @foreach ($contentTypes as $type)
                <option value="{{ $type->id }}" @selected((string) request('content_type_id') === (string) $type->id)>
                    {{ $type->name }}
                </option>
            @endforeach
        </select>

        <div class="flex shrink-0 items-center gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control border border-line-200 px-3 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                Cari
            </button>

            @if (request()->hasAny(['search', 'content_type_id', 'status']))
                <a href="{{ route($indexRoute) }}" class="inline-flex h-9 items-center justify-center rounded-control px-2.5 text-[12px] font-medium text-soft-500 transition hover:text-navy-900">
                    Reset
                </a>
            @endif
        </div>
    </form>

    @if ($contents->isNotEmpty())
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($contents as $content)
                <x-content-media-card :content="$content" :is-admin="$isAdmin" />
            @endforeach
        </div>
    @else
        <x-ui.empty-state
            title="Tidak ada konten ditemukan"
            :description="$isAdmin ? 'Belum ada konten yang sesuai filter ini.' : 'Coba ubah kata kunci atau filter, atau mulai buat konten baru.'"
        >
            @can('create', \App\Models\Content::class)
                <a href="{{ route($createRoute) }}" class="mt-3 inline-flex items-center rounded-control bg-primary-700 px-3 py-1.5 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                    Buat konten
                </a>
            @endcan
        </x-ui.empty-state>
    @endif

    @if ($contents->hasPages())
        <x-ui.pagination :paginator="$contents" />
    @endif
</div>
