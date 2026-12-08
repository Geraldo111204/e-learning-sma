<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quiz extends Model
{
    protected $table = 'quizzes';

    protected $fillable = [
        'teaching_assignment_id', 'title', 'description',
        'start_at', 'end_at', 'duration_minutes', 'is_published',
    ];

    protected function casts(): array
    {
        return [
            'start_at' => 'datetime',
            'end_at' => 'datetime',
            'is_published' => 'boolean',
        ];
    }

    // Model TeachingAssignment dibuat Aldo; relasi ini baru dipakai setelah modelnya ada.
    public function teachingAssignment(): BelongsTo
    {
        return $this->belongsTo(TeachingAssignment::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }
}