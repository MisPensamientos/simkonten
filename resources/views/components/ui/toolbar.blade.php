<div {{ $attributes->merge(['class' => 'flex flex-col gap-3 rounded-surface border border-line-100 bg-surface p-3 sm:flex-row sm:items-center sm:justify-between']) }}>
    {{ $slot }}
</div>
