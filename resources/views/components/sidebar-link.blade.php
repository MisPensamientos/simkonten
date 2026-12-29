@props(['href' => '#', 'active' => false, 'icon' => null])

@php
    $heroiconMap = [
        'dashboard' => 'home',
        'review' => 'clipboard-document-check',
        'contents' => 'document-text',
        'reports' => 'chart-bar',
        'calendar' => 'calendar',
        'notifications' => 'bell',
        'users' => 'users',
        'logs' => 'clock',
    ];

    $heroiconName = $heroiconMap[$icon] ?? null;
    $iconName = $icon === 'instagram' ? 'instagram' : $heroiconName;
    $iconVariant = $active ? 'solid' : 'outline';
    $iconClass = $active
        ? 'h-[18px] w-[18px] shrink-0 text-primary-foreground'
        : 'h-[18px] w-[18px] shrink-0 text-soft-600 group-hover:text-navy-900';
@endphp

<a
    href="{{ $href }}"
    data-sidebar-close
    @if ($active) aria-current="page" @endif
    @class([
        'group flex min-h-10 items-center gap-3 text-[13px] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800',
        'sidebar-pill-active px-3.5 py-2 font-semibold text-primary-foreground' => $active,
        'rounded-xl px-3.5 py-2 font-medium text-sidebar-foreground hover:bg-sidebar-active/75 hover:text-navy-900' => ! $active,
    ])
>
    @if ($heroiconName)
        <x-dynamic-component
            :component="'heroicon-'.($active ? 's' : 'o').'-'.$heroiconName"
            :class="$iconClass"
            :data-icon-name="$iconName"
            :data-icon-variant="$iconVariant"
            aria-hidden="true"
        />
    @elseif ($icon === 'instagram')
        @if ($active)
            <svg class="{{ $iconClass }}" data-icon-name="instagram" data-icon-variant="solid" aria-hidden="true" fill="currentColor" viewBox="0 0 24 24">
                <path fill-rule="evenodd" clip-rule="evenodd" d="M8 3h8a5 5 0 0 1 5 5v8a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5V8a5 5 0 0 1 5-5Zm4 5a4 4 0 1 0 0 8 4 4 0 0 0 0-8Zm5.2-2.3a1.1 1.1 0 1 0 0 2.2 1.1 1.1 0 0 0 0-2.2Z" />
                <circle cx="12" cy="12" r="2" />
            </svg>
        @else
            <svg class="{{ $iconClass }}" data-icon-name="instagram" data-icon-variant="outline" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <rect x="3" y="3" width="18" height="18" rx="5" stroke-width="1.6" />
                <circle cx="12" cy="12" r="4" stroke-width="1.6" />
                <circle cx="17.2" cy="6.8" r="1.1" fill="currentColor" stroke="none" />
            </svg>
        @endif
    @endif
    <span class="truncate">{{ $slot }}</span>
</a>
