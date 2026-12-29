const sidebar = document.querySelector('#application-sidebar');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const sidebarBackdrop = document.querySelector('[data-sidebar-backdrop]');
const sidebarCloseTriggers = document.querySelectorAll('[data-sidebar-close]');

if (sidebar && sidebarToggle && sidebarBackdrop) {
    let lastFocusedElement;

    const closeSidebar = () => {
        const wasOpen = sidebarToggle.getAttribute('aria-expanded') === 'true';

        sidebar.classList.add('-translate-x-full');
        sidebarBackdrop.classList.add('hidden');
        sidebarToggle.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('overflow-hidden');

        if (wasOpen && lastFocusedElement instanceof HTMLElement) {
            sidebarToggle.focus();
        }
    };

    const openSidebar = () => {
        lastFocusedElement = document.activeElement;
        sidebar.classList.remove('-translate-x-full');
        sidebarBackdrop.classList.remove('hidden');
        sidebarToggle.setAttribute('aria-expanded', 'true');
        document.body.classList.add('overflow-hidden');
    };

    sidebarToggle.addEventListener('click', () => {
        sidebarToggle.getAttribute('aria-expanded') === 'true' ? closeSidebar() : openSidebar();
    });

    sidebarBackdrop.addEventListener('click', closeSidebar);
    sidebarCloseTriggers.forEach((trigger) => trigger.addEventListener('click', closeSidebar));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeSidebar();
    });
}

const pushControl = document.querySelector('[data-push-control]');

if (pushControl) {
    const status = pushControl.querySelector('[data-push-status]');
    const indicator = pushControl.querySelector('[data-push-indicator]');
    const toggle = pushControl.querySelector('[data-push-switch]');
    const thumb = pushControl.querySelector('[data-push-thumb]');
    const publicKey = pushControl.dataset.publicKey;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    let registration;
    let subscriptionId;
    let isSubscribed = false;

    const setStatus = (message, state = 'neutral') => {
        status.textContent = message;
        pushControl.dataset.pushState = state;
        indicator.className = {
            active: 'h-1.5 w-1.5 shrink-0 rounded-full bg-success-600',
            warning: 'h-1.5 w-1.5 shrink-0 rounded-full bg-warning-600',
            error: 'h-1.5 w-1.5 shrink-0 rounded-full bg-danger-600',
        }[state] ?? 'h-1.5 w-1.5 shrink-0 rounded-full bg-soft-400';
    };

    const setSwitchUi = (checked, enabled = true) => {
        isSubscribed = checked;
        if (!toggle || !thumb) return;
        toggle.disabled = !enabled;
        toggle.setAttribute('aria-checked', checked ? 'true' : 'false');
        toggle.setAttribute('aria-label', checked ? 'Nonaktifkan notifikasi browser' : 'Aktifkan notifikasi browser');
        toggle.classList.toggle('bg-primary-700', checked);
        toggle.classList.toggle('border-primary-700', checked);
        toggle.classList.toggle('bg-canvas-200', !checked);
        toggle.classList.toggle('border-line-200', !checked);
        thumb.style.transform = checked ? 'translateX(20px)' : 'translateX(0px)';
    };

    const setBusy = (isBusy) => {
        if (toggle) toggle.disabled = isBusy;
        pushControl.setAttribute('aria-busy', isBusy ? 'true' : 'false');
    };

    const base64UrlToUint8Array = (value) => {
        const padded = `${value}${'='.repeat((4 - (value.length % 4)) % 4)}`.replace(/-/g, '+').replace(/_/g, '/');

        return Uint8Array.from(atob(padded), (character) => character.charCodeAt(0));
    };

    const request = async (url, method, body) => {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: body ? JSON.stringify(body) : undefined,
        });

        if (!response.ok) throw new Error('Permintaan subscription gagal.');

        return response.status === 204 ? null : response.json();
    };

    const sync = async (subscription) => {
        const result = await request(pushControl.dataset.storeUrl, 'POST', subscription.toJSON());
        subscriptionId = result.id;
    };

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        setStatus('Browser belum mendukung.', 'warning');
        setSwitchUi(false, false);
    } else if (!publicKey) {
        setStatus('Belum dikonfigurasi di server.', 'warning');
        setSwitchUi(false, false);
    } else {
        navigator.serviceWorker.register('/service-worker.js')
            .then(async (worker) => {
                registration = worker;
                const existing = await registration.pushManager.getSubscription();

                if (Notification.permission === 'granted' && existing) {
                    await sync(existing);
                    setStatus('Aktif di perangkat ini.', 'active');
                    setSwitchUi(true, true);
                } else if (Notification.permission === 'denied') {
                    setStatus('Izin ditolak di browser.', 'error');
                    setSwitchUi(false, false);
                } else {
                    setStatus('Nonaktif.');
                    setSwitchUi(false, true);
                }
            })
            .catch(() => {
                setStatus('Gagal mendaftarkan service worker.', 'error');
                setSwitchUi(false, false);
            });

        toggle?.addEventListener('click', async () => {
            if (!registration) return;
            setBusy(true);

            if (!isSubscribed) {
                try {
                    const permission = await Notification.requestPermission();

                    if (permission !== 'granted') {
                        setStatus(
                            permission === 'denied' ? 'Izin ditolak di browser.' : 'Izin tidak diberikan.',
                            permission === 'denied' ? 'error' : 'warning'
                        );
                        setSwitchUi(false, permission !== 'denied');
                        return;
                    }

                    const subscription = await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: base64UrlToUint8Array(publicKey),
                    });

                    await sync(subscription);
                    setStatus('Aktif di perangkat ini.', 'active');
                    setSwitchUi(true, true);
                } catch (_) {
                    setStatus('Gagal mengaktifkan notifikasi.', 'error');
                    setSwitchUi(false, true);
                } finally {
                    pushControl.setAttribute('aria-busy', 'false');
                }
            } else {
                try {
                    const subscription = await registration.pushManager.getSubscription();

                    if (subscriptionId) {
                        await request(pushControl.dataset.destroyUrlTemplate.replace('__subscription__', subscriptionId), 'DELETE');
                    }

                    if (subscription) await subscription.unsubscribe();

                    subscriptionId = undefined;
                    setStatus('Nonaktif.');
                    setSwitchUi(false, true);
                } catch (_) {
                    setStatus('Gagal menonaktifkan notifikasi.', 'error');
                    setSwitchUi(true, true);
                } finally {
                    pushControl.setAttribute('aria-busy', 'false');
                }
            }
        });
    }
}

const mediaGuards = document.querySelectorAll('[data-media-guard]');

mediaGuards.forEach((input) => {
    const allowed = (input.dataset.mediaAllowed || '').split(',').map((value) => value.trim()).filter(Boolean);
    const form = input.closest('form');
    const errorElement = form ? form.querySelector('[data-media-error]') : null;
    const imageExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    const videoExtensions = ['mp4', 'mov', 'avi'];
    const allowedLabels = allowed
        .map((kind) => (kind === 'video' ? 'video (MP4, MOV, AVI)' : 'gambar (JPG, JPEG, PNG, WEBP, GIF)'))
        .join(' atau ');

    if (allowed.length === 0) return;

    const kindOf = (file) => {
        const extension = (file.name.split('.').pop() || '').toLowerCase();
        const mime = (file.type || '').toLowerCase();
        const fromExtension = imageExtensions.includes(extension) ? 'image' : (videoExtensions.includes(extension) ? 'video' : null);
        const fromMime = mime.startsWith('image/') ? 'image' : (mime.startsWith('video/') ? 'video' : null);

        if (!fromExtension || (fromMime && fromMime !== fromExtension)) return null;

        return fromExtension;
    };

    const showError = (message) => {
        input.setCustomValidity(message);

        if (errorElement) {
            errorElement.textContent = message;
            errorElement.classList.toggle('hidden', message === '');
        }
    };

    const validate = () => {
        const file = input.files && input.files[0];

        if (!file) {
            showError('');
            return true;
        }

        const kind = kindOf(file);

        if (kind !== null && allowed.includes(kind)) {
            showError('');
            return true;
        }

        showError(`File "${file.name}" tidak kompatibel dengan jenis konten ini. Format yang diizinkan: ${allowedLabels}.`);
        return false;
    };

    input.addEventListener('change', validate);

    if (form) {
        form.addEventListener('submit', (event) => {
            if (validate()) return;

            event.preventDefault();
            input.reportValidity();
        });
    }
});

const headerMenus = [
    document.querySelector('[data-profile-menu]'),
    document.querySelector('[data-notification-menu]'),
].filter(Boolean);

if (headerMenus.length > 0) {
    headerMenus.forEach((menu) => {
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            headerMenus.forEach((other) => {
                if (other !== menu && other.open) other.open = false;
            });
        });
    });

    document.addEventListener('click', (event) => {
        headerMenus.forEach((menu) => {
            if (menu.open && !menu.contains(event.target)) {
                menu.open = false;
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        headerMenus.forEach((menu) => {
            if (menu.open) menu.open = false;
        });
    });
}
