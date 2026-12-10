<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peringatan resmi dari admin untuk satu siswa. Tidak dihapus, hanya dicabut. */
class StudentWarning extends Model
{
    public const CATEGORIES = [
        'akademik' => 'Akademik',
        'absensi' => 'Absensi',
        'disiplin' => 'Disiplin',
        'lainnya' => 'Lainnya',
    ];

    public const LEVELS = [1 => 'Ringan', 2 => 'Sedang', 3 => 'Berat'];

    protected $fillable = [
        'student_id', 'class_id', 'academic_year_id', 'issued_by',
        'category', 'level', 'message',
        'acknowledged_at', 'revoked_at', 'revoke_reason',
    ];

    protected static function booted(): void
    {
        // Pencabutan otomatis masuk Log Aktivitas.
        static::updated(function (self $w) {
            if ($w->wasChanged('revoked_at') && $w->revoked_at !== null) {
                $w->loadMissing('student:id,name');

                AuditLog::record(
                    'warning.revoke',
                    'Mencabut peringatan ' . strtolower($w->category_label) . ' (tingkat ' . $w->level . ') untuk '
                        . ($w->student?->name ?? ('siswa #' . $w->student_id)) . '. Alasan: ' . $w->revoke_reason,
                    $w,
                    ['student_id' => $w->student_id, 'level' => $w->level, 'category' => $w->category]
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'acknowledged_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function getIsRevokedAttribute(): bool
    {
        return $this->revoked_at !== null;
    }

    public function getIsAcknowledgedAttribute(): bool
    {
        return $this->acknowledged_at !== null;
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Lainnya';
    }

    public function getLevelLabelAttribute(): string
    {
        return self::LEVELS[$this->level] ?? 'Ringan';
    }

    public function getLevelBadgeAttribute(): string
    {
        return [1 => 'badge-primary', 2 => 'badge-warning', 3 => 'badge-danger'][$this->level] ?? 'badge-muted';
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->is_revoked) {
            return 'Dicabut';
        }

        return $this->is_acknowledged ? 'Sudah dibaca' : 'Belum dibaca';
    }

    public function getStatusBadgeAttribute(): string
    {
        if ($this->is_revoked) {
            return 'badge-muted';
        }

        return $this->is_acknowledged ? 'badge-success' : 'badge-warning';
    }
}
