<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TeachingAssignment extends Model
{
    protected $fillable = ['teacher_id', 'class_id', 'subject_id', 'semester'];

    /**
     * Penugasan yang sedang berlaku: pada tahun ajaran aktif hanya semester yang
     * sedang berjalan, pada tahun ajaran arsip semua semester.
     */
    public function scopeEffective(Builder $query): Builder
    {
        return $query->whereHas('classroom.academicYear', function ($year) {
            $year->where(function ($w) {
                $w->where('is_active', false)
                    ->orWhereColumn('teaching_assignments.semester', 'academic_years.active_semester');
            });
        });
    }

    /** Hanya periode berjalan: tahun ajaran aktif dan semester aktif. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereHas('classroom.academicYear', function ($year) {
            $year->where('is_active', true)
                ->whereColumn('teaching_assignments.semester', 'academic_years.active_semester');
        });
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(Material::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    public function gradingWeight(): HasOne
    {
        return $this->hasOne(GradingWeight::class);
    }
}