@props(['label', 'value', 'meta' => null, 'accent' => null, 'icon' => null])

@php
    $accentStyles = [
        'terracotta' => [
            'card' => 'border-t-2 border-t-primary-600',
            'icon' => 'bg-primary-100 text-primary-700',
        ],
        'sand' => [
            'card' => 'border-t-2 border-t-warning-600',
            'icon' => 'bg-warning-100 text-warning-700',
        ],
        'sage' => [
            'card' => 'border-t-2 border-t-success-600',
            'icon' => 'bg-success-100 text-success-700',
        ],
        'espresso' => [
            'card' => 'border-t-2 border-t-navy-900',
            'icon' => 'bg-canvas-200 text-navy-900',
        ],
    ];
    $style = $accent ? ($accentStyles[$accent] ?? null) : null;
@endphp

<div {{ $attributes->merge(['class' => 'min-w-0 px-5 py-4 transition duration-150 '.($style['card'] ?? '')]) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="truncate text-[10px] font-semibold uppercase tracking-[0.14em] text-soft-400">{{ $label }}</p>
            <p class="mt-2 text-[24px] font-semibold leading-none tracking-tight text-navy-900 tabular-nums">{{ $value }}</p>
            @if ($meta)
                <p class="mt-2 truncate text-[11px] text-soft-500">{{ $meta }}</p>
            @endif
        </div>
        @if ($icon)
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-control {{ $style['icon'] ?? 'bg-canvas-200 text-soft-500' }}">
                <x-dynamic-component :component="$icon" class="size-4" aria-hidden="true" />
            </span>
        @endif
    </div>
</div>
