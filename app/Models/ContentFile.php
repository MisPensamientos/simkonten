<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentFile extends Model
{
    use HasFactory;

    protected $table = 'content_files';

    public $timestamps = false;

    protected $fillable = [
        'content_id',
        'uploaded_by',
        'file_name',
        'file_path',
        'file_type',
        'file_size',
        'version',
        'uploaded_at',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'version' => 'integer',
        'uploaded_at' => 'datetime',
    ];

    /**
     * File milik satu content.
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * File di-upload oleh satu user.
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Apakah file adalah gambar raster aman untuk preview inline.
     */
    public function isImage(): bool
    {
        return in_array(strtolower((string) $this->file_type), [
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/webp',
            'image/gif',
        ], true);
    }

    /**
     * Apakah file adalah video aman untuk preview inline.
     */
    public function isVideo(): bool
    {
        return in_array(strtolower((string) $this->file_type), [
            'video/mp4',
            'video/quicktime',
        ], true);
    }

    /**
     * URL preview inline terautentikasi untuk file ini.
     */
    public function previewUrl(): string
    {
        return route('admin.contents.files.preview', [
            'content' => $this->content_id,
            'file' => $this->id,
        ]);
    }
}
