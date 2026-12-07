@props(['invalid' => false])

<textarea {{ $attributes->merge(['class' => 'block w-full rounded-field border bg-canvas-100 px-3 py-2.5 text-[13px] leading-relaxed text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30 '.($invalid ? 'border-danger-600' : 'border-line-200 hover:border-line-300')]) }}>{{ $slot }}</textarea>
