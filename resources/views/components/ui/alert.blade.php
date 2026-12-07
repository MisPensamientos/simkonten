@props(['tone' => 'info', 'title' => null, 'icon' => null])

@php
    $styleMap = [
        'info' => 'info',
        'success' => 'success',
        'warning' => 'warning',
        'danger' => 'danger',
    ];
    $defaultIcons = [
        'info' => 'heroicon-o-information-circle',
        'success' => 'heroicon-o-check-circle',
        'warning' => 'heroicon-o-exclamation-triangle',
        'danger' => 'heroicon-o-x-circle',
    ];
    $mappedStyle = $styleMap[$tone] ?? 'default';
    $mappedIcon = $icon ?? ($defaultIcons[$tone] ?? 'heroicon-o-information-circle');
@endphp

<x-alert :style="$mappedStyle" :title="$title" :icon="$mappedIcon" {{ $attributes }}>
    {{ $slot }}
</x-alert>
