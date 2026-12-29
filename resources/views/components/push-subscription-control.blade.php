@props(['publicKey'])

<div
    data-push-control
    data-public-key="{{ $publicKey }}"
    data-store-url="{{ route('admin.push-subscriptions.store') }}"
    data-destroy-url-template="{{ route('admin.push-subscriptions.destroy', ['pushSubscription' => '__subscription__']) }}"
    class="flex items-center justify-between gap-3 px-1.5 py-1"
>
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-1.5">
            <span data-push-indicator class="h-1.5 w-1.5 shrink-0 rounded-full bg-soft-400" aria-hidden="true"></span>
            <p class="text-[12.5px] font-semibold text-navy-900">Notifikasi browser</p>
        </div>
        <p id="push-status" data-push-status role="status" aria-live="polite" class="mt-0.5 text-[11px] leading-snug text-soft-500">
            Memeriksa browser…
        </p>
    </div>

    <button
        type="button"
        role="switch"
        data-push-switch
        aria-checked="false"
        aria-label="Aktifkan notifikasi browser"
        aria-describedby="push-status"
        disabled
        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-pill border border-line-200 bg-canvas-200 p-0.5 transition-colors duration-200 hover:border-line-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-800/50 disabled:cursor-not-allowed disabled:opacity-50"
    >
        <span
            data-push-thumb
            class="pointer-events-none block h-[18px] w-[18px] translate-x-0 rounded-full bg-surface shadow-xs transition-transform duration-200"
        ></span>
    </button>
</div>
