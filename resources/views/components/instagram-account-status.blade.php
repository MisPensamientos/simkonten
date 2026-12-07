@props(['account'])

@php
    // Status domain ACC-02 dipakai apa adanya. Tidak ada status baru yang
    // dibuat untuk UI — pemetaan di bawah hanya mencakup ketiga konstanta
    // model, dan nilai tak dikenal ditampilkan apa adanya sebagai fallback
    // agar tidak pernah menyembunyikan keadaan yang tidak terduga.
    $map = [
        \App\Models\InstagramAccount::STATUS_CONNECTED => ['Terhubung', 'success'],
        \App\Models\InstagramAccount::STATUS_DISCONNECTED => ['Terputus', 'neutral'],
        \App\Models\InstagramAccount::STATUS_ERROR => ['Error', 'danger'],
    ];

    [$label, $tone] = $map[$account->status] ?? [(string) $account->status, 'neutral'];

    // `last_error` sudah disanitasi sebelum disimpan (LifecycleService), jadi
    // aman untuk ditampilkan sebagai konteks tambahan pada status error.
    $hint = $account->isError() && filled($account->last_error) ? $account->last_error : null;
@endphp

<span title="{{ $hint }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5']) }}>
    <x-ui.badge :tone="$tone">
        <span class="sr-only">Status: </span>{{ $label }}
    </x-ui.badge>
</span>
