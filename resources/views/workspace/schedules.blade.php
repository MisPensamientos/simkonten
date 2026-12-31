@extends('layouts.app')

@section('title', 'Jadwal')
@section('page-title', 'Jadwal')

@section('content')
<div class="space-y-5">
    <x-ui.page-header eyebrow="Ruang kerja pegawai" title="Jadwal" description="Jadwal publikasi konten Anda." />

    <x-ui.panel>
        @if ($schedules->isEmpty())
            <p class="text-sm text-soft-500">Belum ada jadwal.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs text-soft-500">
                        <tr><th class="py-2 pr-4">Konten</th><th class="py-2 pr-4">Jadwal</th><th class="py-2">Status</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line-100">
                        @foreach ($schedules as $content)
                            <tr>
                                <td class="py-2.5 pr-4 font-medium text-navy-900">{{ $content->title }}</td>
                                <td class="py-2.5 pr-4 text-soft-500">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at) }}</td>
                                <td class="py-2.5"><x-status-badge :status="$content->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $schedules->links() }}</div>
        @endif
    </x-ui.panel>
</div>
@endsection
