@props(['variant' => 'primary', 'size' => 'md', 'type' => 'button', 'href' => null])

@php
    $styleMap = [
        'primary' => 'primary',
        'secondary' => 'outline',
        'success' => 'success',
        'danger' => 'danger',
        'ghost' => 'ghost',
    ];
    $sizeMap = [
        'sm' => 'sm',
        'md' => 'default',
        'lg' => 'lg',
    ];
    $mappedStyle = $styleMap[$variant] ?? 'primary';
    $mappedSize = $sizeMap[$size] ?? 'default';
@endphp

<x-btn
    :style="$mappedStyle"
    :size="$mappedSize"
    :type="$type"
    :href="$href"
    {{ $attributes }}
>
    {{ $slot }}
</x-btn>
