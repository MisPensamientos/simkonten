@props(['isAdmin' => true, 'contents', 'contentTypes', 'allStatuses', 'stats'])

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
            const modal = document.getElementById('content-delete-modal');
            const modalTitle = modal?.querySelector('[data-delete-modal-title]');
            const modalDesc = modal?.querySelector('[data-delete-modal-desc]');
            const modalForm = modal?.querySelector('[data-delete-modal-form]');
            const modalInputs = modal?.querySelector('[data-delete-modal-inputs]');
            const bulkActionUrl = @json(route('admin.contents.bulk-destroy'));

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
        });
    </script>
@endonce
