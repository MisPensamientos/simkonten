@props(['variant' => null])

@php
    $variants = [
        'error' => 'text-danger-600',
        'success' => 'text-success-600',
        'warning' => 'text-warning-600',
    ];
@endphp

<p {{ $attributes->merge(['class' => 'mt-1 text-[11px] leading-relaxed '.($variants[$variant] ?? 'text-soft-500')]) }}>
    {{ $slot }}
</p>
