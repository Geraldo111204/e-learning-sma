<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan aktivitas sensitif. Tidak pernah diubah atau dihapus lewat aplikasi. */
class AuditLog extends Model
{
    public const ACTIONS = [
        'semester.close' => 'Tutup semester',
        'promotion.run' => 'Kenaikan kelas',
        'user.toggle' => 'Aktif/nonaktif akun',
        'user.reset_password' => 'Reset password',
        'user.import' => 'Import akun',
        'attendance.correct' => 'Koreksi absensi',
        'warning.revoke' => 'Cabut peringatan',
    ];

    protected $fillable = ['user_id', 'action', 'subject_type', 'subject_id', 'description', 'meta', 'ip'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    /** Mencatat satu aktivitas. Kegagalan mencatat tidak boleh menggagalkan aksi utama. */
    public static function record(string $action, string $description, ?Model $subject = null, array $meta = []): void
    {
        try {
            self::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'subject_type' => $subject ? $subject::class : null,
                'subject_id' => $subject?->getKey(),
                'description' => $description,
                'meta' => $meta ?: null,
                'ip' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getActionLabelAttribute(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
