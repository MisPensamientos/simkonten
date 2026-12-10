<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContentRequest;
use App\Http\Requests\UpdateContentRequest;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\ContentType;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Publishing\InstagramPublishGuard;
use App\Services\TimezoneService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

        return view('admin.contents.index', compact('contents', 'contentTypes', 'allStatuses', 'stats'));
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
            $content = DB::transaction(function () use ($request, $aspectRatio, $uploadedFiles, $disk, &$storedPaths, $submitImmediately) {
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

                foreach ($uploadedFiles as $index => $uploadedFile) {
                    $extension = $uploadedFile->getClientOriginalExtension();
                    $hashName = Str::random(40).($extension ? '.'.$extension : '');
                    $storedPath = $disk->putFileAs('content_files/'.$content->id, $uploadedFile, $hashName);
                    $storedPaths[] = $storedPath;

                    ContentFile::create([
                        'content_id' => $content->id,
                        'uploaded_by' => $request->user()->id,
                        'file_name' => $uploadedFile->getClientOriginalName(),
                        'file_path' => $storedPath,
                        'file_type' => $uploadedFile->getMimeType() ?: 'application/octet-stream',
                        'file_size' => $uploadedFile->getSize(),
                        'version' => $index + 1,
                        'uploaded_at' => now(),
                    ]);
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

        $submitAfterUpdate = $request->user()->isUser()
            && $request->input('submit_action') === 'submit'
            && $content->isEditable()
            && $content->files()->exists();

        DB::transaction(function () use ($request, $content, $submitAfterUpdate) {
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
                'description' => $request->validated('description'),
                'caption' => $request->validated('caption'),
                'hashtags' => Content::normalizeHashtags($request->validated('hashtags')),
                'status' => $submitAfterUpdate ? Content::STATUS_SUBMITTED : $request->validated('status'),
            ];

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

        $message = $submitAfterUpdate
            ? "Konten '{$content->title}' diperbarui dan dikirim untuk ditinjau admin."
            : "Data konten '{$content->title}' berhasil diperbarui.";

        return redirect()
            ->route('admin.contents.index')
            ->with('success', $message);
    }

    /**
     * Menghapus konten jika masih berstatus DRAFT dan belum memiliki relasi histori.
     */
    public function destroy(Request $request, Content $content)
    {
        Gate::authorize('delete', $content);

        $hasHistory = $content->files()->exists()
            || $content->schedules()->exists()
            || $content->publications()->exists()
            || ! in_array($content->status, [Content::STATUS_DRAFT, Content::STATUS_REVISION], true);

        if ($hasHistory) {
            return back()->with('error', "Konten '{$content->title}' tidak dapat dihapus permanen karena sudah memiliki riwayat aktivitas, file materi, atau status telah melampaui draf/revisi.");
        }

        $title = $content->title;

        DB::transaction(function () use ($request, $content, $title) {
            $content->delete();

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'DELETE_CONTENT',
                'description' => "Menghapus konten draft: {$title}",
                'created_at' => now(),
            ]);
        });

        return redirect()
            ->route('admin.contents.index')
            ->with('success', "Konten draft '{$title}' berhasil dihapus.");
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
