@extends('layouts.app')

@section('title', 'Jadwal')
@section('page-title', 'Jadwal')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Jadwal</span>
@endsection

@section('content')
@php
    $previousMonth = $month->copy()->subMonth();
    $nextMonth = $month->copy()->addMonth();
    $contentRoute = 'admin.contents.show';
    $monthLabel = $month->copy()->locale('id')->translatedFormat('F Y');
    $eventCount = $eventsByDate->flatten()->count();
    $schedulableContents = $schedulableContents ?? collect();
    $instagramAccounts = $instagramAccounts ?? collect();
@endphp

<div class="space-y-5">
    <x-ui.page-header
        title="Jadwal tayang"
        description="Atur penjadwalan publikasi otomatis dan pantau kalender rilis konten Instagram (WITA)."
    >
        <div class="flex flex-wrap items-center gap-2">
            @if ($isAdmin ?? false)
                <button
                    type="button"
                    data-open-schedule-modal
                    class="inline-flex h-9 items-center gap-1.5 rounded-control bg-primary-700 px-3.5 text-[12px] font-semibold text-primary-foreground transition hover:bg-primary-800"
                >
                    <x-heroicon-o-plus class="size-4" aria-hidden="true" />
                    Jadwalkan konten
                </button>
            @endif
            <div class="inline-flex items-center rounded-control border border-line-200 bg-surface p-0.5">
                <a href="{{ route($routeName, ['year' => $previousMonth->year, 'month' => $previousMonth->month]) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900" aria-label="Bulan sebelumnya">
                    <x-heroicon-o-chevron-left class="h-4 w-4" aria-hidden="true" />
                </a>
                <a href="{{ route($routeName) }}" class="inline-flex h-8 items-center justify-center rounded-[6px] px-3 text-[12px] font-medium text-navy-900 transition hover:bg-canvas-100">
                    Bulan ini
                </a>
                <a href="{{ route($routeName, ['year' => $nextMonth->year, 'month' => $nextMonth->month]) }}" class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-soft-500 transition hover:bg-canvas-100 hover:text-navy-900" aria-label="Bulan berikutnya">
                    <x-heroicon-o-chevron-right class="h-4 w-4" aria-hidden="true" />
                </a>
            </div>
        </div>
    </x-ui.page-header>

    <div class="grid items-start gap-5 xl:grid-cols-12">
        <x-ui.panel class="min-w-0 xl:col-span-8" :title="$monthLabel" description="Jadwal aktif penayangan konten" flush>
            <x-slot:actions>
                <span class="rounded-control bg-canvas-200 px-2 py-1 text-[10px] font-medium text-soft-500">{{ $eventCount }} konten</span>
            </x-slot:actions>

            <div class="overflow-x-auto">
                <div class="min-w-[640px]">
                    <div class="grid grid-cols-7 border-b border-line-100 bg-canvas-100/40 text-center text-[10px] font-semibold uppercase tracking-[0.12em] text-soft-400">
                        @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $dayName)
                            <div class="py-2.5">{{ $dayName }}</div>
                        @endforeach
                    </div>

                    <div class="grid grid-cols-7 divide-x divide-y divide-line-100">
                        @foreach ($calendarDays as $day)
                            @php
                                $isCurrentMonth = $day->isSameMonth($month);
                                $isToday = $day->isToday();
                                $dayEvents = $eventsByDate->get($day->toDateString(), collect());
                            @endphp
                            <div class="min-h-[96px] p-2 {{ $isCurrentMonth ? 'bg-surface' : 'bg-canvas-50/60' }}">
                                <div class="mb-1.5 flex items-center justify-between">
                                    <span @class([
                                        'inline-flex h-5 min-w-5 items-center justify-center rounded-control text-[10px] font-semibold tabular-nums',
                                        'bg-primary-600 px-1 text-primary-foreground' => $isToday,
                                        'text-navy-900' => $isCurrentMonth && ! $isToday,
                                        'text-soft-400' => ! $isCurrentMonth,
                                    ])>
                                        {{ $day->day }}
                                    </span>
                                    @if ($dayEvents->isNotEmpty())
                                        <span class="text-[9px] text-soft-400">{{ $dayEvents->count() }}</span>
                                    @endif
                                </div>

                                <div class="space-y-1">
                                    @foreach ($dayEvents->take(3) as $content)
                                        @php
                                            [$tone, $dot] = match ($content->status) {
                                                'APPROVED' => ['bg-warning-50 text-warning-700', 'bg-warning-600'],
                                                'PUBLISHED' => ['bg-success-50 text-success-700', 'bg-success-600'],
                                                default => ['bg-canvas-100 text-soft-500', 'bg-soft-400'],
                                            };
                                        @endphp
                                        <a
                                            href="{{ route($contentRoute, $content) }}"
                                            data-cal-event="{{ $content->id }}"
                                            class="block rounded-[4px] px-1.5 py-1 transition hover:brightness-110 {{ $tone }}"
                                            title="{{ $content->title }} · {{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }} · {{ $content->status }}"
                                        >
                                            <span class="flex items-center gap-1.5">
                                                <span data-cal-dot class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dot }}"></span>
                                                <span class="truncate text-[10px] font-medium leading-tight">{{ $content->title }}</span>
                                            </span>
                                            <span class="mt-0.5 block pl-3 text-[9px] opacity-70">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }}</span>
                                        </a>
                                    @endforeach
                                    @if ($dayEvents->count() > 3)
                                        <p class="px-1 text-[9px] text-soft-400">+{{ $dayEvents->count() - 3 }} lagi</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-ui.panel>

        <x-ui.panel class="min-w-0 xl:col-span-4" title="Agenda" :description="$monthLabel" flush>
            <div class="divide-y divide-line-100">
                @forelse ($eventsByDate->flatten() as $content)
                    @php
                        $latestAgendaPub = $content->relationLoaded('publications') ? $content->publications->first() : null;
                        $agendaPubStatus = $latestAgendaPub?->status;
                    @endphp
                    <div
                        data-agenda-item="{{ $content->id }}"
                        data-content-status="{{ $content->status }}"
                        data-pub-status="{{ $agendaPubStatus ?? '' }}"
                        class="flex items-start gap-3 px-5 py-3 transition hover:bg-canvas-100/50"
                    >
                        <div class="w-10 shrink-0 text-center">
                            <p class="text-[13px] font-semibold leading-none text-navy-900 tabular-nums">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'd') }}</p>
                            <p class="mt-1 text-[9px] uppercase tracking-wide text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'M') }}</p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <a href="{{ route($contentRoute, $content) }}" class="line-clamp-2 text-[12px] font-medium leading-snug text-navy-900 hover:text-primary-700 hover:underline">{{ $content->title }}</a>
                            <p class="mt-1 text-[10px] text-soft-400">{{ \App\Services\TimezoneService::formatHumanWita($content->scheduled_at, 'H:i') }} WITA · {{ $content->contentType?->name ?? 'Materi' }}</p>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <span data-agenda-badge>
                                @if ($agendaPubStatus === 'pending')
                                    <span title="Menunggu antrean publikasi" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-warning-200 bg-warning-50 text-warning-700">
                                        <x-heroicon-o-clock class="size-3.5 animate-pulse" aria-hidden="true" />
                                        <span class="sr-only">Menunggu antrean publikasi</span>
                                    </span>
                                @elseif ($agendaPubStatus === 'processing')
                                    <span title="Sedang mempublikasikan ke Instagram" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-primary-200 bg-primary-50 text-primary-800">
                                        <x-heroicon-o-arrow-path class="size-3.5 animate-spin" aria-hidden="true" />
                                        <span class="sr-only">Sedang mempublikasikan</span>
                                    </span>
                                @elseif ($agendaPubStatus === 'failed')
                                    <span title="Gagal tayang{{ $latestAgendaPub?->last_error ? ': '.$latestAgendaPub->last_error : '' }}" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-danger-200 bg-danger-50 text-danger-700">
                                        <x-heroicon-o-exclamation-triangle class="size-3.5" aria-hidden="true" />
                                        <span class="sr-only">Gagal tayang</span>
                                    </span>
                                @else
                                    <x-status-badge :status="$content->status" :icon-only="true" />
                                @endif
                            </span>
                            @if (($isAdmin ?? false) && in_array($content->status, ['APPROVED', 'DRAFT', 'REVISION'], true))
                                <button
                                    type="button"
                                    data-agenda-reschedule
                                    data-reschedule-single
                                    data-content-id="{{ $content->id }}"
                                    data-scheduled-at="{{ \App\Services\TimezoneService::formatForDateTimeLocal($content->scheduled_at) }}"
                                    class="text-[11px] font-medium text-primary-700 hover:underline"
                                >
                                    Ubah jadwal
                                </button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="px-5 py-10 text-center">
                        <p class="text-[12px] font-medium text-navy-900">Belum ada jadwal</p>
                        <p class="mt-1 text-[11px] text-soft-500">Tidak ada konten yang dijadwalkan bulan ini.</p>
                    </div>
                @endforelse
            </div>
        </x-ui.panel>
    </div>

    @if ($isAdmin ?? false)
        {{-- Modal Scheduler: Jadwalkan 1 atau beberapa konten + Choosing Account --}}
        <dialog id="calendar-schedule-modal" class="m-auto w-full max-w-xl rounded-surface border border-line-200 p-0 shadow-xl backdrop:bg-strong/60">
            <div class="space-y-4 bg-surface p-6">
                <div class="flex items-center justify-between border-b border-line-100 pb-3">
                    <div>
                        <h3 class="text-[15px] font-semibold text-navy-900">Jadwalkan Konten (Scheduler)</h3>
                        <p class="mt-0.5 text-[12px] text-soft-500">Pilih konten, akun Instagram tujuan, serta waktu tayang WITA.</p>
                    </div>
                    <button type="button" data-schedule-modal-close class="text-lg font-bold text-soft-400 hover:text-navy-900">✕</button>
                </div>

                @if ($schedulableContents->isEmpty())
                    <div class="rounded-control border border-dashed border-line-200 p-5 text-center">
                        <p class="text-[13px] font-medium text-navy-900">Belum ada konten yang dapat dijadwalkan.</p>
                        <p class="mt-1 text-[12px] text-soft-500">Konten berstatus Disetujui, Draf, atau Revisi akan tampil di sini.</p>
                    </div>
                    <div class="flex justify-end border-t border-line-100 pt-3">
                        <button type="button" data-schedule-modal-close class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Tutup</button>
                    </div>
                @else
                    <form method="POST" action="{{ route('admin.calendar.schedule') }}" class="space-y-4">
                        @csrf

                        <div>
                            <div class="flex items-center justify-between">
                                <label class="text-[12px] font-semibold text-navy-800">Pilih konten <span class="text-danger-700">*</span></label>
                                <span data-sched-count class="text-[11px] tabular-nums text-soft-500">0 dipilih</span>
                            </div>
                            <div class="mt-1.5 max-h-44 space-y-1.5 overflow-y-auto rounded-control border border-line-200 bg-canvas-50 p-2">
                                @foreach ($schedulableContents as $item)
                                    <label class="flex cursor-pointer items-center justify-between gap-2.5 rounded-control px-2.5 py-2 transition hover:bg-surface">
                                        <span class="flex min-w-0 items-center gap-2.5">
                                            <input
                                                type="checkbox"
                                                name="content_ids[]"
                                                value="{{ $item->id }}"
                                                data-sched-content-cb
                                                data-sched-title="{{ $item->title }}"
                                                class="h-4 w-4 rounded border-line-300 accent-primary-700"
                                            />
                                            <span class="min-w-0">
                                                <span class="block truncate text-[12px] font-medium text-navy-900">{{ $item->title }}</span>
                                                <span class="block text-[10px] text-soft-500">
                                                    {{ $item->contentType?->name ?? 'Konten' }}
                                                    @if ($item->scheduled_at)
                                                        · Terjadwal {{ \App\Services\TimezoneService::formatHumanWita($item->scheduled_at, 'd M H:i') }}
                                                    @endif
                                                </span>
                                            </span>
                                        </span>
                                        <x-status-badge :status="$item->status" />
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        @if ($instagramAccounts->isNotEmpty())
                            <div class="space-y-2.5">
                                <div data-sched-mode-wrap class="hidden grid-cols-2 gap-2 rounded-control border border-line-200 bg-canvas-100 p-1">
                                    <label class="cursor-pointer">
                                        <input type="radio" name="mode" value="single" checked data-sched-mode class="peer sr-only" />
                                        <span class="flex items-center justify-center rounded-control px-3 py-1.5 text-[12px] font-medium text-soft-600 transition peer-checked:bg-surface peer-checked:text-navy-900 peer-checked:shadow-xs">
                                            1 akun untuk semua
                                        </span>
                                    </label>
                                    <label class="cursor-pointer">
                                        <input type="radio" name="mode" value="per_content" data-sched-mode class="peer sr-only" />
                                        <span class="flex items-center justify-center rounded-control px-3 py-1.5 text-[12px] font-medium text-soft-600 transition peer-checked:bg-surface peer-checked:text-navy-900 peer-checked:shadow-xs">
                                            Beda akun per konten
                                        </span>
                                    </label>
                                </div>

                                <div data-sched-single-panel>
                                    <label for="sched_ig_account" class="block text-[12px] font-semibold text-navy-800">Akun Instagram tujuan</label>
                                    <select id="sched_ig_account" name="instagram_account_id" class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-700 focus:bg-surface">
                                        @foreach ($instagramAccounts as $account)
                                            <option value="{{ $account->id }}">{{ '@'.ltrim((string) $account->username, '@') }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div data-sched-per-content-panel class="hidden space-y-1.5">
                                    <p class="text-[12px] font-semibold text-navy-800">Akun Instagram per konten</p>
                                    <div data-sched-per-content-list class="max-h-36 space-y-1.5 overflow-y-auto pr-1"></div>
                                </div>
                            </div>
                        @endif

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="cal_new_scheduled_at" class="block text-[12px] font-semibold text-navy-800">
                                    Tanggal &amp; jam tayang (WITA) <span class="text-danger-700">*</span>
                                </label>
                                <input
                                    type="datetime-local"
                                    id="cal_new_scheduled_at"
                                    name="new_scheduled_at"
                                    required
                                    class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-700 focus:bg-surface"
                                />
                            </div>
                            <div>
                                <label for="cal_reason" class="block text-[12px] font-semibold text-navy-800">
                                    Catatan jadwal <span class="font-normal text-soft-500">(opsional)</span>
                                </label>
                                <input
                                    type="text"
                                    id="cal_reason"
                                    name="reason"
                                    placeholder="Contoh: Tayang jam makan siang WITA"
                                    class="mt-1.5 block h-10 w-full rounded-control border border-line-200 bg-canvas-50 px-3 text-[13px] text-navy-900 focus:border-primary-700 focus:bg-surface"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 border-t border-line-100 pt-3">
                            <button type="button" data-schedule-modal-close class="rounded-control border border-line-200 px-4 py-2 text-xs font-medium text-navy-900 hover:bg-canvas-100">Batal</button>
                            <button type="submit" class="rounded-control bg-primary-700 px-5 py-2 text-xs font-semibold text-primary-foreground transition hover:bg-primary-800">Simpan jadwal</button>
                        </div>
                    </form>
                @endif
            </div>
        </dialog>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const modal = document.getElementById('calendar-schedule-modal');
                if (!modal) return;

                const checkboxes = Array.from(modal.querySelectorAll('[data-sched-content-cb]'));
                const countLabel = modal.querySelector('[data-sched-count]');
                const modeWrap = modal.querySelector('[data-sched-mode-wrap]');
                const modeRadios = Array.from(modal.querySelectorAll('[data-sched-mode]'));
                const singlePanel = modal.querySelector('[data-sched-single-panel]');
                const perPanel = modal.querySelector('[data-sched-per-content-panel]');
                const perList = modal.querySelector('[data-sched-per-content-list]');
                const dtInput = modal.querySelector('#cal_new_scheduled_at');
                const accounts = @json($instagramAccounts->map(fn ($a) => ['id' => $a->id, 'username' => '@'.ltrim((string) $a->username, '@')])->values());

                const syncSchedUi = () => {
                    const checked = checkboxes.filter((cb) => cb.checked);
                    if (countLabel) countLabel.textContent = `${checked.length} dipilih`;

                    const multi = checked.length > 1;
                    if (modeWrap) {
                        modeWrap.classList.toggle('hidden', !multi);
                        modeWrap.classList.toggle('grid', multi);
                    }
                    if (!multi) {
                        const s = modeRadios.find((r) => r.value === 'single');
                        if (s) s.checked = true;
                    }

                    const mode = modeRadios.find((r) => r.checked)?.value || 'single';
                    singlePanel?.classList.toggle('hidden', mode !== 'single');
                    perPanel?.classList.toggle('hidden', mode !== 'per_content');

                    if (perList) {
                        perList.innerHTML = '';
                        checked.forEach((cb) => {
                            const row = document.createElement('div');
                            row.className = 'flex items-center justify-between gap-2 rounded-control border border-line-200 bg-canvas-50 px-2.5 py-1.5';
                            const title = document.createElement('span');
                            title.className = 'min-w-0 flex-1 truncate text-[12px] text-navy-900';
                            title.textContent = cb.dataset.schedTitle || 'Konten';
                            const sel = document.createElement('select');
                            sel.name = `account_map[${cb.value}]`;
                            sel.className = 'h-8 w-40 shrink-0 rounded-control border border-line-200 bg-surface px-2 text-[12px] text-navy-900';
                            accounts.forEach((acc) => {
                                const opt = document.createElement('option');
                                opt.value = String(acc.id);
                                opt.textContent = acc.username;
                                sel.appendChild(opt);
                            });
                            row.appendChild(title);
                            row.appendChild(sel);
                            perList.appendChild(row);
                        });
                    }
                };

                checkboxes.forEach((cb) => cb.addEventListener('change', syncSchedUi));
                modeRadios.forEach((r) => r.addEventListener('change', syncSchedUi));

                document.querySelectorAll('[data-open-schedule-modal]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        checkboxes.forEach((cb) => { cb.checked = false; });
                        if (dtInput) dtInput.value = '';
                        syncSchedUi();
                        modal.showModal();
                    });
                });

                document.querySelectorAll('[data-reschedule-single]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const targetId = btn.dataset.contentId;
                        checkboxes.forEach((cb) => { cb.checked = cb.value === targetId; });
                        if (dtInput && btn.dataset.scheduledAt) dtInput.value = btn.dataset.scheduledAt;
                        syncSchedUi();
                        modal.showModal();
                    });
                });

                modal.querySelectorAll('[data-schedule-modal-close]').forEach((btn) => {
                    btn.addEventListener('click', () => modal.close());
                });

                // Auto-refresh adaptif status jadwal & publikasi di halaman Jadwal
                const calendarStatusUrl = @json(route('admin.calendar.status', ['year' => $month->year, 'month' => $month->month]));
                const agendaItems = Array.from(document.querySelectorAll('[data-agenda-item]'));

                const renderAgendaBadge = (info) => {
                    if (info.pub_status === 'pending') {
                        return '<span title="Menunggu antrean publikasi" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-warning-200 bg-warning-50 text-warning-700"><svg class="size-3.5 animate-pulse" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><span class="sr-only">Menunggu antrean publikasi</span></span>';
                    }
                    if (info.pub_status === 'processing') {
                        return '<span title="Sedang mempublikasikan ke Instagram" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-primary-200 bg-primary-50 text-primary-800"><svg class="size-3.5 animate-spin" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" /></svg><span class="sr-only">Sedang mempublikasikan</span></span>';
                    }
                    if (info.pub_status === 'failed') {
                        const errAttr = (info.last_error || 'Publikasi gagal').replace(/"/g, '&quot;');
                        return `<span title="Gagal tayang: ${errAttr}" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-danger-200 bg-danger-50 text-danger-700"><svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg><span class="sr-only">Gagal tayang</span></span>`;
                    }
                    if (info.pub_status === 'published' || info.content_status === 'PUBLISHED') {
                        return '<span title="Terbit" class="inline-flex h-6 w-6 items-center justify-center rounded-control border border-success-200 bg-success-100 text-success-700"><svg class="size-3.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.603 3.799A4.49 4.49 0 0 1 12 2.25c1.357 0 2.573.6 3.397 1.549a4.49 4.49 0 0 1 3.498 1.307 4.491 4.491 0 0 1 1.307 3.497A4.49 4.49 0 0 1 21.75 12a4.49 4.49 0 0 1-1.549 3.397 4.491 4.491 0 0 1-1.307 3.497 4.491 4.491 0 0 1-3.497 1.307A4.49 4.49 0 0 1 12 21.75a4.49 4.49 0 0 1-3.397-1.549 4.49 4.49 0 0 1-3.498-1.306 4.491 4.491 0 0 1-1.307-3.498A4.49 4.49 0 0 1 2.25 12c0-1.357.6-2.573 1.549-3.397a4.49 4.49 0 0 1 1.307-3.497 4.49 4.49 0 0 1 3.497-1.307Zm7.007 6.387a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" /></svg><span class="sr-only">Status: Terbit</span></span>';
                    }
                    return null;
                };

                let calPollTimeout = null;
                const scheduleCalPoll = (fast) => {
                    if (calPollTimeout) window.clearTimeout(calPollTimeout);
                    calPollTimeout = window.setTimeout(pollCalendarStatus, fast ? 5000 : 15000);
                };

                const pollCalendarStatus = async () => {
                    if (!agendaItems.length || !calendarStatusUrl) return;
                    if (document.hidden) {
                        scheduleCalPoll(false);
                        return;
                    }
                    try {
                        const res = await fetch(calendarStatusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (!res.ok) {
                            scheduleCalPoll(false);
                            return;
                        }
                        const data = await res.json();
                        Object.entries(data.items || {}).forEach(([id, info]) => {
                            const row = document.querySelector(`[data-agenda-item="${id}"]`);
                            if (!row) return;
                            const prevPub = row.dataset.pubStatus || '';
                            const prevStatus = row.dataset.contentStatus || '';
                            row.dataset.pubStatus = info.pub_status || '';
                            row.dataset.contentStatus = info.content_status || prevStatus;

                            const badgeSlot = row.querySelector('[data-agenda-badge]');
                            const html = renderAgendaBadge(info);
                            if (badgeSlot && html) badgeSlot.innerHTML = html;

                            if (info.content_status === 'PUBLISHED' || info.pub_status === 'published') {
                                row.querySelector('[data-agenda-reschedule]')?.classList.add('hidden');
                                document.querySelectorAll(`[data-cal-event="${id}"]`).forEach((pill) => {
                                    pill.classList.remove('bg-warning-50', 'text-warning-700', 'bg-canvas-100', 'text-soft-500');
                                    pill.classList.add('bg-success-50', 'text-success-700');
                                    const dot = pill.querySelector('[data-cal-dot]');
                                    if (dot) {
                                        dot.classList.remove('bg-warning-600', 'bg-soft-400');
                                        dot.classList.add('bg-success-600');
                                    }
                                });
                            }

                            if (prevPub !== info.pub_status) {
                                if (info.pub_status === 'published' && prevStatus !== 'PUBLISHED') {
                                    window.simkontenToast?.show({
                                        key: `cal-pub-done-${id}`,
                                        tone: 'success',
                                        title: 'Jadwal tayang berhasil',
                                        message: `"${info.title}" telah terbit otomatis ke Instagram.`,
                                        duration: 6000,
                                    });
                                } else if (info.pub_status === 'failed' && prevPub !== 'failed') {
                                    window.simkontenToast?.show({
                                        key: `cal-pub-fail-${id}`,
                                        tone: 'danger',
                                        title: 'Jadwal tayang gagal',
                                        message: info.last_error || `"${info.title}" gagal tayang otomatis.`,
                                        duration: 8000,
                                    });
                                }
                            }
                        });

                        scheduleCalPoll(Boolean(data.has_active_job));
                    } catch (_) {
                        scheduleCalPoll(false);
                    }
                };

                if (agendaItems.length > 0 && calendarStatusUrl) {
                    const hasInitialActive = agendaItems.some((el) => ['pending', 'processing'].includes(el.dataset.pubStatus || ''));
                    scheduleCalPoll(hasInitialActive);
                    document.addEventListener('visibilitychange', () => {
                        if (!document.hidden) pollCalendarStatus();
                    });
                }
            });
        </script>
    @endif
</div>
@endsection
