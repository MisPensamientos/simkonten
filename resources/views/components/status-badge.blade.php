@props(['status', 'iconOnly' => false])

@php
    $status = (string) $status;
    $presentation = match ($status) {
        'DRAFT' => ['Draf', 'bg-canvas-200 text-soft-500 border-line-200', 'heroicon-o-document-text'],
        'SUBMITTED' => ['Menunggu tinjauan', 'bg-primary-100 text-primary-700 border-primary-200', 'heroicon-o-clock'],
        'REVISION' => ['Perlu revisi', 'bg-danger-100 text-danger-700 border-danger-200', 'heroicon-o-exclamation-circle'],
        'APPROVED' => ['Disetujui', 'bg-warning-100 text-warning-700 border-warning-200', 'heroicon-o-check-circle'],
        'PUBLISHED' => ['Terbit', 'bg-success-100 text-success-700 border-success-200', 'heroicon-s-check-badge'],
        default => [$status, 'bg-canvas-200 text-soft-500 border-line-200', 'heroicon-o-information-circle'],
    };
@endphp

@if ($iconOnly)
    <span
        title="{{ $presentation[0] }}"
        {{ $attributes->merge(['class' => 'inline-flex h-6 w-6 items-center justify-center rounded-control border '.$presentation[1]]) }}
    >
        <x-dynamic-component :component="$presentation[2]" class="size-3.5" aria-hidden="true" />
        <span class="sr-only">Status: {{ $presentation[0] }}</span>
    </span>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-control px-2 py-0.5 text-[11px] font-medium '.$presentation[1]]) }}>
        <span class="sr-only">Status: </span>{{ $presentation[0] }}
    </span>
@endif
