@props(['head' => null])

<x-card {{ $attributes->merge(['class' => 'gap-0 overflow-hidden py-0 shadow-surface']) }}>
    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-[13px]">
            @if (! is_null($head))
                <thead class="border-b border-line-100 bg-canvas-100/60 text-[10px] font-semibold uppercase tracking-[0.12em] text-soft-400 [&_th]:px-4 [&_th]:py-3">
                    {{ $head }}
                </thead>
            @endif
            <tbody class="divide-y divide-line-100 [&_td]:px-4 [&_td]:py-3.5">
                {{ $slot }}
            </tbody>
        </table>
    </div>
</x-card>
