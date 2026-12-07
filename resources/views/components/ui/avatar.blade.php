@props(['initials', 'size' => 'md'])

@php
    $sizes = ['sm' => 'h-8 w-8 text-[11px]', 'md' => 'h-10 w-10 text-[13px]', 'lg' => 'h-12 w-12 text-sm'];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full border border-line-200 bg-canvas-200 font-medium text-navy-900 '.($sizes[$size] ?? $sizes['md'])]) }}>
    {{ $initials }}
</span>
