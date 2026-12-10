<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu pertemuan presensi untuk satu penugasan mengajar. */
class AttendanceSession extends Model
{
    public const MODES = [
        'offline' => 'Siswa presensi sendiri, tatap muka (radius sekolah)',
        'online' => 'Siswa presensi sendiri, jarak jauh (dari mana saja)',
        'manual' => 'Manual, diisi guru',
    ];

    protected $fillable = [
        'teaching_assignment_id', 'meeting_number', 'meeting_date', 'topic', 'closed_at', 'closed_by',
        'mode', 'opened_at',
    ];

    protected function casts(): array
    {
        return [
            'meeting_number' => 'integer',
            'meeting_date' => 'date',
            'closed_at' => 'datetime',
            'opened_at' => 'datetime',
        ];
    }

    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function getIsClosedAttribute(): bool
    {
        return $this->closed_at !== null;
    }

    /** Guru sudah membuka presensi untuk siswa. */
    public function getIsOpenForStudentsAttribute(): bool
    {
        return $this->opened_at !== null && $this->closed_at === null;
    }
}
