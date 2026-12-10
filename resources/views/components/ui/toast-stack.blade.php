@php
    $initialToasts = [];

    if (session('success')) {
        $initialToasts[] = [
            'key' => 'flash-success',
            'tone' => 'success',
            'title' => null,
            'message' => (string) session('success'),
            'items' => [],
            'duration' => 5000,
        ];
    }

    if (session('status')) {
        $initialToasts[] = [
            'key' => 'flash-status',
            'tone' => 'success',
            'title' => null,
            'message' => (string) session('status'),
            'items' => [],
            'duration' => 5000,
        ];
    }

    if (session('info')) {
        $initialToasts[] = [
            'key' => 'flash-info',
            'tone' => 'info',
            'title' => null,
            'message' => (string) session('info'),
            'items' => [],
            'duration' => 5000,
        ];
    }

    if (session('warning')) {
        $initialToasts[] = [
            'key' => 'flash-warning',
            'tone' => 'warning',
            'title' => null,
            'message' => (string) session('warning'),
            'items' => [],
            'duration' => 7000,
        ];
    }

    if (session('report_warnings') && is_array(session('report_warnings'))) {
        $initialToasts[] = [
            'key' => 'flash-report-warnings',
            'tone' => 'warning',
            'title' => 'Catatan sinkronisasi',
            'message' => '',
            'items' => array_values(array_map('strval', session('report_warnings'))),
            'duration' => 8000,
        ];
    }

    if (session('error')) {
        $initialToasts[] = [
            'key' => 'flash-error',
            'tone' => 'danger',
            'title' => null,
            'message' => (string) session('error'),
            'items' => [],
            'duration' => 7000,
        ];
    }

    if (isset($errors) && $errors->any()) {
        if ($errors->has('instagram_connection')) {
            $initialToasts[] = [
                'key' => 'error-instagram-connection',
                'tone' => 'danger',
                'title' => 'Koneksi Instagram gagal',
                'message' => (string) $errors->first('instagram_connection'),
                'items' => [],
                'duration' => 8000,
            ];
        }

        $otherErrors = collect($errors->getMessages())
            ->except(['instagram_connection'])
            ->flatten()
            ->unique()
            ->values()
            ->all();

        if (count($otherErrors) === 1) {
            $initialToasts[] = [
                'key' => 'error-validation',
                'tone' => 'danger',
                'title' => null,
                'message' => (string) $otherErrors[0],
                'items' => [],
                'duration' => 7000,
            ];
        } elseif (count($otherErrors) > 1) {
            $initialToasts[] = [
                'key' => 'error-validation',
                'tone' => 'danger',
                'title' => 'Periksa kembali data Anda',
                'message' => '',
                'items' => array_map('strval', $otherErrors),
                'duration' => 8000,
            ];
        }
    }

    $toneStyles = [
        'success' => [
            'card' => 'border-success-200 bg-surface',
            'bar' => 'bg-success-600',
            'iconWrap' => 'bg-success-50 text-success-700',
            'title' => 'text-navy-900',
        ],
        'danger' => [
            'card' => 'border-danger-200 bg-surface',
            'bar' => 'bg-danger-600',
            'iconWrap' => 'bg-danger-50 text-danger-700',
            'title' => 'text-navy-900',
        ],
        'warning' => [
            'card' => 'border-warning-200 bg-surface',
            'bar' => 'bg-warning-600',
            'iconWrap' => 'bg-warning-50 text-warning-700',
            'title' => 'text-navy-900',
        ],
        'info' => [
            'card' => 'border-line-200 bg-surface',
            'bar' => 'bg-primary-700',
            'iconWrap' => 'bg-canvas-100 text-primary-700',
            'title' => 'text-navy-900',
        ],
    ];
@endphp

<div
    data-toast-stack
    aria-live="polite"
    aria-atomic="false"
    class="pointer-events-none fixed inset-x-4 top-4 z-50 flex flex-col gap-2.5 sm:inset-x-auto sm:right-5 sm:top-5 sm:w-full sm:max-w-sm"
>
    @foreach ($initialToasts as $toast)
        @php
            $style = $toneStyles[$toast['tone']] ?? $toneStyles['info'];
            $role = in_array($toast['tone'], ['danger', 'warning'], true) ? 'alert' : 'status';
        @endphp
        <div
            data-toast-item
            data-toast-key="{{ $toast['key'] }}"
            data-toast-duration="{{ $toast['duration'] }}"
            role="{{ $role }}"
            class="pointer-events-auto relative flex items-start gap-3 overflow-hidden rounded-surface border {{ $style['card'] }} p-3.5 pl-4 shadow-surface transition-all duration-200"
        >
            <span class="absolute inset-y-0 left-0 w-1 {{ $style['bar'] }}" aria-hidden="true"></span>

            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full {{ $style['iconWrap'] }}" aria-hidden="true">
                @if ($toast['tone'] === 'success')
                    <x-heroicon-o-check-circle class="size-4" />
                @elseif ($toast['tone'] === 'danger')
                    <x-heroicon-o-x-circle class="size-4" />
                @elseif ($toast['tone'] === 'warning')
                    <x-heroicon-o-exclamation-triangle class="size-4" />
                @else
                    <x-heroicon-o-information-circle class="size-4" />
                @endif
            </span>

            <div class="min-w-0 flex-1 text-[13px] leading-snug">
                @if ($toast['title'])
                    <p class="font-semibold {{ $style['title'] }}">{{ $toast['title'] }}</p>
                @endif
                @if ($toast['message'] !== '')
                    <p class="{{ $toast['title'] ? 'mt-0.5 text-soft-500' : 'text-navy-900' }}">{{ $toast['message'] }}</p>
                @endif
                @if (! empty($toast['items']))
                    <ul class="mt-1 list-disc space-y-0.5 pl-4 text-[12px] text-soft-500">
                        @foreach ($toast['items'] as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <button
                type="button"
                data-toast-close
                aria-label="Tutup notifikasi"
                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-control text-soft-400 transition hover:bg-canvas-100 hover:text-navy-900 focus:outline-none"
            >
                <x-heroicon-o-x-mark class="size-4" aria-hidden="true" />
            </button>
        </div>
    @endforeach
</div>

@once
    <script>
        (() => {
            if (window.simkontenToast) return;

            const stack = document.querySelector('[data-toast-stack]');
            if (!stack) return;

            const toneMap = {
                success: {
                    card: 'border-success-200 bg-surface',
                    bar: 'bg-success-600',
                    iconWrap: 'bg-success-50 text-success-700',
                    svg: '<svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>',
                },
                danger: {
                    card: 'border-danger-200 bg-surface',
                    bar: 'bg-danger-600',
                    iconWrap: 'bg-danger-50 text-danger-700',
                    svg: '<svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m9.75 9.75 4.5 4.5m0-4.5-4.5 4.5M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>',
                },
                warning: {
                    card: 'border-warning-200 bg-surface',
                    bar: 'bg-warning-600',
                    iconWrap: 'bg-warning-50 text-warning-700',
                    svg: '<svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>',
                },
                info: {
                    card: 'border-line-200 bg-surface',
                    bar: 'bg-primary-700',
                    iconWrap: 'bg-canvas-100 text-primary-700',
                    svg: '<svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>',
                },
            };

            const timers = new WeakMap();

            const removeToast = (el) => {
                if (!el || !el.isConnected) return;
                const timer = timers.get(el);
                if (timer) window.clearTimeout(timer);
                el.style.opacity = '0';
                el.style.transform = 'translateX(12px)';
                window.setTimeout(() => {
                    if (el.isConnected) el.remove();
                }, 180);
            };

            const scheduleDismiss = (el, duration) => {
                const existing = timers.get(el);
                if (existing) window.clearTimeout(existing);
                if (!duration || duration <= 0) return;
                const id = window.setTimeout(() => removeToast(el), duration);
                timers.set(el, id);
            };

            const bindToast = (el, duration) => {
                const closeBtn = el.querySelector('[data-toast-close]');
                closeBtn?.addEventListener('click', () => removeToast(el));

                if (duration > 0) {
                    scheduleDismiss(el, duration);
                    el.addEventListener('mouseenter', () => {
                        const t = timers.get(el);
                        if (t) window.clearTimeout(t);
                    });
                    el.addEventListener('mouseleave', () => scheduleDismiss(el, 2500));
                }
            };

            stack.querySelectorAll('[data-toast-item]').forEach((el) => {
                const duration = Number(el.dataset.toastDuration || 5000);
                bindToast(el, duration);
            });

            const buildToastEl = ({ key, tone = 'info', title = '', message = '', duration = 6000 }) => {
                const style = toneMap[tone] || toneMap.info;
                const el = document.createElement('div');
                el.dataset.toastItem = 'true';
                if (key) el.dataset.toastKey = key;
                el.dataset.toastDuration = String(duration);
                el.setAttribute('role', tone === 'danger' || tone === 'warning' ? 'alert' : 'status');
                el.className = `pointer-events-auto relative flex items-start gap-3 overflow-hidden rounded-surface border ${style.card} p-3.5 pl-4 shadow-surface transition-all duration-200`;
                el.style.opacity = '0';
                el.style.transform = 'translateX(12px)';

                const bar = document.createElement('span');
                bar.className = `absolute inset-y-0 left-0 w-1 ${style.bar}`;
                bar.setAttribute('aria-hidden', 'true');

                const icon = document.createElement('span');
                icon.className = `mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full ${style.iconWrap}`;
                icon.setAttribute('aria-hidden', 'true');
                icon.innerHTML = style.svg;

                const body = document.createElement('div');
                body.className = 'min-w-0 flex-1 text-[13px] leading-snug';
                if (title) {
                    const titleEl = document.createElement('p');
                    titleEl.className = 'font-semibold text-navy-900';
                    titleEl.textContent = title;
                    body.appendChild(titleEl);
                }
                const msgEl = document.createElement('p');
                msgEl.dataset.toastMessage = 'true';
                msgEl.className = title ? 'mt-0.5 text-soft-500' : 'text-navy-900';
                msgEl.textContent = message;
                body.appendChild(msgEl);

                const closeBtn = document.createElement('button');
                closeBtn.type = 'button';
                closeBtn.dataset.toastClose = 'true';
                closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
                closeBtn.className = 'flex h-6 w-6 shrink-0 items-center justify-center rounded-control text-soft-400 transition hover:bg-canvas-100 hover:text-navy-900 focus:outline-none';
                closeBtn.innerHTML = '<svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>';

                el.appendChild(bar);
                el.appendChild(icon);
                el.appendChild(body);
                el.appendChild(closeBtn);
                return el;
            };

            window.simkontenToast = {
                show({ key = '', tone = 'info', title = '', message = '', duration = 6000 } = {}) {
                    if (!message) {
                        if (key) this.dismiss(key);
                        return;
                    }

                    if (key) {
                        const existing = stack.querySelector(`[data-toast-key="${CSS.escape(key)}"]`);
                        if (existing) {
                            const msgEl = existing.querySelector('[data-toast-message]');
                            if (msgEl) msgEl.textContent = message;
                            scheduleDismiss(existing, duration);
                            return;
                        }
                    }

                    const el = buildToastEl({ key, tone, title, message, duration });
                    stack.appendChild(el);
                    bindToast(el, duration);

                    window.requestAnimationFrame(() => {
                        el.style.opacity = '1';
                        el.style.transform = 'translateX(0)';
                    });
                },

                dismiss(key) {
                    if (!key) return;
                    const existing = stack.querySelector(`[data-toast-key="${CSS.escape(key)}"]`);
                    if (existing) removeToast(existing);
                },
            };
        })();
    </script>
@endonce
