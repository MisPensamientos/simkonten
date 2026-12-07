@props(['invalid' => false])

<input type="checkbox" {{ $attributes->merge(['class' => 'h-4 w-4 rounded-[4px] border-line-300 bg-canvas-100 text-primary-600 focus:ring-primary-600/30 '.($invalid ? 'border-danger-600' : '')]) }}>
