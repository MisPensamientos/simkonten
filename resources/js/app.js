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
    const enable = pushControl.querySelector('[data-push-enable]');
    const disable = pushControl.querySelector('[data-push-disable]');
    const publicKey = pushControl.dataset.publicKey;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    let registration;
    let subscriptionId;

    const setStatus = (message, state = 'neutral') => {
        status.textContent = message;
        pushControl.dataset.pushState = state;
        indicator.className = {
            active: 'mt-1 h-2 w-2 shrink-0 rounded-full bg-success-700',
            warning: 'mt-1 h-2 w-2 shrink-0 rounded-full bg-warning-700',
            error: 'mt-1 h-2 w-2 shrink-0 rounded-full bg-danger-700',
        }[state] ?? 'mt-1 h-2 w-2 shrink-0 rounded-full bg-structural-400';
    };

    const setBusy = (button, isBusy) => {
        button.disabled = isBusy;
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
        setStatus('Browser ini belum mendukung notifikasi browser.', 'warning');
    } else if (!publicKey) {
        setStatus('Notifikasi browser belum dikonfigurasi di server.', 'warning');
    } else {
        navigator.serviceWorker.register('/service-worker.js')
            .then(async (worker) => {
                registration = worker;
                const existing = await registration.pushManager.getSubscription();

                if (Notification.permission === 'granted' && existing) {
                    await sync(existing);
                    setStatus('Notifikasi browser aktif.', 'active');
                    disable.classList.remove('hidden');
                } else if (Notification.permission === 'denied') {
                    setStatus('Izin notifikasi ditolak di browser.', 'error');
                } else {
                    setStatus('Aktifkan untuk menerima notifikasi saat aplikasi tidak terbuka.');
                    enable.classList.remove('hidden');
                }
            })
            .catch(() => setStatus('Service worker tidak dapat didaftarkan.', 'error'));

        enable.addEventListener('click', async () => {
            setBusy(enable, true);

            try {
                const permission = await Notification.requestPermission();

                if (permission !== 'granted') {
                    setStatus('Izin notifikasi tidak diberikan.', permission === 'denied' ? 'error' : 'warning');
                    return;
                }

                const subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: base64UrlToUint8Array(publicKey),
                });

                await sync(subscription);
                setStatus('Notifikasi browser aktif.', 'active');
                enable.classList.add('hidden');
                disable.classList.remove('hidden');
            } catch (_) {
                setStatus('Notifikasi browser gagal diaktifkan.', 'error');
            } finally {
                setBusy(enable, false);
            }
        });

        disable.addEventListener('click', async () => {
            setBusy(disable, true);

            try {
                const subscription = await registration.pushManager.getSubscription();

                if (subscriptionId) {
                    await request(pushControl.dataset.destroyUrlTemplate.replace('__subscription__', subscriptionId), 'DELETE');
                }

                if (subscription) await subscription.unsubscribe();

                subscriptionId = undefined;
                setStatus('Notifikasi browser dinonaktifkan.');
                disable.classList.add('hidden');
                enable.classList.remove('hidden');
            } catch (_) {
                setStatus('Notifikasi browser gagal dinonaktifkan.', 'error');
            } finally {
                setBusy(disable, false);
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

const profileMenu = document.querySelector('[data-profile-menu]');

if (profileMenu) {
    document.addEventListener('click', (event) => {
        if (profileMenu.open && !profileMenu.contains(event.target)) {
            profileMenu.open = false;
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && profileMenu.open) {
            profileMenu.open = false;
        }
    });
}
