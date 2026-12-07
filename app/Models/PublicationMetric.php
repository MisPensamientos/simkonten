<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicationMetric extends Model
{
    use HasFactory;

    protected $table = 'publication_metrics';

    public $timestamps = false;

    protected $fillable = [
        'publication_id',
        'views',
        'likes',
        'comments',
        'shares',
        'recorded_at',
    ];

    protected $casts = [
        'views' => 'integer',
        'likes' => 'integer',
        'comments' => 'integer',
        'shares' => 'integer',
        'recorded_at' => 'datetime',
    ];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }
}
