@props(['status'])

@php
    $status = (string) $status;
    $presentation = match ($status) {
        'DRAFT' => ['Draf', 'bg-canvas-200 text-soft-500'],
        'SUBMITTED' => ['Menunggu tinjauan', 'bg-primary-100 text-primary-700'],
        'REVISION' => ['Perlu revisi', 'bg-danger-100 text-danger-700'],
        'APPROVED' => ['Disetujui', 'bg-warning-100 text-warning-700'],
        'PUBLISHED' => ['Terbit', 'bg-success-100 text-success-700'],
        default => [$status, 'bg-canvas-200 text-soft-500'],
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-control px-2 py-0.5 text-[11px] font-medium '.$presentation[1]]) }}>
    <span class="sr-only">Status: </span>{{ $presentation[0] }}
</span>
