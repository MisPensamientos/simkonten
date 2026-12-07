<?php

namespace App\Services\Publishing;

use App\Models\InstagramAccount;
use App\Models\Publication;
use App\Models\PublicationMetric;
use App\Models\User;
use App\Services\Instagram\ComposioUserIdResolver;
use App\Services\Publishing\Composio\ComposioClient;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Menyegarkan metrik performa publikasi Instagram dari Composio API secara on-demand.
 * Mengikuti pola PublicationInsightRefresher di simedia dengan penyimpanan snapshot
 * baru pada `publication_metrics` agar histori perubahan metrik tetap tercatat.
 */
class PublicationInsightRefresher
{
    private const COOLDOWN_MINUTES = 1;

    /**
     * @var list<string>
     */
    private const METRICS = ['views', 'likes', 'comments', 'shares'];

    public function __construct(
        private readonly ComposioClient $composio,
        private readonly ComposioUserIdResolver $userIds,
    ) {}

    /**
     * @return array{refreshed: int, skipped: int, cooldown: int, warnings: list<string>}
     */
    public function refresh(User $actor): array
    {
        $refreshed = 0;
        $skipped = 0;
        $cooldown = 0;
        $warnings = [];

        $publications = Publication::query()
            ->where('status', Publication::STATUS_PUBLISHED)
            ->whereNotNull('external_post_id')
            ->with(['content', 'instagramAccount.user', 'latestMetric'])
            ->get();

        foreach ($publications as $publication) {
            $mediaId = trim((string) $publication->external_post_id);
            $account = $publication->instagramAccount;

            if ($mediaId === ''
                || $account === null
                || $account->status !== InstagramAccount::STATUS_CONNECTED
                || $account->superseded_at !== null
                || trim((string) $account->connected_account_id) === '') {
                $skipped++;

                continue;
            }

            $cooldownKey = 'instagram-insights:'.$publication->id;

            if (Cache::has($cooldownKey)) {
                $cooldown++;
                $skipped++;

                continue;
            }

            try {
                $owner = $account->user ?? $actor;
                $result = $this->composio->getIgMediaInsights(
                    $mediaId,
                    self::METRICS,
                    (string) $account->connected_account_id,
                    $this->userIds->forUser($owner),
                );

                $totals = $this->parseTotals($result['data'] ?? []);

                if ($totals === []) {
                    $warnings[] = "Metrik belum tersedia dari Instagram untuk publikasi #{$publication->id}.";
                    $skipped++;

                    continue;
                }

                $previous = $publication->latestMetric;

                PublicationMetric::create([
                    'publication_id' => $publication->id,
                    'views' => $totals['views'] ?? (int) ($previous?->views ?? 0),
                    'likes' => $totals['likes'] ?? (int) ($previous?->likes ?? 0),
                    'comments' => $totals['comments'] ?? (int) ($previous?->comments ?? 0),
                    'shares' => $totals['shares'] ?? (int) ($previous?->shares ?? 0),
                    'recorded_at' => now(),
                ]);

                Cache::put($cooldownKey, true, now()->addMinutes(self::COOLDOWN_MINUTES));
                $refreshed++;
            } catch (Throwable $exception) {
                $warnings[] = "Publikasi #{$publication->id}: {$exception->getMessage()}";
                $skipped++;
            }
        }

        return compact('refreshed', 'skipped', 'cooldown', 'warnings');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int>
     */
    private function parseTotals(array $data): array
    {
        $totals = [];

        foreach ((array) ($data['data'] ?? []) as $metric) {
            if (! is_array($metric)) {
                continue;
            }

            $name = strtolower((string) ($metric['name'] ?? ''));

            if (! in_array($name, self::METRICS, true)) {
                continue;
            }

            $value = $metric['values'][0]['value'] ?? ($metric['total_value']['value'] ?? null);

            if (is_numeric($value)) {
                $totals[$name] = max(0, (int) $value);
            }
        }

        return $totals;
    }
}
