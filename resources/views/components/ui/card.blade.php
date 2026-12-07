@props(['title' => null, 'description' => null, 'padding' => 'p-5', 'style' => 'default'])

<x-card :style="$style" {{ $attributes->merge(['class' => 'shadow-surface '.$padding]) }}>
    @if ($title || $description)
        <x-card-header class="px-0">
            @if ($title)
                <x-card-title :heading-level="2">{{ $title }}</x-card-title>
            @endif
            @if ($description)
                <x-paragraph class="mt-0.5 text-[12px]">{{ $description }}</x-paragraph>
            @endif
        </x-card-header>
    @endif
    <x-card-body class="px-0">
        {{ $slot }}
    </x-card-body>
</x-card>
