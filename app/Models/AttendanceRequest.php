<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengajuan siswa untuk mengubah catatan Alpa menjadi Sakit, Izin, atau Hadir. */
class AttendanceRequest extends Model
{
    public const TYPES = ['S' => 'Sakit', 'I' => 'Izin', 'H' => 'Seharusnya Hadir'];

    public const STATUS = ['pending' => 'Menunggu validasi', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    public const BADGES = ['pending' => 'badge-warning', 'approved' => 'badge-success', 'rejected' => 'badge-danger'];

    protected $fillable = [
        'attendance_record_id', 'student_id', 'type', 'reason', 'attachment_path', 'attachment_name',
        'status', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
