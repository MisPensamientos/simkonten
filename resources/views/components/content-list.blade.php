@props(['isAdmin' => true, 'contents', 'contentTypes', 'allStatuses', 'stats', 'instagramAccounts' => collect()])

@php
    $prefix = 'admin';
    $indexRoute = 'admin.contents.index';
    $createRoute = 'admin.contents.create';
    $currentStatus = request('status');

    $statusTabs = [
        '' => ['label' => 'Semua', 'count' => $stats['total'] ?? 0],
        'DRAFT' => ['label' => 'Draf', 'count' => $stats['draft'] ?? 0],
        'SUBMITTED' => ['label' => 'Menunggu', 'count' => $stats['submitted'] ?? 0],
        'REVISION' => ['label' => 'Revisi', 'count' => $stats['revision'] ?? 0],
        'APPROVED' => ['label' => 'Disetujui', 'count' => $stats['approved'] ?? 0],
        'PUBLISHED' => ['label' => 'Terbit', 'count' => $stats['published'] ?? 0],
    ];
@endphp

<div class="space-y-5">
    <x-ui.page-header
        title="Konten"
        :description="$isAdmin ? 'Pantau, tinjau, jadwalkan, dan terbitkan konten Instagram tim.' : 'Susun materi, unggah media, dan kirim konten Anda untuk ditinjau admin.'"
    >
        @can('create', \App\Models\Content::class)
            <a href="{{ route($createRoute) }}" class="inline-flex min-h-9 items-center justify-center gap-2 rounded-control bg-primary-700 px-3.5 text-[13px] font-medium text-primary-foreground transition hover:bg-primary-800">
                <x-heroicon-o-plus class="h-4 w-4" aria-hidden="true" />
                Buat konten
            </a>
        @endcan
    </x-ui.page-header>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex flex-wrap items-center gap-1 rounded-surface border border-line-100 bg-surface p-1">
            @foreach ($statusTabs as $tabKey => $tab)
                @php
                    $isActiveTab = (string) $currentStatus === (string) $tabKey;
                    $queryParams = array_merge(request()->except(['status', 'page']), $tabKey !== '' ? ['status' => $tabKey] : []);
                @endphp
                <a
                    href="{{ route($indexRoute, $queryParams) }}"
                    @class([
                        'inline-flex shrink-0 items-center gap-1.5 rounded-control px-3 py-1.5 text-[12px] font-medium transition',
                        'bg-primary-700 text-primary-foreground shadow-xs' => $isActiveTab,
                        'text-soft-600 hover:bg-canvas-100 hover:text-navy-900' => ! $isActiveTab,
                    ])
                >
                    <span>{{ $tab['label'] }}</span>
                    <span @class(['text-[11px] tabular-nums', 'text-primary-foreground/85' => $isActiveTab, 'text-soft-400' => ! $isActiveTab])>
                        {{ number_format($tab['count']) }}
                    </span>
                </a>
            @endforeach
        </div>
        <span class="hidden shrink-0 text-[12px] tabular-nums text-soft-500 sm:block">Total Konten {{ number_format($stats['total'] ?? 0) }}</span>
    </div>

    <form method="GET" action="{{ route($indexRoute) }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
        @if ($currentStatus)
            <input type="hidden" name="status" value="{{ $currentStatus }}">
        @endif

        <div class="relative min-w-0 flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-soft-400">
                <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" /></svg>
            </span>
            <input
                type="search"
                name="search"
                value="{{ request('search') }}"
                placeholder="Cari judul atau deskripsi"
                class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 pl-9 pr-3 text-[13px] text-navy-900 placeholder:text-soft-400 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30"
            />
        </div>

        <select
            name="content_type_id"
            class="h-9 w-full rounded-control border border-line-200 bg-canvas-100 px-3 text-[13px] text-navy-900 focus:border-primary-600 focus:outline-none focus:ring-1 focus:ring-primary-600/30 sm:w-56"
        >
            <option value="">Semua jenis konten</option>
            @foreach ($contentTypes as $type)
                <option value="{{ $type->id }}" @selected((string) request('content_type_id') === (string) $type->id)>
                    {{ $type->name }}
                </option>
            @endforeach
        </select>

        <div class="flex shrink-0 items-center gap-2">
            <button type="submit" class="inline-flex h-9 items-center justify-center rounded-control border border-line-200 px-3 text-[13px] font-medium text-navy-900 transition hover:bg-canvas-100">
                Cari
            </button>

            @if (request()->hasAny(['search', 'content_type_id', 'status']))
                <a href="{{ route($indexRoute) }}" class="inline-flex h-9 items-center justify-center rounded-control px-2.5 text-[12px] font-medium text-soft-500 transition hover:text-navy-900">
                    Reset
                </a>
            @endif
        </div>
    </form>

    @if ($contents->isNotEmpty())
        {{-- Bar Aksi Seleksi & Hapus Massal --}}
        <div
            data-bulk-bar
            class="hidden flex-wrap items-center justify-between gap-3 rounded-surface border border-primary-200 bg-primary-50/70 px-4 py-2.5"
        >
            <div class="flex items-center gap-3 text-[13px]">
                <span class="font-semibold text-navy-900">
                    <span data-bulk-count class="tabular-nums">0</span> konten dipilih
                </span>
                <button type="button" data-bulk-select-all class="text-[12px] font-medium text-primary-700 hover:underline">
                    Pilih semua di halaman ini
                </button>
            </div>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    data-bulk-clear
                    class="inline-flex h-8 items-center rounded-control border border-line-200 bg-surface px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100"
                >
                    Batal
                </button>
                @if ($isAdmin)
                    <button
                        type="button"
                        data-bulk-publish-trigger
                        class="inline-flex h-8 items-center gap-1.5 rounded-control bg-primary-700 px-3 text-[12px] font-semibold text-primary-foreground transition hover:bg-primary-800"
                    >
                        <x-heroicon-o-paper-airplane class="size-3.5" aria-hidden="true" />
                        Publikasikan
                    </button>
                @endif
                <button
                    type="button"
                    data-bulk-delete-trigger
                    class="inline-flex h-8 items-center gap-1.5 rounded-control bg-danger-600 px-3 text-[12px] font-semibold text-white transition hover:bg-danger-700"
                >
                    <x-heroicon-o-trash class="size-3.5" aria-hidden="true" />
                    Hapus terpilih
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($contents as $content)
                <x-content-media-card :content="$content" :is-admin="$isAdmin" />
            @endforeach
        </div>

        {{-- Modal Publikasi Langsung + Choosing Account (1 akun atau beda akun per konten) --}}
        @if ($isAdmin)
        <dialog id="content-publish-modal" class="m-auto w-full max-w-lg rounded-surface border border-line-200 p-0 shadow-xl backdrop:bg-strong/60">
            <div class="space-y-4 bg-surface p-6">
                <div class="flex items-center justify-between border-b border-line-100 pb-3">
                    <div>
                        <h3 class="text-[15px] font-semibold text-navy-900" data-publish-modal-title>Publikasikan ke Instagram</h3>
                        <p class="mt-0.5 text-[12px] text-soft-500" data-publish-modal-subtitle>Pilih akun Instagram tujuan sebelum menerbitkan.</p>
                    </div>
                    <button type="button" data-publish-modal-close class="text-lg font-bold text-soft-400 hover:text-navy-900">✕</button>
                </div>

                @if ($instagramAccounts->isEmpty())
                    <div class="space-y-3 rounded-control border border-warning-200 bg-warning-50 p-4 text-[13px] text-warning-700">
                        <p class="font-semibold text-navy-900">Belum ada akun Instagram terhubung</p>
                        <p class="text-[12px] text-soft-600">Hubungkan minimal satu akun Instagram terlebih dahulu untuk menerbitkan konten.</p>
                        <a
                            href="{{ route('admin.instagram-accounts.index') }}"
                            class="inline-flex items-center gap-1.5 rounded-control bg-primary-700 px-3.5 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary-800"
                        >
                            Hubungkan Akun Instagram →
                        </a>
                    </div>
                    <div class="flex justify-end border-t border-line-100 pt-3">
                        <button type="button" data-publish-modal-close class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Tutup</button>
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.contents.publish.batch') }}" data-publish-modal-form class="space-y-4">
                        @csrf
                        <div data-publish-content-inputs></div>

                        {{-- Switcher Mode Akun (tampil saat > 1 konten dipilih) --}}
                        <div data-publish-mode-wrap class="hidden grid-cols-2 gap-2 rounded-control border border-line-200 bg-canvas-100 p-1">
                            <label class="cursor-pointer">
                                <input type="radio" name="mode" value="single" checked data-publish-mode class="peer sr-only" />
                                <span class="flex items-center justify-center rounded-control px-3 py-1.5 text-[12px] font-medium text-soft-600 transition peer-checked:bg-surface peer-checked:text-navy-900 peer-checked:shadow-xs">
                                    1 akun untuk semua
                                </span>
                            </label>
                            <label class="cursor-pointer">
                                <input type="radio" name="mode" value="per_content" data-publish-mode class="peer sr-only" />
                                <span class="flex items-center justify-center rounded-control px-3 py-1.5 text-[12px] font-medium text-soft-600 transition peer-checked:bg-surface peer-checked:text-navy-900 peer-checked:shadow-xs">
                                    Beda akun per konten
                                </span>
                            </label>
                        </div>

                        {{-- Mode 1: Pilih 1 Akun Instagram --}}
                        <div data-publish-single-panel class="space-y-2">
                            <p class="text-[12px] font-semibold text-navy-800">Pilih akun Instagram tujuan</p>
                            <div class="max-h-56 space-y-2 overflow-y-auto pr-1">
                                @foreach ($instagramAccounts as $accIdx => $account)
                                    @php
                                        $uname = '@'.ltrim((string) $account->username, '@');
                                        $accInitial = strtoupper(substr(ltrim((string) $account->username, '@') ?: 'IG', 0, 2));
                                    @endphp
                                    <label class="flex cursor-pointer items-center gap-3 rounded-control border border-line-200 bg-canvas-50 px-3 py-2.5 transition hover:border-primary-400 has-[:checked]:border-primary-700 has-[:checked]:bg-primary-50/70">
                                        <input
                                            type="radio"
                                            name="instagram_account_id"
                                            value="{{ $account->id }}"
                                            @checked($accIdx === 0)
                                            class="h-4 w-4 accent-primary-700"
                                        />
                                        @if ($account->profile_picture_url)
                                            <img src="{{ $account->profile_picture_url }}" alt="{{ $uname }}" class="h-8 w-8 shrink-0 rounded-full border border-line-200 object-cover" />
                                        @else
                                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary-100 text-[11px] font-bold text-primary-800">{{ $accInitial }}</span>
                                        @endif
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-[13px] font-semibold text-navy-900">{{ $uname }}</p>
                                            <p class="text-[11px] text-success-700">Terhubung</p>
                                        </div>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        {{-- Mode 2: Pilih Beda Akun per Konten --}}
                        <div data-publish-per-content-panel class="hidden space-y-2">
                            <p class="text-[12px] font-semibold text-navy-800">Atur akun Instagram per konten</p>
                            <div data-publish-per-content-list class="max-h-60 space-y-2 overflow-y-auto pr-1"></div>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 border-t border-line-100 pt-3">
                            <button type="button" data-publish-modal-close class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Batal</button>
                            <button type="submit" class="inline-flex items-center gap-1.5 rounded-control bg-primary-700 px-4 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary-800">
                                <x-heroicon-o-paper-airplane class="size-3.5" aria-hidden="true" />
                                Publikasikan Sekarang
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </dialog>
        @endif

        {{-- Modal Konfirmasi Hapus Konten (Satuan / Massal) --}}
        <dialog id="content-delete-modal" class="m-auto w-full max-w-md rounded-surface border border-line-200 p-0 shadow-xl backdrop:bg-strong/60">
            <div class="space-y-4 bg-surface p-6">
                <div class="flex items-center justify-between border-b border-line-100 pb-3">
                    <h3 class="text-[15px] font-semibold text-navy-900" data-delete-modal-title>Hapus Konten</h3>
                    <button type="button" data-delete-modal-close class="text-lg font-bold text-soft-400 hover:text-navy-900">✕</button>
                </div>
                <p class="text-[13px] leading-relaxed text-soft-500" data-delete-modal-desc>
                    Konten yang dihapus tidak dapat dipulihkan.
                </p>
                <form method="POST" action="{{ route('admin.contents.bulk-destroy') }}" data-delete-modal-form class="flex items-center justify-end gap-2.5 border-t border-line-100 pt-3">
                    @csrf
                    @method('DELETE')
                    <div data-delete-modal-inputs></div>
                    <button type="button" data-delete-modal-close class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Batal</button>
                    <button type="submit" class="rounded-control bg-danger-600 px-4 py-2 text-xs font-semibold text-white hover:bg-danger-700">Ya, hapus</button>
                </form>
            </div>
        </dialog>
    @else
        <x-ui.empty-state
            title="Tidak ada konten ditemukan"
            :description="$isAdmin ? 'Belum ada konten yang sesuai filter ini.' : 'Coba ubah kata kunci atau filter, atau mulai buat konten baru.'"
        >
            @can('create', \App\Models\Content::class)
                <a href="{{ route($createRoute) }}" class="mt-3 inline-flex items-center rounded-control bg-primary-700 px-3 py-1.5 text-[12px] font-medium text-primary-foreground transition hover:bg-primary-800">
                    Buat konten
                </a>
            @endcan
        </x-ui.empty-state>
    @endif

    @if ($contents->hasPages())
        <x-ui.pagination :paginator="$contents" />
    @endif
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const checkboxes = Array.from(document.querySelectorAll('[data-content-select]'));
            const bulkBar = document.querySelector('[data-bulk-bar]');
            const bulkCount = document.querySelector('[data-bulk-count]');
            const selectAllBtn = document.querySelector('[data-bulk-select-all]');
            const clearBtn = document.querySelector('[data-bulk-clear]');
            const bulkDeleteBtn = document.querySelector('[data-bulk-delete-trigger]');
            const bulkPublishBtn = document.querySelector('[data-bulk-publish-trigger]');
            const modal = document.getElementById('content-delete-modal');
            const modalTitle = modal?.querySelector('[data-delete-modal-title]');
            const modalDesc = modal?.querySelector('[data-delete-modal-desc]');
            const modalForm = modal?.querySelector('[data-delete-modal-form]');
            const modalInputs = modal?.querySelector('[data-delete-modal-inputs]');
            const bulkActionUrl = @json(route('admin.contents.bulk-destroy'));

            const publishModal = document.getElementById('content-publish-modal');
            const publishTitle = publishModal?.querySelector('[data-publish-modal-title]');
            const publishSubtitle = publishModal?.querySelector('[data-publish-modal-subtitle]');
            const publishInputs = publishModal?.querySelector('[data-publish-content-inputs]');
            const publishModeWrap = publishModal?.querySelector('[data-publish-mode-wrap]');
            const publishModeRadios = Array.from(publishModal?.querySelectorAll('[data-publish-mode]') || []);
            const publishSinglePanel = publishModal?.querySelector('[data-publish-single-panel]');
            const publishPerContentPanel = publishModal?.querySelector('[data-publish-per-content-panel]');
            const publishPerContentList = publishModal?.querySelector('[data-publish-per-content-list]');
            const instagramAccountOptions = @json($instagramAccounts->map(fn ($a) => ['id' => $a->id, 'username' => '@'.ltrim((string) $a->username, '@')])->values());
            const batchStatusUrl = @json(route('admin.contents.publications.batch-status'));

            const getChecked = () => checkboxes.filter((cb) => cb.checked);

            const syncBulkUi = () => {
                const selected = getChecked();
                if (bulkCount) bulkCount.textContent = String(selected.length);
                if (bulkBar) {
                    bulkBar.classList.toggle('hidden', selected.length === 0);
                    bulkBar.classList.toggle('flex', selected.length > 0);
                }

                checkboxes.forEach((cb) => {
                    const card = cb.closest('[data-content-card]');
                    if (!card) return;
                    card.classList.toggle('ring-2', cb.checked);
                    card.classList.toggle('ring-primary-600', cb.checked);
                    card.classList.toggle('border-primary-400', cb.checked);
                });

                if (selectAllBtn) {
                    const allChecked = checkboxes.length > 0 && selected.length === checkboxes.length;
                    selectAllBtn.textContent = allChecked ? 'Batalkan semua' : 'Pilih semua di halaman ini';
                }
            };

            checkboxes.forEach((cb) => cb.addEventListener('change', syncBulkUi));

            selectAllBtn?.addEventListener('click', () => {
                const allChecked = checkboxes.length > 0 && getChecked().length === checkboxes.length;
                checkboxes.forEach((cb) => {
                    cb.checked = !allChecked;
                });
                syncBulkUi();
            });

            clearBtn?.addEventListener('click', () => {
                checkboxes.forEach((cb) => {
                    cb.checked = false;
                });
                syncBulkUi();
            });

            modal?.querySelectorAll('[data-delete-modal-close]').forEach((btn) => {
                btn.addEventListener('click', () => modal.close());
            });

            bulkDeleteBtn?.addEventListener('click', () => {
                const selected = getChecked();
                if (!selected.length || !modal || !modalForm || !modalInputs) return;
                modalForm.action = bulkActionUrl;
                modalInputs.innerHTML = '';
                selected.forEach((cb) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'content_ids[]';
                    input.value = cb.value;
                    modalInputs.appendChild(input);
                });
                if (modalTitle) modalTitle.textContent = `Hapus ${selected.length} konten terpilih?`;
                if (modalDesc) modalDesc.textContent = `${selected.length} konten beserta berkas media lokalnya akan dihapus permanen dan tidak dapat dipulihkan.`;
                modal.showModal();
            });

            document.querySelectorAll('[data-single-delete-btn]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    if (!modal || !modalForm || !modalInputs) return;
                    const url = btn.dataset.deleteUrl;
                    const title = btn.dataset.deleteTitle || 'konten ini';
                    modalForm.action = url;
                    modalInputs.innerHTML = '';
                    if (modalTitle) modalTitle.textContent = 'Hapus konten ini?';
                    if (modalDesc) modalDesc.textContent = `Konten "${title}" beserta berkas media lokalnya akan dihapus permanen dan tidak dapat dipulihkan.`;
                    modal.showModal();
                });
            });

            // Modal Publikasi + Choosing Account (1 akun atau beda akun per konten)
            const syncPublishModeUi = () => {
                const mode = publishModeRadios.find((r) => r.checked)?.value || 'single';
                publishSinglePanel?.classList.toggle('hidden', mode !== 'single');
                publishPerContentPanel?.classList.toggle('hidden', mode !== 'per_content');
            };

            publishModeRadios.forEach((r) => r.addEventListener('change', syncPublishModeUi));
            publishModal?.querySelectorAll('[data-publish-modal-close]').forEach((btn) => {
                btn.addEventListener('click', () => publishModal.close());
            });

            const openPublishModal = (items) => {
                if (!publishModal || !items.length) return;
                if (publishInputs) {
                    publishInputs.innerHTML = '';
                    items.forEach((item) => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'content_ids[]';
                        input.value = String(item.id);
                        publishInputs.appendChild(input);
                    });
                }

                if (publishTitle) {
                    publishTitle.textContent = items.length === 1
                        ? `Publikasikan "${items[0].title}"`
                        : `Publikasikan ${items.length} konten terpilih`;
                }
                if (publishSubtitle) {
                    publishSubtitle.textContent = items.length === 1
                        ? 'Pilih akun Instagram tujuan untuk menerbitkan konten ini.'
                        : 'Terbitkan semua ke 1 akun atau pilih akun berbeda untuk tiap konten.';
                }

                const multi = items.length > 1;
                if (publishModeWrap) {
                    publishModeWrap.classList.toggle('hidden', !multi);
                    publishModeWrap.classList.toggle('grid', multi);
                }
                const singleRadio = publishModeRadios.find((r) => r.value === 'single');
                if (singleRadio) singleRadio.checked = true;
                syncPublishModeUi();

                if (publishPerContentList) {
                    publishPerContentList.innerHTML = '';
                    items.forEach((item) => {
                        const row = document.createElement('div');
                        row.className = 'flex items-center justify-between gap-3 rounded-control border border-line-200 bg-canvas-50 px-3 py-2';

                        const label = document.createElement('p');
                        label.className = 'min-w-0 flex-1 truncate text-[12px] font-medium text-navy-900';
                        label.textContent = item.title;

                        const select = document.createElement('select');
                        select.name = `account_map[${item.id}]`;
                        select.className = 'h-8 w-44 shrink-0 rounded-control border border-line-200 bg-surface px-2 text-[12px] text-navy-900';
                        instagramAccountOptions.forEach((acc) => {
                            const opt = document.createElement('option');
                            opt.value = String(acc.id);
                            opt.textContent = acc.username;
                            select.appendChild(opt);
                        });

                        row.appendChild(label);
                        row.appendChild(select);
                        publishPerContentList.appendChild(row);
                    });
                }

                publishModal.showModal();
            };

            bulkPublishBtn?.addEventListener('click', () => {
                const selectedCards = getChecked()
                    .map((cb) => cb.closest('[data-content-card]'))
                    .filter(Boolean);
                if (!selectedCards.length) return;

                const invalid = selectedCards.filter((card) => {
                    const st = card.dataset.contentStatus;
                    const pubSt = card.dataset.pubStatus;
                    return st !== 'APPROVED' && pubSt !== 'failed';
                });

                if (invalid.length > 0) {
                    window.simkontenToast?.show({
                        key: 'publish-status-guard',
                        tone: 'warning',
                        title: 'Sebagian konten belum siap tayang',
                        message: 'Hanya konten berstatus Disetujui (atau Gagal tayang) yang dapat dipublikasikan.',
                        duration: 6000,
                    });
                    return;
                }

                openPublishModal(selectedCards.map((card) => ({
                    id: card.dataset.contentCard,
                    title: card.dataset.contentTitle || 'Konten',
                })));
            });

            document.querySelectorAll('[data-single-publish-btn]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    openPublishModal([{
                        id: btn.dataset.contentId,
                        title: btn.dataset.contentTitle || 'Konten',
                    }]);
                });
            });

            // Auto-refresh adaptif Live Badge & Media Video pada Card Content (2.5-3 dtk saat aktif, 10 dtk saat idle)
            const allCards = Array.from(document.querySelectorAll('[data-content-card]'));
            const activeCards = () => allCards.filter((c) => ['pending', 'processing'].includes(c.dataset.pubStatus || '') || c.dataset.videoProcessing === '1');

            const renderCardBadgeHtml = (item) => {
                if (item.pub_status === 'pending') {
                    return '<span title="Menunggu antrean publikasi" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-warning-200 bg-warning-50 text-warning-700 shadow-surface"><svg class="size-3.5 animate-pulse" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><span class="sr-only">Menunggu antrean publikasi</span></span>';
                }
                if (item.pub_status === 'processing') {
                    return '<span title="Sedang mempublikasikan ke Instagram" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-primary-200 bg-primary-50 text-primary-800 shadow-surface"><svg class="size-3.5 animate-spin" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" /></svg><span class="sr-only">Sedang mempublikasikan</span></span>';
                }
                if (item.pub_status === 'failed') {
                    const errText = item.last_error || 'Publikasi gagal';
                    const errAttr = errText.replace(/"/g, '&quot;');
                    return `<span title="Gagal tayang: ${errAttr}" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-danger-200 bg-danger-50 text-danger-700 shadow-surface"><svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg><span class="sr-only">Gagal tayang: ${errAttr}</span></span>`;
                }
                if (item.pub_status === 'published' || item.content_status === 'PUBLISHED') {
                    return '<span title="Terbit" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-success-200 bg-success-100 text-success-700 shadow-surface"><svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.603 3.799A4.49 4.49 0 0 1 12 2.25c1.357 0 2.573.6 3.397 1.549a4.49 4.49 0 0 1 3.498 1.307 4.491 4.491 0 0 1 1.307 3.497A4.49 4.49 0 0 1 21.75 12a4.49 4.49 0 0 1-1.549 3.397 4.491 4.491 0 0 1-1.307 3.497 4.491 4.491 0 0 1-3.497 1.307A4.49 4.49 0 0 1 12 21.75a4.49 4.49 0 0 1-3.397-1.549 4.49 4.49 0 0 1-3.498-1.306 4.491 4.491 0 0 1-1.307-3.498A4.49 4.49 0 0 1 2.25 12c0-1.357.6-2.573 1.549-3.397a4.49 4.49 0 0 1 1.307-3.497 4.49 4.49 0 0 1 3.497-1.307Zm7.007 6.387a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" /></svg><span class="sr-only">Status: Terbit</span></span>';
                }
                return null;
            };

            let pollTimeout = null;
            const scheduleNextPoll = (fast) => {
                if (pollTimeout) window.clearTimeout(pollTimeout);
                pollTimeout = window.setTimeout(pollCards, fast ? 3000 : 10000);
            };

            const pollCards = async () => {
                if (!allCards.length || !batchStatusUrl) return;
                if (document.hidden) {
                    scheduleNextPoll(false);
                    return;
                }
                const ids = allCards.map((c) => c.dataset.contentCard).filter(Boolean);
                if (!ids.length) return;

                try {
                    const res = await fetch(`${batchStatusUrl}?ids=${encodeURIComponent(ids.join(','))}`, {
                        headers: { Accept: 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!res.ok) {
                        scheduleNextPoll(false);
                        return;
                    }
                    const data = await res.json();

                    Object.entries(data.items || {}).forEach(([id, info]) => {
                        const card = document.querySelector(`[data-content-card="${id}"]`);
                        if (!card) return;
                        const prevPub = card.dataset.pubStatus || '';
                        const prevContent = card.dataset.contentStatus || '';
                        const prevMediaSig = card.dataset.mediaSig || '';
                        card.dataset.pubStatus = info.pub_status || '';
                        card.dataset.contentStatus = info.content_status || prevContent;

                        // Reload otomatis elemen <video> di kartu bila background ProcessUploadedVideoJob baru selesai crop
                        if (info.media_sig && prevMediaSig && info.media_sig !== prevMediaSig) {
                            card.dataset.mediaSig = info.media_sig;
                            card.dataset.videoProcessing = '0';
                            Object.entries(info.videos || {}).forEach(([fileId, media]) => {
                                const videoEl = card.querySelector(`[data-card-video="${fileId}"]`);
                                if (!videoEl || !media.src) return;
                                const wasPaused = videoEl.paused;
                                videoEl.src = media.src;
                                if (media.poster) {
                                    videoEl.poster = media.poster;
                                }
                                videoEl.load();
                                if (!wasPaused) videoEl.play().catch(() => {});
                            });
                        }

                        const slot = card.querySelector('[data-card-status-slot]');
                        const html = renderCardBadgeHtml(info);
                        if (slot && html) slot.innerHTML = html;

                        // Sinkronkan tombol footer kartu tanpa refresh
                        const pubBtn = card.querySelector('[data-single-publish-btn]');
                        if (pubBtn) {
                            if (info.pub_status === 'published' || info.content_status === 'PUBLISHED') {
                                pubBtn.classList.add('hidden');
                            } else if (info.pub_status === 'failed') {
                                pubBtn.classList.remove('hidden');
                                pubBtn.textContent = 'Coba lagi';
                            } else if (info.pub_status === 'pending' || info.pub_status === 'processing') {
                                pubBtn.classList.add('hidden');
                            }
                        }

                        const igLink = card.querySelector('[data-open-instagram-link]');
                        if (igLink) {
                            if ((info.pub_status === 'published' || info.content_status === 'PUBLISHED') && info.publication_url) {
                                igLink.href = info.publication_url;
                                igLink.hidden = false;
                                igLink.classList.remove('hidden');
                                igLink.classList.add('inline-flex');
                            } else {
                                igLink.hidden = true;
                                igLink.classList.add('hidden');
                                igLink.classList.remove('inline-flex');
                            }
                        }

                        if (prevPub !== info.pub_status) {
                            const title = card.dataset.contentTitle || 'Konten';
                            if (info.pub_status === 'published' && (prevPub === 'pending' || prevPub === 'processing' || prevContent !== 'PUBLISHED')) {
                                window.simkontenToast?.show({
                                    key: `pub-done-${id}`,
                                    tone: 'success',
                                    title: 'Publikasi berhasil',
                                    message: `"${title}" berhasil terbit di Instagram${info.account_username ? ' (' + info.account_username + ')' : ''}.`,
                                    duration: 6000,
                                });
                            } else if (info.pub_status === 'failed' && prevPub !== 'failed') {
                                window.simkontenToast?.show({
                                    key: `pub-fail-${id}`,
                                    tone: 'danger',
                                    title: 'Publikasi gagal',
                                    message: info.last_error || `"${title}" gagal diterbitkan ke Instagram.`,
                                    duration: 8000,
                                });
                            }
                        }
                    });

                    const hasFastNeed = Boolean(data.has_active_job) || activeCards().length > 0;
                    scheduleNextPoll(hasFastNeed);
                } catch (_) {
                    scheduleNextPoll(false);
                }
            };

            // Submit modal Publikasikan via AJAX agar langsung update badge kartu tanpa reload halaman
            const publishForm = publishModal?.querySelector('[data-publish-modal-form]');
            publishForm?.addEventListener('submit', async (event) => {
                event.preventDefault();
                const submitBtn = publishForm.querySelector('button[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;

                try {
                    const formData = new FormData(publishForm);
                    const targetIds = formData.getAll('content_ids[]').map(String);
                    const res = await fetch(publishForm.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData,
                        credentials: 'same-origin',
                    });
                    const data = await res.json().catch(() => ({}));

                    publishModal.close();
                    checkboxes.forEach((cb) => { cb.checked = false; });
                    syncBulkUi();

                    if (data.success) {
                        targetIds.forEach((id) => {
                            const card = document.querySelector(`[data-content-card="${id}"]`);
                            if (!card) return;
                            card.dataset.pubStatus = 'pending';
                            const slot = card.querySelector('[data-card-status-slot]');
                            if (slot) slot.innerHTML = renderCardBadgeHtml({ pub_status: 'pending' });
                            card.querySelector('[data-single-publish-btn]')?.classList.add('hidden');
                        });
                        window.simkontenToast?.show({
                            key: 'publish-queued',
                            tone: 'success',
                            title: 'Publikasi dimulai',
                            message: data.success,
                            duration: 5000,
                        });
                        scheduleNextPoll(true);
                    }
                    if (data.error) {
                        window.simkontenToast?.show({
                            key: 'publish-error',
                            tone: 'danger',
                            title: 'Sebagian gagal diproses',
                            message: data.error,
                            duration: 7000,
                        });
                    }
                } catch (_) {
                    publishForm.submit();
                } finally {
                    if (submitBtn) submitBtn.disabled = false;
                }
            });

            if (allCards.length > 0 && batchStatusUrl) {
                scheduleNextPoll(activeCards().length > 0);
                document.addEventListener('visibilitychange', () => {
                    if (!document.hidden) pollCards();
                });
            }
        });
    </script>
@endonce
