<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** One entry in the document register. */
class RegisteredDocument extends Model
{
    public const STATUSES = ['registered' => 'On file', 'verified' => 'Verified', 'withdrawn' => 'Withdrawn'];

    /**
     * Kinds whose title may be shown to anyone who scans the code. Everything
     * else — contracts, CVs, receipts, staff files — is confirmed by its ID
     * and type alone.
     */
    public const PUBLIC_KINDS = ['Company document', 'Download', 'Certificate', 'Division brochure', 'Website file'];

    protected $fillable = [
        'kind', 'title', 'disk', 'path', 'sha256', 'stamped_sha256', 'status',
        'registered_by', 'verified_by', 'verified_at', 'subject_type', 'subject_id',
    ];

    protected $hidden = ['token', 'path'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $doc) => $doc->token ??= Str::random(40));
        static::created(function (self $doc): void {
            $doc->doc_id = sprintf('WDG-%s-%06d', $doc->created_at->format('Y'), $doc->id);
            $doc->saveQuietly();
        });
    }

    /** Record a file, or refresh the entry when the file has been replaced. */
    public static function register(string $disk, string $path, string $kind, string $title, ?Model $subject = null): self
    {
        $attributes = [
            'kind' => $kind,
            'title' => Str::limit($title, 250, ''),
            'disk' => $disk,
            'path' => $path,
            'sha256' => self::fingerprint($disk, $path),
        ];

        $existing = $subject
            ? self::query()->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->first()
            : self::query()->where('disk', $disk)->where('path', $path)->first();

        if ($existing) {
            // A different file is a different document: it must be verified again.
            if ($existing->sha256 !== $attributes['sha256']) {
                $attributes += ['stamped_sha256' => null, 'status' => 'registered', 'verified_by' => null, 'verified_at' => null];
            }

            $existing->update($attributes);

            return $existing;
        }

        return self::query()->create($attributes + [
            'registered_by' => auth()->id(),
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
        ]);
    }

    public static function fingerprint(string $disk, string $path): ?string
    {
        return Storage::disk($disk)->exists($path) ? hash_file('sha256', Storage::disk($disk)->path($path)) : null;
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function markVerified(?User $by): void
    {
        $this->update(['status' => 'verified', 'verified_by' => $by?->id, 'verified_at' => now()]);
    }

    public function markUnverified(): void
    {
        $this->update(['status' => 'registered', 'verified_by' => null, 'verified_at' => null]);
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }

    public function titleIsPublic(): bool
    {
        return in_array($this->kind, self::PUBLIC_KINDS, true);
    }

    public function getVerifyUrlAttribute(): string
    {
        return route('site.verify.show', $this->token);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline($this->status);
    }

    public function getStatusColourAttribute(): string
    {
        return ['verified' => 'success', 'withdrawn' => 'danger'][$this->status] ?? 'secondary';
    }
}
