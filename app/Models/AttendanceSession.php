<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu pertemuan absensi untuk satu penugasan mengajar. */
class AttendanceSession extends Model
{
    protected $fillable = [
        'teaching_assignment_id', 'meeting_number', 'meeting_date', 'topic', 'closed_at', 'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'meeting_number' => 'integer',
            'meeting_date' => 'date',
            'closed_at' => 'datetime',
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
}
