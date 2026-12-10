<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Content;
use App\Models\ContentFile;
use App\Models\Publication;
use App\Models\PublicationMetric;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    /**
     * Output 1: Laporan Informasi Konten.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Content>
     */
    public function contentInformationReport(array $filters = []): Collection
    {
        $query = Content::query()
            ->with(['contentType', 'creator'])
            ->latest('id');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('caption', 'like', "%{$search}%")
                    ->orWhere('hashtags', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['content_type_id'])) {
            $query->where('content_type_id', $filters['content_type_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->get();
    }

    /**
     * Output 2: Laporan Log Aktivitas Sistem.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, ActivityLog>
     */
    public function activityLogReport(array $filters = []): Collection
    {
        $query = ActivityLog::query()
            ->with('user')
            ->latest('created_at')
            ->latest('id');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder->where('activity', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['activity'])) {
            $query->where('activity', $filters['activity']);
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->get();
    }

    /**
     * Output 2 (legacy): Laporan Media Konten.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, ContentFile>
     */
    public function mediaReport(array $filters = []): Collection
    {
        $query = ContentFile::query()
            ->with(['content.contentType', 'uploader'])
            ->latest('uploaded_at')
            ->latest('id');

        if (! empty($filters['content_type_id'])) {
            $typeId = $filters['content_type_id'];
            $query->whereHas('content', fn ($builder) => $builder->where('content_type_id', $typeId));
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder->where('file_name', 'like', "%{$search}%")
                    ->orWhereHas('content', fn ($q) => $q->where('title', 'like', "%{$search}%"));
            });
        }

        return $query->get();
    }

    /**
     * Output 3: Laporan Informasi Jadwal (rencana vs realisasi publikasi).
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array{content: Content, actual_published_at: ?Carbon, comparison_label: string, comparison_tone: string}>
     */
    public function scheduleComparisonReport(array $filters = []): Collection
    {
        $query = Content::query()
            ->with(['contentType', 'creator', 'publications' => fn ($q) => $q->where('status', Publication::STATUS_PUBLISHED)->orderBy('published_at')])
            ->orderByDesc('scheduled_at')
            ->latest('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['content_type_id'])) {
            $query->where('content_type_id', $filters['content_type_id']);
        }

        return $query->get()->map(function (Content $content): array {
            $actualPublishedAt = $content->publications
                ->pluck('published_at')
                ->filter()
                ->sort()
                ->first();

            if (! $content->scheduled_at) {
                $label = 'Tanpa jadwal';
                $tone = 'neutral';
            } elseif ($actualPublishedAt !== null) {
                if ($actualPublishedAt->lte($content->scheduled_at)) {
                    $label = 'Tepat waktu';
                    $tone = 'success';
                } else {
                    $label = 'Terlambat';
                    $tone = 'danger';
                }
            } elseif ($content->scheduled_at->isPast()) {
                $label = 'Melewati jadwal';
                $tone = 'warning';
            } else {
                $label = 'Belum terbit';
                $tone = 'primary';
            }

            return [
                'content' => $content,
                'actual_published_at' => $actualPublishedAt,
                'comparison_label' => $label,
                'comparison_tone' => $tone,
            ];
        });
    }

    /**
     * Output 4: Laporan Riwayat Publikasi.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Publication>
     */
    public function publicationHistoryReport(array $filters = []): Collection
    {
        $query = Publication::query()
            ->with(['content.contentType', 'platform', 'instagramAccount'])
            ->latest('published_at')
            ->latest('id');

        if (! empty($filters['platform_id'])) {
            $query->where('platform_id', $filters['platform_id']);
        }

        if (! empty($filters['instagram_account_id'])) {
            $query->where('instagram_account_id', $filters['instagram_account_id']);
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->get();
    }

    /**
     * Output 5: Laporan Performa Konten (ringkasan KPI + histori metrik).
     *
     * @param  array<string, mixed>  $filters
     * @return array{totals: array{views: int, likes: int, comments: int, shares: int}, publications: Collection<int, Publication>, history: Collection<int, PublicationMetric>}
     */
    public function contentPerformanceReport(array $filters = []): array
    {
        $publicationsQuery = Publication::query()
            ->with(['content.contentType', 'platform', 'instagramAccount', 'latestMetric', 'metrics'])
            ->where(function ($builder): void {
                $builder->where('status', Publication::STATUS_PUBLISHED)
                    ->orWhereHas('metrics');
            })
            ->latest('published_at')
            ->latest('id');

        if (! empty($filters['platform_id'])) {
            $publicationsQuery->where('platform_id', $filters['platform_id']);
        }

        if (! empty($filters['instagram_account_id'])) {
            $publicationsQuery->where('instagram_account_id', $filters['instagram_account_id']);
        }

        $publications = $publicationsQuery->get();

        $totals = [
            'views' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
        ];

        foreach ($publications as $publication) {
            $latest = $publication->latestMetric;
            if ($latest) {
                $totals['views'] += (int) ($latest->views ?? 0);
                $totals['likes'] += (int) ($latest->likes ?? 0);
                $totals['comments'] += (int) ($latest->comments ?? 0);
                $totals['shares'] += (int) ($latest->shares ?? 0);
            }
        }

        $history = PublicationMetric::query()
            ->with(['publication.content', 'publication.platform', 'publication.instagramAccount'])
            ->when($publications->isNotEmpty(), fn ($q) => $q->whereIn('publication_id', $publications->pluck('id')))
            ->when($publications->isEmpty(), fn ($q) => $q->whereRaw('1 = 0'))
            ->latest('recorded_at')
            ->latest('id')
            ->limit(100)
            ->get();

        return [
            'totals' => $totals,
            'publications' => $publications,
            'history' => $history,
        ];
    }
}
