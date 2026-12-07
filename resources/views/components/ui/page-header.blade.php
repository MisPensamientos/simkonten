@props(['eyebrow' => null, 'title', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4 border-b border-line-100 pb-5 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-primary-700">{{ $eyebrow }}</p>
        @endif
        <x-heading :heading-level="1" size="lg" class="font-heading mt-1 text-[28px] font-semibold leading-tight tracking-tight text-navy-900">
            {{ $title }}
        </x-heading>
        @if ($description)
            <x-paragraph class="mt-1.5 max-w-2xl text-[13px] leading-relaxed">
                {{ $description }}
            </x-paragraph>
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
