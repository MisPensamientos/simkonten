@props(['title' => null, 'description' => null, 'flush' => false, 'style' => 'default'])

<x-card :style="$style" {{ $attributes->merge(['class' => 'gap-0 py-0 shadow-surface']) }}>
    @if ($title || isset($actions))
        <x-card-header class="border-b border-line-100 px-5 py-3.5">
            @if ($title)
                <x-card-title :heading-level="2" class="text-[14px]">{{ $title }}</x-card-title>
            @endif
            @if ($description)
                <x-paragraph class="mt-0.5 text-[12px]">{{ $description }}</x-paragraph>
            @endif

            @isset($actions)
                <x-slot:action>
                    {{ $actions }}
                </x-slot:action>
            @endisset
        </x-card-header>
    @endif
    <x-card-body @class(['p-5' => ! $flush, 'px-0' => $flush])>
        {{ $slot }}
    </x-card-body>
</x-card>
