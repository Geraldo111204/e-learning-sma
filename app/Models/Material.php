<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Material extends Model
{
    /** Berkas materi disimpan di disk privat; unduhan hanya lewat controller setelah cek akses. */
    public const DISK = 'local';

    protected $fillable = [
        'teaching_assignment_id', 'title', 'description', 'meeting_number',
        'material_type', 'file_path', 'file_name', 'file_size', 'video_url',
    ];

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    public function getIsVideoAttribute(): bool
    {
        return $this->material_type === 'video';
    }

    public function getYoutubeIdAttribute(): ?string
    {
        if (! $this->video_url) {
            return null;
        }
        if (preg_match('~(?:youtu\.be/|v=|embed/)([A-Za-z0-9_-]{11})~', $this->video_url, $m)) {
            return $m[1];
        }
        return null;
    }

    public function getFileExtensionAttribute(): string
    {
        return strtoupper(pathinfo($this->file_name ?? '', PATHINFO_EXTENSION) ?: 'FILE');
    }

    public function getFileSizeLabelAttribute(): string
    {
        if (! $this->file_size) {
            return '';
        }
        return $this->file_size >= 1024
            ? round($this->file_size / 1024, 1) . ' MB'
            : $this->file_size . ' KB';
    }

    public function getFileExistsAttribute(): bool
    {
        return (bool) ($this->file_path && Storage::disk(self::DISK)->exists($this->file_path));
    }
}
