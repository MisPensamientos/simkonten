<?php

namespace App\Http\Controllers;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Http\Requests\StorePublicationRequest;
use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Platform;
use App\Models\Publication;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Publishing\PublishPublicationService;
use App\Services\TimezoneService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ContentPublicationController extends Controller
{
    /**
     * Menampilkan daftar publikasi konten di berbagai platform beserta form publikasi (shared admin).
     */
    public function index(Request $request, Content $content)
    {
        Gate::authorize('viewPublications', $content);

        $canPublish = $request->user()->can('publish', $content);

        $publications = $content->publications()
            ->with('platform')
            ->orderBy('created_at')
            ->get();

        $existingPlatformIds = $publications->pluck('platform_id')->toArray();
        $availablePlatforms = Platform::instagramOnly()
            ->whereNotIn('id', $existingPlatformIds)
            ->orderBy('name')
            ->get();

        return view('admin.contents.publications.index', compact('content', 'publications', 'availablePlatforms', 'canPublish'));
    }

    /**
     * Endpoint JSON ringan untuk auto-refresh status job publikasi tanpa reload browser.
     */
    public function status(Request $request, Content $content)
    {
        Gate::authorize('viewPublications', $content);

        $publications = $content->publications()
            ->with('platform')
            ->orderBy('created_at')
            ->get();

        $hasActiveJob = $publications->contains(
            fn (Publication $pub): bool => in_array($pub->status, [Publication::STATUS_PENDING, Publication::STATUS_PROCESSING], true)
        );

        return response()->json([
            'content_status' => $content->status,
            'has_active_job' => $hasActiveJob,
            'publications' => $publications->map(fn (Publication $pub): array => [
                'id' => $pub->id,
                'platform_name' => $pub->platform?->name ?? 'Instagram',
                'status' => $pub->status,
                'publication_url' => $pub->publication_url,
                'published_at_human' => $pub->published_at ? TimezoneService::formatHumanWita($pub->published_at) : null,
                'last_error' => $pub->last_error,
            ])->values(),
        ]);
    }

    /**
     * Mencatat publikasi baru pada konten ke sebuah platform (IN_PROGRESS -> PUBLISHED).
     */
    public function store(StorePublicationRequest $request, Content $content, NotificationService $notifications)
    {
        Gate::authorize('publish', $content);

        try {
            DB::transaction(function () use ($request, $content, $notifications) {
                $lockedContent = Content::query()->lockForUpdate()->findOrFail($content->id);

                $allowedStatuses = [Content::STATUS_APPROVED, Content::STATUS_PUBLISHED];
                if (! in_array($lockedContent->status, $allowedStatuses, true)) {
                    abort(403, "Konten dengan status {$lockedContent->status} tidak dapat dipublikasikan.");
                }

                $platform = Platform::query()->lockForUpdate()->findOrFail($request->validated('platform_id'));
                if (! $platform->is_active) {
                    abort(422, "Platform {$platform->name} sedang tidak aktif dan tidak dapat digunakan.");
                }

                $status = $request->validated('status') ?? Publication::STATUS_PUBLISHED;
                $publishedAt = TimezoneService::toUtcFromWita($request->validated('published_at'))
                    ?? ($status === Publication::STATUS_PUBLISHED ? now() : null);

                $publication = Publication::create([
                    'content_id' => $lockedContent->id,
                    'platform_id' => $platform->id,
                    'instagram_account_id' => $request->validated('instagram_account_id'),
                    'status' => $status,
                    'published_via' => 'manual',
                    'publication_url' => $request->validated('publication_url'),
                    'published_at' => $publishedAt,
                ]);

                // Transisi workflow: Jika APPROVED dan status publikasi PUBLISHED, otomatis ubah menjadi PUBLISHED.
                if ($status === Publication::STATUS_PUBLISHED && $lockedContent->status === Content::STATUS_APPROVED) {
                    $lockedContent->update(['status' => Content::STATUS_PUBLISHED]);
                }

                $formattedTime = $publishedAt ? TimezoneService::formatHumanWita($publishedAt) : 'belum dijadwalkan';
                ActivityLog::create([
                    'user_id' => $request->user()->id,
                    'activity' => 'PUBLISH_CONTENT',
                    'description' => "Mempublikasikan konten '{$lockedContent->title}' ke platform {$platform->name} pada {$formattedTime}. URL: {$publication->publication_url}",
                    'created_at' => now(),
                ]);

                $notificationTitle = 'Konten berhasil dipublikasikan';
                $notificationMessage = "Konten '{$lockedContent->title}' berhasil dicatat di platform {$platform->name} pada {$formattedTime}.";

                User::query()
                    ->where('is_active', true)
                    ->where('role', User::ROLE_ADMIN)
                    ->select('id')
                    ->each(function (User $recipient) use ($notifications, $lockedContent, $notificationTitle, $notificationMessage) {
                        $alreadyNotified = $recipient->notifications()
                            ->where('content_id', $lockedContent->id)
                            ->where('type', 'publication_success')
                            ->where('message', $notificationMessage)
                            ->exists();

                        if (! $alreadyNotified) {
                            $notifications->send(
                                user: $recipient,
                                title: $notificationTitle,
                                message: $notificationMessage,
                                type: 'publication_success',
                                contentId: $lockedContent->id,
                            );
                        }
                    });
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'UNIQUE')) {
                return back()->withInput()->withErrors([
                    'platform_id' => 'Konten ini sudah pernah dipublikasikan pada platform tersebut.',
                ]);
            }

            throw $e;
        }

        return back()->with('success', "Publikasi konten '{$content->title}' berhasil dicatat.");
    }

    /**
     * Memicu publikasi otomatis ke platform via Composio (TASK-28).
     */
    public function publish(Request $request, Content $content, PublishPublicationService $service)
    {
        Gate::authorize('publish', $content);

        $validated = $request->validate([
            'platform_id' => ['required', 'integer', 'exists:platforms,id'],
            'instagram_account_id' => ['nullable', 'integer', 'exists:instagram_accounts,id'],
        ]);

        $platform = Platform::findOrFail($validated['platform_id']);
        $instagramAccount = ! empty($validated['instagram_account_id'])
            ? InstagramAccount::query()
                ->where('id', $validated['instagram_account_id'])
                ->where('status', InstagramAccount::STATUS_CONNECTED)
                ->whereNull('superseded_at')
                ->first()
            : null;

        try {
            $service->publish($content, $platform, $request->user(), $instagramAccount);

            return back()->with('success', "Proses publikasi konten '{$content->title}' ke {$platform->name} telah dijadwalkan.");
        } catch (InvalidPublicationStateException $e) {
            return back()->withErrors([
                'platform_id' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Publikasi batch (1 atau beberapa konten) langsung dari menu Konten dengan Choosing Account.
     */
    public function publishBatch(Request $request, PublishPublicationService $service)
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:single,per_content'],
            'content_ids' => ['required', 'array', 'min:1'],
            'content_ids.*' => ['integer', 'exists:contents,id'],
            'instagram_account_id' => ['nullable', 'integer', 'exists:instagram_accounts,id'],
            'account_map' => ['nullable', 'array'],
            'account_map.*' => ['nullable', 'integer', 'exists:instagram_accounts,id'],
        ], [
            'content_ids.required' => 'Pilih minimal satu konten untuk dipublikasikan.',
        ]);

        $platform = Platform::instagramOnly()->first()
            ?? Platform::firstOrCreate(['slug' => 'instagram'], ['name' => 'Instagram', 'is_active' => true]);

        $connectedAccounts = InstagramAccount::query()
            ->where('status', InstagramAccount::STATUS_CONNECTED)
            ->whereNull('superseded_at')
            ->get()
            ->keyBy('id');

        if ($connectedAccounts->isEmpty()) {
            return back()->with('error', 'Belum ada akun Instagram yang terhubung. Hubungkan akun di menu Akun Instagram terlebih dahulu.');
        }

        $contents = Content::query()
            ->with(['contentType', 'files'])
            ->whereIn('id', $validated['content_ids'])
            ->get();

        $queued = 0;
        $errors = [];

        foreach ($contents as $content) {
            if (! $request->user()->can('publish', $content)) {
                $errors[] = "'{$content->title}' belum berstatus Disetujui.";

                continue;
            }

            $accountId = $validated['mode'] === 'per_content'
                ? (int) ($validated['account_map'][$content->id] ?? 0)
                : (int) ($validated['instagram_account_id'] ?? 0);

            $account = $connectedAccounts->get($accountId);
            if (! $account) {
                $errors[] = "Pilih akun Instagram tujuan untuk '{$content->title}'.";

                continue;
            }

            try {
                $service->publish($content, $platform, $request->user(), $account);
                $queued++;
            } catch (InvalidPublicationStateException $e) {
                $errors[] = "'{$content->title}': {$e->getMessage()}";
            }
        }

        $successMsg = $queued > 0
            ? ($queued === 1
                ? '1 konten sedang diproses untuk dipublikasikan ke Instagram.'
                : "{$queued} konten sedang diproses untuk dipublikasikan ke Instagram.")
            : null;
        $errorMsg = $errors !== [] ? implode(' ', array_slice($errors, 0, 3)) : null;

        if ($request->expectsJson()) {
            return response()->json([
                'queued' => $queued,
                'success' => $successMsg,
                'error' => $errorMsg,
            ], $queued > 0 ? 200 : 422);
        }

        $redirect = back();
        if ($successMsg !== null) {
            $redirect->with('success', $successMsg);
        }

        if ($errorMsg !== null) {
            $redirect->with('error', $errorMsg);
        }

        return $redirect;
    }

    /**
     * Endpoint JSON ringan untuk polling live status badge pada kartu konten di menu Konten.
     */
    public function batchStatus(Request $request)
    {
        $rawIds = (string) $request->query('ids', '');
        $ids = collect(explode(',', $rawIds))
            ->map(fn ($v) => (int) trim($v))
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->take(24)
            ->values();

        if ($ids->isEmpty()) {
            return response()->json(['has_active_job' => false, 'items' => []]);
        }

        $contents = Content::query()
            ->with([
                'latestFile',
                'files' => fn ($q) => $q->orderByDesc('version'),
                'publications' => fn ($q) => $q->with('instagramAccount')->orderByDesc('id'),
            ])
            ->whereIn('id', $ids)
            ->get();

        $items = [];
        $hasActiveJob = false;

        foreach ($contents as $content) {
            $latestPub = $content->publications->first();
            $publishedPub = $content->publications->first(
                fn ($pub) => $pub->status === Publication::STATUS_PUBLISHED && filled($pub->publication_url)
            );
            $pubStatus = $latestPub?->status;
            if (in_array($pubStatus, [Publication::STATUS_PENDING, Publication::STATUS_PROCESSING], true)) {
                $hasActiveJob = true;
            }

            $filesForSig = $content->files->isNotEmpty()
                ? $content->files->values()
                : collect($content->latestFile ? [$content->latestFile] : []);

            $mediaSig = md5($filesForSig->map(
                fn ($f) => $f->id.'|'.$f->file_path.'|'.$f->cover_path.'|'.$f->file_size
            )->implode(';'));

            $videos = [];
            foreach ($filesForSig as $f) {
                if ($f->isVideo()) {
                    $videos[(string) $f->id] = [
                        'src' => $f->previewUrl().'?v='.$f->file_size,
                        'poster' => $f->coverUrl() ? $f->coverUrl().'?v='.md5((string) $f->cover_path) : null,
                    ];
                    if ($f->uploaded_at && $f->uploaded_at->gt(now()->subSeconds(35)) && empty($f->cover_path)) {
                        $hasActiveJob = true;
                    }
                }
            }

            $targetPub = $publishedPub ?? $latestPub;

            $items[(string) $content->id] = [
                'content_status' => $content->status,
                'pub_status' => $pubStatus,
                'account_username' => $targetPub?->instagramAccount?->username
                    ? '@'.ltrim((string) $targetPub->instagramAccount->username, '@')
                    : null,
                'publication_url' => $publishedPub?->publication_url ?? ($pubStatus === Publication::STATUS_PUBLISHED ? $latestPub?->publication_url : null),
                'last_error' => $latestPub?->last_error,
                'media_sig' => $mediaSig,
                'videos' => $videos,
            ];
        }

        return response()->json([
            'has_active_job' => $hasActiveJob,
            'items' => $items,
        ]);
    }
}
