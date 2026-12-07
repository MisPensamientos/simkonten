<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Publication extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'content_id',
        'platform_id',
        'instagram_account_id',
        'status',
        'external_container_id',
        'external_post_id',
        'attempts',
        'last_error',
        'publish_started_at',
        'published_via',
        'publication_url',
        'published_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'publish_started_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isProcessing(): bool
    {
        return $this->status === self::STATUS_PROCESSING;
    }

    /**
     * Publication berasal dari satu content.
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * Publication dilakukan pada satu platform.
     */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    /**
     * Akun Instagram target publikasi (M2-DB-02 / ACC-02 §6).
     *
     * Nullable karena publikasi historis dibuat sebelum pemilihan akun ada
     * (M2-DB-02). Referensi ke baris akun — bukan salinan
     * `connected_account_id` — agar reconnect yang mengganti reference pada baris
     * yang sama tetap dikenali (ACC-02 §10).
     *
     * Wiring per-akun ke publisher (M2-PRP-01/M2-PRP-03) masih PLANNED;
     * sampai itu selesai, publisher memakai config Composio global. Jangan
     * menganggap kolom ini sudah menentukan akun tujuan publikasi.
     */
    public function instagramAccount(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class, 'instagram_account_id');
    }

    /**
     * Histori metrics publication.
     */
    public function metrics(): HasMany
    {
        return $this->hasMany(PublicationMetric::class);
    }

    /**
     * Metrics terbaru.
     */
    public function latestMetric()
    {
        return $this->hasOne(PublicationMetric::class)
            ->latestOfMany('recorded_at');
    }
}
