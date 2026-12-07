@props(['account'])

@php
    // Lamp indikator status pada Account List.
    //
    // Ini SENGAJA bukan badge: wireframe ACC-04 meminta setiap akun tampil
    // sebagai row sederhana tanpa badge/label status, jadi status diringkas
    // menjadi satu titik warna.
    //
    // Warna saja tidak cukup untuk aksesibilitas — karena itu setiap lamp
    // membawa teks tersembunyi dan `title`, sehingga pembaca layar dan hover
    // tetap menyampaikan status yang sama.
    $map = [
        \App\Models\InstagramAccount::STATUS_CONNECTED => ['Hijau', 'Terhubung', 'bg-success-700'],
        \App\Models\InstagramAccount::STATUS_DISCONNECTED => ['Merah', 'Terputus', 'bg-danger-700'],
        \App\Models\InstagramAccount::STATUS_ERROR => ['Merah', 'Error', 'bg-danger-700'],
    ];

    [$warna, $label, $kelas] = $map[$account->status] ?? ['Abu-abu', (string) $account->status, 'bg-muted-400'];

    // `last_error` sudah disanitasi sebelum disimpan (LifecycleService), jadi
    // aman dipakai sebagai tooltip konteks pada status error.
    $title = $account->isError() && filled($account->last_error)
        ? "Status: {$label} — {$account->last_error}"
        : "Status: {$label}";
@endphp

<span
    {{ $attributes->merge(['class' => 'inline-flex h-2.5 w-2.5 shrink-0 rounded-full '.$kelas]) }}
    title="{{ $title }}"
    aria-hidden="true"
></span>
<span class="sr-only">Status akun: {{ $label }} (lamp {{ $warna }})</span>
