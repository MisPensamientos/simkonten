<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Platform extends Model
{
    use HasFactory;

    public const SLUG_INSTAGRAM = 'instagram';

    protected $fillable = [
        'name',
        'slug',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeInstagramOnly(Builder $query): Builder
    {
        return $query
            ->where('slug', self::SLUG_INSTAGRAM)
            ->where('is_active', true);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }
}
