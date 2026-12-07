<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ContentReviewController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Content::class);

        $contents = Content::query()
            ->with(['contentType', 'creator', 'files'])
            ->where('status', Content::STATUS_SUBMITTED)
            ->oldest('submitted_at')
            ->paginate(15)
            ->withQueryString();

        $selected = $contents->first();

        if ($request->filled('content')) {
            $selected = $contents->firstWhere('id', (int) $request->input('content')) ?? $selected;
        }

        return view('admin.review.index', compact('contents', 'selected'));
    }

    public function approve(Request $request, Content $content)
    {
        Gate::authorize('review', $content);

        DB::transaction(function () use ($request, $content) {
            $content->update([
                'status' => Content::STATUS_APPROVED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => null,
                'approved_at' => now(),
            ]);

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'APPROVE_CONTENT',
                'description' => "Menyetujui konten: {$content->title}",
                'created_at' => now(),
            ]);

            $this->notifications->send(
                $content->created_by,
                'Konten disetujui',
                "Konten {$content->title} disetujui dan siap dijadwalkan.",
                'content_approved',
                $content->id,
            );
        });

        return redirect()->route('admin.review.index')->with('success', 'Konten disetujui.');
    }

    public function revision(Request $request, Content $content)
    {
        Gate::authorize('review', $content);

        $validated = $request->validate([
            'review_note' => ['required', 'string', 'max:2000'],
        ], [
            'review_note.required' => 'Catatan revisi wajib diisi.',
        ]);

        DB::transaction(function () use ($request, $content, $validated) {
            $content->update([
                'status' => Content::STATUS_REVISION,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $validated['review_note'],
                'approved_at' => null,
            ]);

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'REQUEST_REVISION',
                'description' => "Meminta revisi konten: {$content->title}",
                'created_at' => now(),
            ]);

            $this->notifications->send(
                $content->created_by,
                'Perlu revisi',
                "Konten {$content->title} perlu diperbaiki: {$validated['review_note']}",
                'content_revision',
                $content->id,
            );
        });

        return redirect()->route('admin.review.index')->with('success', 'Revisi dikirim ke pemilik konten.');
    }
}
