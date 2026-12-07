@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@section('content')
@php
    $revisionItems = $tasks->where('status', 'REVISION')->values();
    $draftItems = $tasks->where('status', 'DRAFT')->values();
@endphp

<div class="space-y-6">
    {{-- Creator Focus Hero + Compact Status Bar --}}
    <section class="grid gap-4 lg:grid-cols-12">
        <div class="flex flex-col justify-between gap-4 rounded-surface border border-line-100 bg-surface p-6 shadow-surface lg:col-span-7">
            <div>
                <h1 class="font-['Lora',serif] text-[26px] font-medium leading-tight tracking-tight text-navy-900">
                    Halo, {{ auth()->user()?->name }}
                </h1>
                <p class="mt-1.5 text-[13px] text-soft-600">
                    Susun konten, unggah media dengan rasio Instagram, dan kirim langsung untuk ditinjau dalam satu langkah.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('admin.contents.create') }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-control bg-primary-700 px-4 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                    <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" />
                    Buat konten baru
                </a>
                <a href="{{ route('admin.contents.index') }}" class="inline-flex min-h-9 items-center justify-center rounded-control border border-line-200 px-3.5 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                    Semua konten saya
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 divide-x divide-y divide-line-100 overflow-hidden rounded-surface border border-line-100 bg-surface shadow-surface lg:col-span-5">
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Draf</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none text-navy-900 tabular-nums">{{ number_format((int) ($counts['DRAFT'] ?? 0)) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Belum dikirim</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Menunggu</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none text-primary-700 tabular-nums">{{ number_format((int) ($counts['SUBMITTED'] ?? 0)) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Sedang ditinjau</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Perlu revisi</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none {{ ((int) ($counts['REVISION'] ?? 0)) > 0 ? 'text-danger-700' : 'text-navy-900' }} tabular-nums">{{ number_format((int) ($counts['REVISION'] ?? 0)) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Butuh perbaikan</p>
            </div>
            <div class="p-4">
                <p class="text-[11px] font-medium text-soft-500">Terbit</p>
                <p class="mt-1.5 text-[24px] font-semibold leading-none text-success-700 tabular-nums">{{ number_format((int) ($counts['PUBLISHED'] ?? 0)) }}</p>
                <p class="mt-1.5 text-[11px] text-soft-400">Sudah tayang</p>
            </div>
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

        <x-ui.panel class="lg:col-span-12" title="Jadwal tayang Instagram" description="Konten Anda yang sudah disetujui dan dijadwalkan">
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
    </div>
</div>
@endsection
