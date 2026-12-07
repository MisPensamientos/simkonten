@props(['size' => 'md', 'variant' => 'brand'])

@php
    // Glyph Instagram dibuat inline sebagai SVG: tidak ada aset biner baru dan
    // tidak ada permintaan jaringan eksternal dari halaman admin.
    $sizes = [
        'sm' => 'h-8 w-8',
        'md' => 'h-10 w-10',
        'lg' => 'h-14 w-14',
    ];

    // `brand` memakai gradien Instagram; `muted` menyesuaikan diri dengan warna
    // teks sekitarnya sehingga tetap terbaca pada konteks netral.
    $variants = [
        'brand' => 'bg-gradient-to-tr from-[#f9ce34] via-[#ee2a7b] to-[#6228d7] text-white',
        'muted' => 'border border-line-200 bg-canvas-100 text-muted-400',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-control '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['brand'])]) }}>
    <svg aria-hidden="true" class="h-1/2 w-1/2 text-black" fill="none" stroke="black" viewBox="0 0 24 24">
        <rect x="3" y="3" width="18" height="18" rx="5" stroke-width="1.8" />
        <circle cx="12" cy="12" r="4" stroke-width="1.8" />
        <circle cx="17.2" cy="6.8" r="1.1" fill="black" stroke="none" />
    </svg>
</span>