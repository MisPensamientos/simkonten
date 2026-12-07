@props(['invalid' => false])

<select {{ $attributes->merge(['class' => 'block h-10 w-full rounded-field border bg-canvas-100 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30 '.($invalid ? 'border-danger-600' : 'border-line-200 hover:border-line-300')]) }}>
    {{ $slot }}
</select>
