@extends('layouts.app')

@section('title', 'Notifikasi')
@section('page-title', 'Notifikasi')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Notifikasi</span>
@endsection

@section('content')
@php
    $groups = $notifications->getCollection()->groupBy(
        fn ($notification) => $notification->created_at?->locale('id')->translatedFormat('d F Y') ?? 'Tanpa tanggal'
    );
@endphp

<div class="space-y-5">
    @if (session('success'))
        <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert>
    @endif

    <x-ui.page-header
        title="Notifikasi"
        description="Pengingat jadwal, permintaan tinjauan, revisi, dan konfirmasi publikasi Instagram."
    >
        @if ($unreadCount > 0)
            <span class="inline-flex items-center gap-1.5 rounded-pill border border-warning-200 bg-warning-50 px-3 py-1 text-[12px] font-medium tabular-nums text-warning-700">
                <span class="h-1.5 w-1.5 rounded-full bg-warning-600"></span>
                {{ $unreadCount }} belum dibaca
            </span>
        @endif
    </x-ui.page-header>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-surface border border-line-100 bg-surface p-1">
            <a
                href="{{ route('admin.notifications.index', ['filter' => 'all']) }}"
                @class([
                    'inline-flex shrink-0 items-center gap-1.5 rounded-control px-3 py-1.5 text-[12px] font-medium transition',
                    'bg-primary-700 text-primary-foreground' => $filter === 'all',
                    'text-soft-600 hover:bg-canvas-100 hover:text-navy-900' => $filter !== 'all',
                ])
            >
                Semua
                <span class="text-[11px] tabular-nums {{ $filter === 'all' ? 'text-primary-foreground/85' : 'text-soft-400' }}">{{ number_format($notifications->total()) }}</span>
            </a>
            <a
                href="{{ route('admin.notifications.index', ['filter' => 'unread']) }}"
                @class([
                    'inline-flex shrink-0 items-center gap-1.5 rounded-control px-3 py-1.5 text-[12px] font-medium transition',
                    'bg-primary-700 text-primary-foreground' => $filter === 'unread',
                    'text-soft-600 hover:bg-canvas-100 hover:text-navy-900' => $filter !== 'unread',
                ])
            >
                Belum dibaca
                @if ($unreadCount > 0)
                    <span class="text-[11px] tabular-nums {{ $filter === 'unread' ? 'text-primary-foreground/85' : 'text-soft-400' }}">{{ number_format($unreadCount) }}</span>
                @endif
            </a>
        </div>
        <p class="hidden text-[12px] tabular-nums text-soft-500 sm:block">{{ $notifications->count() }} dari {{ $notifications->total() }}</p>
    </div>

    <div class="overflow-hidden rounded-surface border border-line-100 bg-surface">
        @forelse ($groups as $date => $items)
            <div class="border-b border-line-100 px-5 py-2.5 last:border-0">
                <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-soft-400">{{ $date }}</p>
            </div>

            @foreach ($items as $notification)
                @php
                    $isUnread = $notification->read_at === null;
                    [$label, $tone] = match ($notification->type) {
                        'deadline_reminder', 'deadline_day' => ['Pengingat', 'bg-warning-100 text-warning-700'],
                        'overdue', 'late_alert' => ['Perlu perhatian', 'bg-danger-100 text-danger-700'],
                        'publication_success' => ['Publikasi', 'bg-success-100 text-success-700'],
                        default => ['Sistem', 'bg-canvas-200 text-soft-500'],
                    };
                @endphp

                <article @class([
                    'flex flex-col gap-3 border-b border-line-100 px-5 py-4 transition last:border-0 sm:flex-row sm:items-start sm:justify-between',
                    'bg-canvas-100/40' => $isUnread,
                    'hover:bg-canvas-100/30' => ! $isUnread,
                ])>
                    <div class="flex min-w-0 flex-1 gap-3">
                        <span @class([
                            'mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full',
                            'bg-primary-600' => $isUnread,
                            'bg-line-300' => ! $isUnread,
                        ])></span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-control px-2 py-0.5 text-[10px] font-medium {{ $tone }}">{{ $label }}</span>
                                <span class="text-[10px] text-soft-400">{{ $notification->created_at?->locale('id')->diffForHumans() }}</span>
                            </div>
                            <h3 class="mt-1.5 text-[13px] font-medium text-navy-900">{{ $notification->title }}</h3>
                            <p class="mt-0.5 text-[12px] leading-relaxed text-soft-500">{{ $notification->message }}</p>
                            @if ($notification->content)
                                <a href="{{ route('admin.contents.show', $notification->content) }}" class="mt-1.5 inline-flex text-[11px] font-medium text-primary-700 hover:underline">
                                    Buka konten: {{ \Illuminate\Support\Str::limit($notification->content->title, 48) }}
                                </a>
                            @endif
                        </div>
                    </div>

                    <div class="shrink-0 sm:pl-4">
                        @if ($isUnread)
                            <form method="POST" action="{{ route('admin.notifications.read', $notification) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="inline-flex min-h-8 items-center rounded-control border border-line-200 px-2.5 text-[11px] font-medium text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900">
                                    Tandai dibaca
                                </button>
                            </form>
                        @else
                            <span class="text-[10px] text-soft-400">Dibaca {{ \App\Services\TimezoneService::formatHumanWita($notification->read_at, 'd M Y, H:i') }}</span>
                        @endif
                    </div>
                </article>
            @endforeach
        @empty
            <div class="px-6 py-12 text-center">
                <p class="text-[13px] font-medium text-navy-900">Belum ada notifikasi</p>
                <p class="mt-1 text-[12px] text-soft-500">{{ $filter === 'unread' ? 'Semua notifikasi sudah dibaca.' : 'Pemberitahuan baru akan muncul di sini.' }}</p>
            </div>
        @endforelse

        @if ($notifications->hasPages())
            <div class="border-t border-line-100 px-4 py-3">
                <x-ui.pagination :paginator="$notifications" />
            </div>
        @endif
    </div>
</div>
@endsection
