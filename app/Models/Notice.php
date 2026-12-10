<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pemberitahuan untuk satu pengguna (dari admin atau sistem). */
class Notice extends Model
{
    public const TYPES = [
        'grade_reminder' => 'Pengingat nilai',
        'student_warning' => 'Peringatan',
        'password_request' => 'Permintaan reset password',
        'info' => 'Info',
    ];

    protected $fillable = [
        'sender_id', 'recipient_id', 'type', 'title', 'body', 'link', 'meta', 'read_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'read_at' => 'datetime',
        ];
    }

    /** Membuat satu pemberitahuan. $recipient boleh User atau id. */
    public static function send(
        User|int $recipient,
        string $type,
        string $title,
        ?string $body = null,
        ?string $link = null,
        ?int $senderId = null,
        ?array $meta = null,
    ): self {
        return self::create([
            'recipient_id' => $recipient instanceof User ? $recipient->id : $recipient,
            'sender_id' => $senderId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'link' => $link,
            'meta' => $meta,
        ]);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function getIsReadAttribute(): bool
    {
        return $this->read_at !== null;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? 'Info';
    }

    /** Tautan hanya dipakai bila alamat internal (diawali satu "/"), supaya tidak jadi open redirect. */
    public function getSafeLinkAttribute(): ?string
    {
        $link = (string) $this->link;

        if ($link === '' || $link[0] !== '/' || str_starts_with($link, '//') || str_contains($link, '\\')) {
            return null;
        }

        return $link;
    }
}
