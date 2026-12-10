<?php

namespace App\Http\Controllers;

use App\Exceptions\Publishing\InvalidPublicationStateException;
use App\Http\Requests\StorePublicationRequest;
use App\Models\ActivityLog;
use App\Models\Content;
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
        ]);

        $platform = Platform::findOrFail($validated['platform_id']);

        try {
            $service->publish($content, $platform, $request->user());

            return back()->with('success', "Proses publikasi konten '{$content->title}' ke {$platform->name} telah dijadwalkan.");
        } catch (InvalidPublicationStateException $e) {
            return back()->withErrors([
                'platform_id' => $e->getMessage(),
            ]);
        }
    }
}
