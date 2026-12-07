<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentType extends Model
{
    use HasFactory;

    /**
     * Empat format jenis konten kanonik SIMKONTEN.
     *
     * @var list<string>
     */
    public const CANONICAL_SLUGS = [
        'single_image',
        'carousel',
        'reels',
        'story',
    ];

    /**
     * Label tampilan untuk setiap jenis konten kanonik.
     *
     * @var array<string, string>
     */
    public const CANONICAL_LABELS = [
        'single_image' => 'Single Image',
        'carousel' => 'Carousel',
        'reels' => 'Reels',
        'story' => 'Story',
    ];

    protected $fillable = [
        'name',
        'slug',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Hanya jenis konten kanonik yang aktif.
     */
    public function scopeCanonical(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereIn('slug', self::CANONICAL_SLUGS);
    }

    /**
     * Kelas rasio aspek Tailwind untuk preview media sesuai format konten.
     */
    public function aspectRatioClass(): string
    {
        return match (strtolower((string) $this->slug)) {
            'reels', 'story' => 'aspect-[9/16]',
            default => 'aspect-[4/5]',
        };
    }

    /**
     * Satu jenis content dapat digunakan oleh banyak content.
     */
    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }
}
