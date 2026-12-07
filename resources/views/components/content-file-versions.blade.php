@props(['content', 'files', 'latestFile' => null, 'canUpload' => false, 'isAdmin' => false])

@php
    $routePrefix = $isAdmin ? 'admin' : 'user';
    $mediaGuard = app(\App\Services\ContentMediaCompatibility::class);
    $contentTypeSlug = $content->contentType?->slug;
    $mediaKinds = $mediaGuard->allowedKinds($contentTypeSlug);
    $mediaAccept = $mediaGuard->acceptAttribute($contentTypeSlug);
    $mediaHint = $mediaGuard->hint($contentTypeSlug);
@endphp

<div class="mx-auto max-w-5xl space-y-6">
    @if (session('success')) <x-ui.alert tone="success">{{ session('success') }}</x-ui.alert> @endif
    @if (session('error')) <x-ui.alert tone="danger">{{ session('error') }}</x-ui.alert> @endif

    <section class="border-b border-structural-200 pb-6"><div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end"><div><p class="text-sm text-structural-500">{{ $content->contentType?->name ?? 'Konten' }}</p><h2 class="mt-1 text-2xl font-medium tracking-tight text-structural-950">Materi dan versi file</h2><p class="mt-2 text-sm text-structural-600">{{ $content->title }} · {{ $files->count() }} versi tersimpan</p></div><a href="{{ route($routePrefix . '.contents.show', $content) }}"><x-ui.button variant="ghost">Kembali ke detail</x-ui.button></a></div></section>

    @if ($latestFile)
        <x-ui.card class="border-primary-200 bg-primary-50/40"><div class="flex flex-col justify-between gap-5 sm:flex-row sm:items-center"><div class="min-w-0"><x-ui.badge variant="primary">Versi terbaru · v{{ $latestFile->version }}</x-ui.badge><h3 class="mt-3 truncate text-lg font-medium text-structural-950">{{ $latestFile->file_name }}</h3><div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-structural-600"><span>{{ $latestFile->uploader?->name ?? '-' }}</span><span>{{ \App\Services\TimezoneService::formatHumanWita($latestFile->uploaded_at) ?? '-' }}</span><span>{{ $latestFile->file_size ? number_format($latestFile->file_size / 1024, 1) . ' KB' : '-' }}</span></div></div><a href="{{ route($routePrefix . '.contents.files.download', [$content, $latestFile]) }}"><x-ui.button variant="primary">Unduh versi terbaru</x-ui.button></a></div></x-ui.card>
    @else
        <x-ui.empty-state title="Belum ada file materi" description="Unggah materi pertama untuk membuat versi 1." />
    @endif

    @if ($canUpload)
        <x-ui.card><p class="text-xs font-medium uppercase tracking-wider text-structural-500">Tambahkan versi</p><h3 class="mt-1 text-lg font-medium text-structural-950">{{ $files->isEmpty() ? 'Unggah materi pertama' : 'Unggah versi revisi baru' }}</h3><p class="mt-1 text-sm text-structural-600">File baru selalu disimpan sebagai versi berikutnya; versi lama tidak ditimpa.</p><form method="POST" action="{{ route($routePrefix . '.contents.files.store', $content) }}" enctype="multipart/form-data" class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-end">@csrf<div class="min-w-0 flex-1"><x-ui.label for="file">Pilih File Materi Konten <span class="text-danger-600">*</span></x-ui.label><input id="file" name="file" type="file" required @if ($mediaAccept) accept="{{ $mediaAccept }}" data-media-guard data-media-allowed="{{ implode(',', $mediaKinds) }}" @endif class="mt-1 block w-full rounded-[var(--radius-control)] border border-structural-300 bg-surface p-1.5 text-sm text-structural-700 file:mr-3 file:rounded-md file:border-0 file:bg-strong-hover file:px-3 file:py-2 file:text-xs file:font-medium file:text-white hover:file:bg-strong" />@error('file')<x-ui.helper variant="error">{{ $message }}</x-ui.helper>@enderror
            @if ($mediaKinds)
                <x-ui.helper variant="error" class="hidden" data-media-error aria-live="polite"></x-ui.helper>
            @endif
            <p class="mt-2 text-xs text-structural-500">{{ $mediaHint ?? 'JPG, PNG, WEBP, GIF, PDF, DOCX, XLSX, PPTX, TXT, ZIP, MP4, MOV, atau MP3.' }} Maksimum 25 MB.</p></div><x-ui.button type="submit">{{ $files->isEmpty() ? 'Unggah file' : 'Unggah versi revisi' }}</x-ui.button></form></x-ui.card>
    @else
        <x-ui.alert tone="warning">Anda dapat melihat dan mengunduh versi yang tersedia. Pengunggahan versi baru mengikuti peran dan status konten yang diizinkan.</x-ui.alert>
    @endif

    <details class="group rounded-[var(--radius-surface)] border border-structural-200 bg-surface p-5" open>
        <summary class="flex cursor-pointer list-none items-center justify-between gap-3"><div><p class="text-xs font-medium uppercase tracking-wider text-structural-500">Version history</p><h3 class="mt-1 text-lg font-medium text-structural-950">Riwayat semua versi · {{ $files->count() }}</h3></div><span class="text-sm font-medium text-primary-700 group-open:hidden">Tampilkan</span><span class="hidden text-sm font-medium text-primary-700 group-open:inline">Sembunyikan</span></summary>
        <div class="mt-5 overflow-x-auto border-t border-structural-100 pt-4">
            <x-ui.table>
                <x-slot:head><tr><th>Versi</th><th>Nama file</th><th>Pengunggah</th><th>Waktu unggah</th><th class="text-right">Aksi</th></tr></x-slot:head>
                @forelse ($files as $file)
                    <tr class="hover:bg-canvas-50">
                        <td><x-ui.badge :variant="$loop->first ? 'primary' : 'neutral'">v{{ $file->version }}{{ $loop->first ? ' · Terbaru' : '' }}</x-ui.badge></td>
                        <td><p class="max-w-56 truncate font-medium text-structural-900" title="{{ $file->file_name }}">{{ $file->file_name }}</p><p class="mt-1 text-xs text-structural-500">{{ $file->file_type ?: '-' }} · {{ $file->file_size ? number_format($file->file_size / 1024, 1) . ' KB' : '-' }}</p></td>
                        <td><p class="text-sm text-structural-800">{{ $file->uploader?->name ?? '-' }}</p></td>
                        <td class="whitespace-nowrap text-sm text-structural-600">{{ \App\Services\TimezoneService::formatHumanWita($file->uploaded_at) ?? '-' }}</td>
                        <td class="text-right">
                            <div class="flex items-center justify-end gap-3">
                                <a href="{{ route($routePrefix . '.contents.files.download', [$content, $file]) }}" class="text-sm font-medium text-primary-700 hover:text-primary-800">Unduh</a>
                                @can('deleteFile', $content)
                                    <form method="POST" action="{{ route($routePrefix . '.contents.files.destroy', [$content, $file]) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus file materi versi {{ $file->version }} ini? File yang dihapus tidak dapat dipulihkan.');" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-sm font-medium text-danger-600 hover:text-danger-800">Hapus</button>
                                    </form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty-state title="Belum ada versi" description="Riwayat file akan muncul setelah materi diunggah." /></td></tr>
                @endforelse
            </x-ui.table>
        </div>
    </details>
</div>
