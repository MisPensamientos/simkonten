@props(['title' => 'Belum ada data', 'description' => null, 'icon' => 'heroicon-o-inbox'])

<x-empty :title="$title" :description="$description" :icon="$icon" {{ $attributes->merge(['class' => 'bg-surface']) }}>
    @if (trim($slot) !== '')
        {{ $slot }}
    @endif
</x-empty>
