@props([
    'account',
    'size' => 'sm',
])

@php
    $dimensionClass = match ($size) {
        'lg' => 'h-14 w-14 text-[16px]',
        'md' => 'h-12 w-12 text-[14px]',
        default => 'h-10 w-10 text-[13px]',
    };

    $rawHandle = ltrim((string) ($account->username ?: $account->ig_user_id ?: 'IG'), '@');
    $initials = strtoupper(mb_substr(preg_replace('/[^a-zA-Z0-9]/', '', $rawHandle) ?: 'IG', 0, 2));
    $altText = $account->username ? 'Avatar @'.$account->username : 'Avatar akun Instagram';
@endphp

<span
    data-instagram-account-avatar
    class="relative inline-flex shrink-0 items-center justify-center overflow-hidden rounded-full border border-line-200 bg-primary-100 font-semibold tracking-tight text-primary-800 {{ $dimensionClass }}"
>
    @if (filled($account->profile_picture_url))
        <img
            src="{{ $account->profile_picture_url }}"
            alt="{{ $altText }}"
            loading="lazy"
            referrerpolicy="no-referrer"
            onerror="this.classList.add('hidden'); this.nextElementSibling?.classList.remove('hidden');"
            class="h-full w-full object-cover"
        />
        <span class="hidden select-none">{{ $initials }}</span>
    @else
        <span class="select-none">{{ $initials }}</span>
    @endif
</span>
