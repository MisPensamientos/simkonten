<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Content extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_SUBMITTED = 'SUBMITTED';

    public const STATUS_REVISION = 'REVISION';

    public const STATUS_APPROVED = 'APPROVED';

    public const STATUS_PUBLISHED = 'PUBLISHED';

    public const EDITABLE_STATUSES = [self::STATUS_DRAFT, self::STATUS_REVISION];

    /**
     * Pilihan rasio aspek seperti simedia.
     *
     * @var array<string, string>
     */
    public const ASPECT_RATIOS = [
        '4/5' => '4:5 Potret',
        '1/1' => '1:1 Persegi',
        '9/16' => '9:16 Vertikal',
    ];

    protected $fillable = [
        'content_type_id',
        'aspect_ratio',
        'created_by',
        'title',
        'description',
        'caption',
        'hashtags',
        'status',
        'scheduled_at',
        'submitted_at',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'approved_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /**
     * Content memiliki satu jenis content.
     */
    public function contentType(): BelongsTo
    {
        return $this->belongsTo(ContentType::class);
    }

    /**
     * Daftar rasio aspek yang diizinkan untuk slug jenis konten tertentu.
     *
     * @return list<string>
     */
    public static function allowedAspectRatiosForType(?string $slug): array
    {
        return match (strtolower((string) $slug)) {
            'reels', 'story' => ['9/16'],
            default => ['4/5', '1/1'],
        };
    }

    /**
     * Rasio aspek default untuk slug jenis konten tertentu.
     */
    public static function defaultAspectRatioForType(?string $slug): string
    {
        return match (strtolower((string) $slug)) {
            'reels', 'story' => '9/16',
            default => '4/5',
        };
    }

    /**
     * Kelas rasio aspek Tailwind untuk preview detail sesuai pilihan pengguna.
     */
    public function aspectRatioClass(): string
    {
        $ratio = $this->aspect_ratio ?: self::defaultAspectRatioForType($this->contentType?->slug);

        return match ($ratio) {
            '1/1' => 'aspect-square',
            '9/16' => 'aspect-[9/16]',
            default => 'aspect-[4/5]',
        };
    }

    /**
     * Label rasio singkat untuk badge (misal 4:5, 1:1, 9:16).
     */
    public function aspectRatioLabel(): string
    {
        $ratio = $this->aspect_ratio ?: self::defaultAspectRatioForType($this->contentType?->slug);

        return str_replace('/', ':', $ratio);
    }

    /**
     * Admin yang membuat content.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Admin yang meninjau content.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE_STATUSES, true);
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id;
    }

    /**
     * Menormalisasi input hashtag (dipisah koma atau spasi, berawalan #, tanpa duplikat).
     */
    public static function normalizeHashtags(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $tokens = preg_split('/[\s,]+/', trim($raw)) ?: [];
        $normalized = [];

        foreach ($tokens as $token) {
            $clean = ltrim(trim($token), '#');
            $clean = preg_replace('/[^\p{L}\p{N}_]+/u', '', $clean) ?? '';

            if ($clean === '') {
                continue;
            }

            $tag = '#'.$clean;
            $key = mb_strtolower($tag);

            if (! array_key_exists($key, $normalized)) {
                $normalized[$key] = $tag;
            }
        }

        return $normalized === [] ? null : implode(' ', array_values($normalized));
    }

    /**
     * Daftar hashtag siap tampil sebagai badge.
     *
     * @return list<string>
     */
    public function hashtagList(): array
    {
        $normalized = self::normalizeHashtags($this->hashtags);

        if ($normalized === null) {
            return [];
        }

        return explode(' ', $normalized);
    }

    /**
     * File/version yang dimiliki content.
     */
    public function files(): HasMany
    {
        return $this->hasMany(ContentFile::class);
    }

    /**
     * File materi versi terbaru milik content.
     */
    public function latestFile(): HasOne
    {
        return $this->hasOne(ContentFile::class)->latestOfMany('version');
    }

    /**
     * Histori perubahan jadwal content.
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /**
     * Publikasi content ke berbagai platform.
     */
    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    /**
     * Notifikasi yang berkaitan dengan content.
     */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Memeriksa apakah content mengalami keterlambatan secara runtime.
     */
    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->scheduled_at !== null
            && $this->scheduled_at->isPast();
    }

    /**
     * Scope untuk mengambil konten yang terlambat.
     */
    public function scopeOverdue($query)
    {
        return $query->where('status', self::STATUS_APPROVED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<', now());
    }
}
