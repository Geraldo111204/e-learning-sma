<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan audit koreksi presensi oleh admin. */
class AttendanceCorrection extends Model
{
    protected $fillable = [
        'attendance_record_id', 'student_id', 'old_status', 'new_status',
        'reason', 'approved_by_name', 'approval_reference', 'corrected_by',
    ];

    protected static function booted(): void
    {
        // Setiap koreksi otomatis masuk Log Aktivitas.
        static::created(function (self $c) {
            $c->loadMissing('student:id,name');

            AuditLog::record(
                'attendance.correct',
                'Koreksi presensi ' . ($c->student?->name ?? ('siswa #' . $c->student_id))
                    . ': ' . ($c->old_status ?? 'belum tercatat') . ' menjadi ' . $c->new_status
                    . '. Penyetuju: ' . $c->approved_by_name . ' (' . $c->approval_reference . ').',
                $c,
                ['student_id' => $c->student_id, 'record_id' => $c->attendance_record_id, 'old' => $c->old_status, 'new' => $c->new_status]
            );
        });
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
