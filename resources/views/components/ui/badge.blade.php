@props(['tone' => 'neutral', 'variant' => null, 'size' => 'sm'])

@php
    $tone = $variant ?? $tone;

    $styleMap = [
        'primary' => 'primary',
        'success' => 'success',
        'warning' => 'warning',
        'danger' => 'danger',
        'info' => 'info',
        'neutral' => 'secondary',
    ];
    $mappedStyle = $styleMap[$tone] ?? 'secondary';
@endphp

<x-badge :style="$mappedStyle" :size="$size" {{ $attributes }}>
    {{ $slot }}
</x-badge>
