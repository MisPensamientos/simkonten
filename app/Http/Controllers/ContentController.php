<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContentRequest;
use App\Http\Requests\UpdateContentRequest;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\ContentMediaCompatibility;
use App\Services\NotificationService;
use App\Services\Publishing\InstagramPublishGuard;
use App\Services\TimezoneService;
use App\Services\VideoCropService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentController extends Controller
{
    /**
     * Menampilkan daftar konten dengan pencarian, filter, dan paginasi (shared admin workspace).
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Content::class);

        $query = Content::with([
            'contentType',
            'creator',
            'latestFile',
            'files' => fn ($q) => $q->orderByDesc('version'),
            'publications' => fn ($q) => $q->with('instagramAccount')->orderByDesc('id'),
        ])
            ->withCount('files')
            ->when($request->user()->isUser(), fn ($q) => $q->where('created_by', $request->user()->id));

        // Pencarian berdasarkan judul atau deskripsi
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Filter jenis konten
        if ($request->filled('content_type_id')) {
            $query->where('content_type_id', $request->input('content_type_id'));
        }

        // Filter status (DRAFT, IN_PROGRESS, PUBLISHED)
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // Filter pembuat konten (creator)
        if ($request->filled('created_by')) {
            $query->where('created_by', $request->input('created_by'));
        }

        $contents = $query->latest('id')->paginate(12)->withQueryString();

        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        $allStatuses = [
            Content::STATUS_DRAFT => 'Draf',
            Content::STATUS_SUBMITTED => 'Menunggu tinjauan',
            Content::STATUS_REVISION => 'Perlu revisi',
            Content::STATUS_APPROVED => 'Disetujui',
            Content::STATUS_PUBLISHED => 'Terbit',
        ];

        $statsQuery = Content::query()
            ->when($request->user()->isUser(), fn ($q) => $q->where('created_by', $request->user()->id));

        $stats = [
            'total' => (clone $statsQuery)->count(),
            'draft' => (clone $statsQuery)->where('status', Content::STATUS_DRAFT)->count(),
            'submitted' => (clone $statsQuery)->where('status', Content::STATUS_SUBMITTED)->count(),
            'revision' => (clone $statsQuery)->where('status', Content::STATUS_REVISION)->count(),
            'approved' => (clone $statsQuery)->where('status', Content::STATUS_APPROVED)->count(),
            'published' => (clone $statsQuery)->where('status', Content::STATUS_PUBLISHED)->count(),
            'overdue' => (clone $statsQuery)->overdue()->count(),
        ];

        $instagramAccounts = $request->user()->isAdmin()
            ? InstagramAccount::query()
                ->where('status', InstagramAccount::STATUS_CONNECTED)
                ->whereNull('superseded_at')
                ->orderBy('username')
                ->get()
            : collect();

        return view('admin.contents.index', compact('contents', 'contentTypes', 'allStatuses', 'stats', 'instagramAccounts'));
    }

    /**
     * Menampilkan form pembuatan konten baru.
     */
    public function create(Request $request)
    {
        Gate::authorize('create', Content::class);

        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        return view('admin.contents.create', compact('contentTypes'));
    }

    /**
     * Menyimpan konten baru ke database (status awal DRAFT, created_by auth admin).
     */
    public function store(StoreContentRequest $request)
    {
        Gate::authorize('create', Content::class);

        $contentType = ContentType::findOrFail($request->validated('content_type_id'));
        $aspectRatio = $request->validated('aspect_ratio')
            ?: Content::defaultAspectRatioForType($contentType->slug);

        $uploadedFiles = array_values(array_filter(
            $request->file('media', []),
            fn ($item): bool => $item instanceof UploadedFile,
        ));

        $submitImmediately = $request->input('submit_action') === 'submit' && $uploadedFiles !== [];

        $storedPaths = [];
        $disk = Storage::disk('local');

        try {
            $content = DB::transaction(function () use ($request, $contentType, $aspectRatio, $uploadedFiles, $disk, &$storedPaths, $submitImmediately) {
                $content = Content::create([
                    'content_type_id' => $request->validated('content_type_id'),
                    'aspect_ratio' => $aspectRatio,
                    'created_by' => $request->user()->id,
                    'title' => $request->validated('title'),
                    'description' => $request->validated('description'),
                    'caption' => $request->validated('caption'),
                    'hashtags' => Content::normalizeHashtags($request->validated('hashtags')),
                    'status' => $submitImmediately ? Content::STATUS_SUBMITTED : Content::STATUS_DRAFT,
                    'submitted_at' => $submitImmediately ? now() : null,
                    'scheduled_at' => $request->user()->isAdmin()
                        ? TimezoneService::toUtcFromWita($request->validated('scheduled_at'))
                        : null,
                ]);

                $videoCropsRaw = json_decode((string) $request->input('video_crops', '{}'), true);
                $videoCrops = is_array($videoCropsRaw) ? $videoCropsRaw : [];
                $videoCropService = app(VideoCropService::class);
                $mediaCompatibility = app(ContentMediaCompatibility::class);
                $contentTypeSlug = $contentType?->slug;
                $durationBounds = $mediaCompatibility->videoDurationBounds($contentTypeSlug);

                foreach ($uploadedFiles as $index => $uploadedFile) {
                    $extension = $uploadedFile->getClientOriginalExtension();
                    $hashName = Str::random(40).($extension ? '.'.$extension : '');
                    $storedPath = $disk->putFileAs('content_files/'.$content->id, $uploadedFile, $hashName);
                    $storedPaths[] = $storedPath;

                    $mimeType = $uploadedFile->getMimeType() ?: 'application/octet-stream';
                    $isVideo = str_starts_with(strtolower($mimeType), 'video/')
                        || in_array(strtolower($extension), ['mp4', 'mov', 'avi'], true);
                    $coverPath = null;
                    $videoJobPayload = null;

                    if ($isVideo) {
                        $cropOpts = is_array($videoCrops[$index] ?? null) ? $videoCrops[$index] : [];

                        $probedDuration = $videoCropService->probeDuration($storedPath);
                        if ($probedDuration !== null) {
                            $trimStart = isset($cropOpts['trimStart']) && is_numeric($cropOpts['trimStart'])
                                ? max(0.0, (float) $cropOpts['trimStart'])
                                : 0.0;
                            $trimEnd = isset($cropOpts['trimEnd']) && is_numeric($cropOpts['trimEnd']) && (float) $cropOpts['trimEnd'] > $trimStart
                                ? min($probedDuration, (float) $cropOpts['trimEnd'])
                                : $probedDuration;
                            $effectiveDuration = min($durationBounds['max'], max(0.0, $trimEnd - $trimStart));

                            $durationError = $mediaCompatibility->validateVideoDuration($contentTypeSlug, $effectiveDuration);
                            if ($durationError !== null) {
                                throw ValidationException::withMessages([
                                    'media' => $durationError,
                                ]);
                            }
                        }

                        $customCover = $request->file("video_covers.{$index}");
                        $extractCover = true;
                        $coverTime = isset($cropOpts['coverTime']) && is_numeric($cropOpts['coverTime'])
                            ? max(0.0, (float) $cropOpts['coverTime'])
                            : 0.0;

                        if ($customCover instanceof UploadedFile && $customCover->isValid()) {
                            $coverExt = $customCover->getClientOriginalExtension() ?: 'jpg';
                            $coverPath = $disk->putFileAs(
                                'content_files/'.$content->id,
                                $customCover,
                                'cover-'.Str::random(32).'.'.$coverExt,
                            );
                            $storedPaths[] = $coverPath;
                            $extractCover = false;
                        }

                        $videoJobPayload = [
                            'cropOpts' => $cropOpts,
                            'maxDuration' => $durationBounds['max'],
                            'extractCover' => $extractCover,
                            'coverTime' => $coverTime,
                        ];
                    }

                    $createdFile = ContentFile::create([
                        'content_id' => $content->id,
                        'uploaded_by' => $request->user()->id,
                        'file_name' => $uploadedFile->getClientOriginalName(),
                        'file_path' => $storedPath,
                        'cover_path' => $coverPath,
                        'file_type' => $mimeType,
                        'file_size' => $disk->exists($storedPath) ? $disk->size($storedPath) : $uploadedFile->getSize(),
                        'version' => $index + 1,
                        'uploaded_at' => now(),
                    ]);

                    if ($videoJobPayload !== null) {
                        ProcessUploadedVideoJob::dispatch(
                            contentFileId: $createdFile->id,
                            aspectRatio: $aspectRatio,
                            cropOptions: $videoJobPayload['cropOpts'],
                            maxDuration: $videoJobPayload['maxDuration'],
                            extractCover: $videoJobPayload['extractCover'],
                            coverTime: $videoJobPayload['coverTime'],
                        )->afterCommit();
                    }
                }

                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'activity' => 'CREATE_CONTENT',
                    'description' => "Membuat konten baru: {$content->title}",
                    'created_at' => now(),
                ]);

                if ($submitImmediately) {
                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'activity' => 'SUBMIT_CONTENT',
                        'description' => "Mengirim konten untuk ditinjau: {$content->title}",
                        'created_at' => now(),
                    ]);

                    $notifications = app(NotificationService::class);
                    User::query()
                        ->where('role', User::ROLE_ADMIN)
                        ->where('is_active', true)
                        ->each(fn (User $admin) => $notifications->send(
                            $admin,
                            'Konten menunggu tinjauan',
                            "{$request->user()->name} mengirim {$content->title} untuk ditinjau.",
                            'content_submitted',
                            $content->id,
                        ));
                }

                return $content;
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                if ($path && $disk->exists($path)) {
                    $disk->delete($path);
                }
            }

            throw $e;
        }

        $message = $submitImmediately
            ? "Konten '{$content->title}' berhasil dibuat dan dikirim untuk ditinjau admin."
            : "Konten '{$content->title}' berhasil dibuat dengan status awal DRAFT.";

        return redirect()
            ->route('admin.contents.index')
            ->with('success', $message);
    }

    /**
     * Menampilkan detail informasi konten.
     */
    public function show(Request $request, Content $content)
    {
        Gate::authorize('view', $content);

        $content->load([
            'contentType',
            'creator',
            'files.uploader',
            'schedules.creator',
            'publications.platform',
            'publications.instagramAccount',
            'publications.metrics',
            'publications.latestMetric',
        ]);

        $availablePlatforms = Platform::instagramOnly()
            ->orderBy('name')
            ->get();

        $instagramAccounts = InstagramAccount::query()
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->whereNull('superseded_at')
            ->orderBy('username')
            ->get();

        return view('admin.contents.show', compact('content', 'availablePlatforms', 'instagramAccounts'));
    }

    /**
     * Menampilkan form edit konten.
     */
    public function edit(Request $request, Content $content)
    {
        Gate::authorize('update', $content);

        $contentTypes = ContentType::canonical()->orderBy('name')->get();

        // Status PUBLISHED tidak boleh diturunkan kembali.
        // Role user tidak boleh memilih status APPROVED.
        if ($content->status === Content::STATUS_PUBLISHED) {
            $statuses = [Content::STATUS_PUBLISHED => 'Terbit'];
        } elseif ($request->user()->isUser()) {
            $statuses = [
                Content::STATUS_DRAFT => 'Draf',
                Content::STATUS_REVISION => 'Perlu revisi',
            ];
        } else {
            $statuses = [
                Content::STATUS_DRAFT => 'Draf',
                Content::STATUS_REVISION => 'Perlu revisi',
                Content::STATUS_APPROVED => 'Disetujui',
            ];
        }

        return view('admin.contents.edit', compact('content', 'contentTypes', 'statuses'));
    }

    /**
     * Memperbarui informasi konten di database.
     */
    public function update(UpdateContentRequest $request, Content $content)
    {
        Gate::authorize('update', $content);

        $uploadedFiles = array_values(array_filter(
            $request->file('media', []),
            fn ($item): bool => $item instanceof UploadedFile,
        ));

        $submitAfterUpdate = $request->user()->isUser()
            && $request->input('submit_action') === 'submit'
            && $content->isEditable()
            && ($uploadedFiles !== [] || $content->files()->exists());

        $disk = Storage::disk('local');
        $storedPaths = [];
        $oldPathsToDelete = [];

        try {
            DB::transaction(function () use ($request, $content, $submitAfterUpdate, $uploadedFiles, $disk, &$storedPaths, &$oldPathsToDelete) {
                $targetType = ContentType::findOrFail($request->validated('content_type_id'));
                $aspectRatio = $request->validated('aspect_ratio')
                    ?: $content->aspect_ratio
                    ?: Content::defaultAspectRatioForType($targetType->slug);

                if (! in_array($aspectRatio, Content::allowedAspectRatiosForType($targetType->slug), true)) {
                    $aspectRatio = Content::defaultAspectRatioForType($targetType->slug);
                }

                $attributes = [
                    'content_type_id' => $request->validated('content_type_id'),
                    'aspect_ratio' => $aspectRatio,
                    'title' => $request->validated('title'),
                    'caption' => $request->validated('caption'),
                    'hashtags' => Content::normalizeHashtags($request->validated('hashtags')),
                    'status' => $submitAfterUpdate ? Content::STATUS_SUBMITTED : $request->validated('status'),
                ];

                if ($request->has('description')) {
                    $attributes['description'] = $request->validated('description');
                }

                if ($submitAfterUpdate) {
                    $attributes['submitted_at'] = now();
                    $attributes['reviewed_by'] = null;
                    $attributes['reviewed_at'] = null;
                    $attributes['review_note'] = null;
                    $attributes['approved_at'] = null;
                }

                if ($request->user()->isAdmin()) {
                    $attributes['scheduled_at'] = TimezoneService::toUtcFromWita($request->validated('scheduled_at'));
                }

                $content->update($attributes);

                if ($uploadedFiles !== []) {
                    $existingFiles = $content->files()->get();
                    foreach ($existingFiles as $existingFile) {
                        if (! $existingFile->isExternalUrl() && ! empty($existingFile->file_path)) {
                            $oldPathsToDelete[] = $existingFile->file_path;
                        }
                        if (! empty($existingFile->cover_path)) {
                            $oldPathsToDelete[] = $existingFile->cover_path;
                        }
                    }
                    $content->files()->delete();

                    $videoCropsRaw = json_decode((string) $request->input('video_crops', '{}'), true);
                    $videoCrops = is_array($videoCropsRaw) ? $videoCropsRaw : [];
                    $videoCropService = app(VideoCropService::class);
                    $mediaCompatibility = app(ContentMediaCompatibility::class);
                    $contentTypeSlug = $targetType->slug;
                    $durationBounds = $mediaCompatibility->videoDurationBounds($contentTypeSlug);

                    foreach ($uploadedFiles as $index => $uploadedFile) {
                        $extension = $uploadedFile->getClientOriginalExtension();
                        $hashName = Str::random(40).($extension ? '.'.$extension : '');
                        $storedPath = $disk->putFileAs('content_files/'.$content->id, $uploadedFile, $hashName);
                        $storedPaths[] = $storedPath;

                        $mimeType = $uploadedFile->getMimeType() ?: 'application/octet-stream';
                        $isVideo = str_starts_with(strtolower($mimeType), 'video/')
                            || in_array(strtolower($extension), ['mp4', 'mov', 'avi'], true);
                        $coverPath = null;
                        $videoJobPayload = null;

                        if ($isVideo) {
                            $cropOpts = is_array($videoCrops[$index] ?? null) ? $videoCrops[$index] : [];

                            $probedDuration = $videoCropService->probeDuration($storedPath);
                            if ($probedDuration !== null) {
                                $trimStart = isset($cropOpts['trimStart']) && is_numeric($cropOpts['trimStart'])
                                    ? max(0.0, (float) $cropOpts['trimStart'])
                                    : 0.0;
                                $trimEnd = isset($cropOpts['trimEnd']) && is_numeric($cropOpts['trimEnd']) && (float) $cropOpts['trimEnd'] > $trimStart
                                    ? min($probedDuration, (float) $cropOpts['trimEnd'])
                                    : $probedDuration;
                                $effectiveDuration = min($durationBounds['max'], max(0.0, $trimEnd - $trimStart));

                                $durationError = $mediaCompatibility->validateVideoDuration($contentTypeSlug, $effectiveDuration);
                                if ($durationError !== null) {
                                    throw ValidationException::withMessages([
                                        'media' => $durationError,
                                    ]);
                                }
                            }

                            $customCover = $request->file("video_covers.{$index}");
                            $extractCover = true;
                            $coverTime = isset($cropOpts['coverTime']) && is_numeric($cropOpts['coverTime'])
                                ? max(0.0, (float) $cropOpts['coverTime'])
                                : 0.0;

                            if ($customCover instanceof UploadedFile && $customCover->isValid()) {
                                $coverExt = $customCover->getClientOriginalExtension() ?: 'jpg';
                                $coverPath = $disk->putFileAs(
                                    'content_files/'.$content->id,
                                    $customCover,
                                    'cover-'.Str::random(32).'.'.$coverExt,
                                );
                                $storedPaths[] = $coverPath;
                                $extractCover = false;
                            }

                            $videoJobPayload = [
                                'cropOpts' => $cropOpts,
                                'maxDuration' => $durationBounds['max'],
                                'extractCover' => $extractCover,
                                'coverTime' => $coverTime,
                            ];
                        }

                        $createdFile = ContentFile::create([
                            'content_id' => $content->id,
                            'uploaded_by' => $request->user()->id,
                            'file_name' => $uploadedFile->getClientOriginalName(),
                            'file_path' => $storedPath,
                            'cover_path' => $coverPath,
                            'file_type' => $mimeType,
                            'file_size' => $disk->exists($storedPath) ? $disk->size($storedPath) : $uploadedFile->getSize(),
                            'version' => $index + 1,
                            'uploaded_at' => now(),
                        ]);

                        if ($videoJobPayload !== null) {
                            ProcessUploadedVideoJob::dispatch(
                                contentFileId: $createdFile->id,
                                aspectRatio: $aspectRatio,
                                cropOptions: $videoJobPayload['cropOpts'],
                                maxDuration: $videoJobPayload['maxDuration'],
                                extractCover: $videoJobPayload['extractCover'],
                                coverTime: $videoJobPayload['coverTime'],
                            )->afterCommit();
                        }
                    }
                }

                // TASK-28.1: Pastikan Publication draft ada jika konten IN_PROGRESS dan memiliki jadwal
                if ($content->status === Content::STATUS_APPROVED && $content->scheduled_at) {
                    $contentTypeSlug = strtolower((string) ($content->contentType?->slug ?? ''));
                    if (in_array($contentTypeSlug, InstagramPublishGuard::SUPPORTED_CONTENT_TYPES, true)) {
                        $instagram = Platform::query()->where('slug', 'instagram')->first();
                        if ($instagram) {
                            Publication::firstOrCreate(
                                [
                                    'content_id' => $content->id,
                                    'platform_id' => $instagram->id,
                                ],
                                [
                                    'status' => Publication::STATUS_DRAFT,
                                ]
                            );
                        }
                    }
                }

                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'activity' => 'UPDATE_CONTENT',
                    'description' => "Memperbarui konten: {$content->title}",
                    'created_at' => now(),
                ]);

                if ($submitAfterUpdate) {
                    ActivityLog::create([
                        'user_id' => $request->user()->id,
                        'activity' => 'SUBMIT_CONTENT',
                        'description' => "Mengirim konten untuk ditinjau: {$content->title}",
                        'created_at' => now(),
                    ]);

                    $notifications = app(NotificationService::class);
                    User::query()
                        ->where('role', User::ROLE_ADMIN)
                        ->where('is_active', true)
                        ->each(fn (User $admin) => $notifications->send(
                            $admin,
                            'Konten menunggu tinjauan',
                            "{$request->user()->name} mengirim {$content->title} untuk ditinjau.",
                            'content_submitted',
                            $content->id,
                        ));
                }
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                if ($path && $disk->exists($path)) {
                    $disk->delete($path);
                }
            }

            throw $e;
        }

        foreach ($oldPathsToDelete as $oldPath) {
            if ($oldPath && $disk->exists($oldPath)) {
                $disk->delete($oldPath);
            }
        }

        $message = $submitAfterUpdate
            ? "Konten '{$content->title}' diperbarui dan dikirim untuk ditinjau admin."
            : "Data konten '{$content->title}' berhasil diperbarui.";

        return redirect()
            ->route('admin.contents.index')
            ->with('success', $message);
    }

    /**
     * Menghapus satu konten beserta berkas lokal terkait.
     */
    public function destroy(Request $request, Content $content)
    {
        Gate::authorize('delete', $content);

        $title = $content->title;

        DB::transaction(function () use ($request, $content, $title): void {
            $this->deleteContentWithMedia($content);

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'DELETE_CONTENT',
                'description' => "Menghapus konten: {$title}",
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.contents.index')
            ->with('success', "Konten '{$title}' berhasil dihapus.");
    }

    /**
     * Menghapus beberapa konten sekaligus (bulk delete) sesuai izin pengguna.
     */
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'content_ids' => ['required', 'array', 'min:1'],
            'content_ids.*' => ['integer', 'exists:contents,id'],
        ], [
            'content_ids.required' => 'Pilih minimal satu konten untuk dihapus.',
            'content_ids.min' => 'Pilih minimal satu konten untuk dihapus.',
        ]);

        $contents = Content::query()
            ->with('files')
            ->whereIn('id', $validated['content_ids'])
            ->get();

        foreach ($contents as $content) {
            Gate::authorize('delete', $content);
        }

        $deletedCount = $contents->count();
        $titles = $contents->pluck('title')->take(3)->implode(', ');

        DB::transaction(function () use ($request, $contents, $deletedCount, $titles): void {
            foreach ($contents as $content) {
                $this->deleteContentWithMedia($content);
            }

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'DELETE_CONTENT',
                'description' => "Menghapus {$deletedCount} konten sekaligus: {$titles}",
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.contents.index')
            ->with('success', "{$deletedCount} konten berhasil dihapus.");
    }

    private function deleteContentWithMedia(Content $content): void
    {
        $content->loadMissing('files');

        foreach ($content->files as $file) {
            if ($file->file_path && ! filter_var($file->file_path, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($file->file_path);
            }
            if ($file->cover_path && ! filter_var($file->cover_path, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($file->cover_path);
            }
        }

        $content->delete();
    }

    /**
     * Mengirim konten milik user untuk ditinjau admin.
     */
    public function submit(Request $request, Content $content)
    {
        Gate::authorize('submit', $content);

        if (! $content->files()->exists()) {
            return back()->with('error', 'Tambahkan minimal satu file sebelum mengirim tinjauan.');
        }

        DB::transaction(function () use ($request, $content) {
            $content->update([
                'status' => Content::STATUS_SUBMITTED,
                'submitted_at' => now(),
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_note' => null,
                'approved_at' => null,
            ]);

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'SUBMIT_CONTENT',
                'description' => "Mengirim konten untuk ditinjau: {$content->title}",
                'created_at' => now(),
            ]);

            $notifications = app(NotificationService::class);
            User::query()
                ->where('role', User::ROLE_ADMIN)
                ->where('is_active', true)
                ->each(fn (User $admin) => $notifications->send(
                    $admin,
                    'Konten menunggu tinjauan',
                    "{$request->user()->name} mengirim {$content->title} untuk ditinjau.",
                    'content_submitted',
                    $content->id,
                ));
        });

        return back()->with('success', 'Konten dikirim untuk ditinjau admin.');
    }
}
