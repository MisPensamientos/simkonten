@props(['publicKey'])

<div
    data-push-control
    data-public-key="{{ $publicKey }}"
    data-store-url="{{ route('admin.push-subscriptions.store') }}"
    data-destroy-url-template="{{ route('admin.push-subscriptions.destroy', ['pushSubscription' => '__subscription__']) }}"
    class="rounded-control border border-line-100 bg-canvas-100 p-3"
>
    <div class="flex items-start gap-2.5">
        <span data-push-indicator class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-soft-400" aria-hidden="true"></span>
        <div class="min-w-0 flex-1">
            <p class="text-xs font-medium text-navy-900">Notifikasi browser</p>
            <p id="push-status" data-push-status role="status" aria-live="polite" class="mt-1 break-words text-[11px] leading-relaxed text-soft-500">Memeriksa dukungan browser…</p>
        </div>
    </div>
    <button type="button" data-push-enable class="mt-3 hidden w-full rounded-control bg-primary-600 px-3 py-2 text-left text-xs font-medium text-primary-foreground transition hover:bg-primary-700 disabled:cursor-wait" aria-describedby="push-status">Aktifkan notifikasi browser</button>
    <button type="button" data-push-disable class="mt-3 hidden w-full rounded-control border border-line-200 bg-surface px-3 py-2 text-left text-xs font-medium text-navy-900 transition hover:bg-canvas-200 disabled:cursor-wait" aria-describedby="push-status">Nonaktifkan notifikasi browser</button>
</div>
