<?php

namespace App\Models;

use App\Models\Concerns\HasMediaPaths;
use App\Models\Concerns\HasTwoFactor;
use App\Models\Concerns\ScopedToDivision;
use App\Notifications\VerifyEmailWithCode;
use App\Services\OtpService;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * A staff account or registered client.
 *
 * Roles and permissions come from spatie/laravel-permission; the role names
 * are defined in App\Support\Roles.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use ScopedToDivision;
    use HasFactory;
    use HasMediaPaths;
    use HasRoles;
    use HasTwoFactor;
    use LogsActivity;
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'name', 'email', 'password', 'phone', 'position', 'department',
        'division_id', 'avatar', 'bio', 'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'provider_id',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_last_step' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'is_active', 'position', 'division_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('user');
    }

    // -------------------------------------------------- Relationships

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function blogs(): HasMany
    {
        return $this->hasMany(Blog::class);
    }

    public function assignedQuotes(): HasMany
    {
        return $this->hasMany(QuoteRequest::class, 'assigned_to');
    }

    public function reviewedApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'reviewed_by');
    }

    // -------------------------------------------------- Client portal

    /** Quotation requests this account has submitted. */
    public function quoteRequests(): HasMany
    {
        return $this->hasMany(QuoteRequest::class, 'user_id');
    }

    /** Job applications this account has submitted. */
    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class, 'user_id');
    }

    /** Contact enquiries this account has sent. */
    public function contactMessages(): HasMany
    {
        return $this->hasMany(ContactMessage::class, 'user_id');
    }

    /** True for a self-registered public account rather than staff. */
    public function isClient(): bool
    {
        return $this->hasRole(\App\Support\Roles::CLIENT);
    }

    // -------------------------------------------------- HR

    /** The employee record this login belongs to, if any. */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /** True when this account is attached to an employee record. */
    public function isEmployee(): bool
    {
        return $this->employee()->exists();
    }

    // -------------------------------------------------- Scopes

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        return $query->when($term, function (Builder $q) use ($term) {
            $like = '%'.$term.'%';

            $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('position', 'like', $like));
        });
    }

    public function scopeRole_(Builder $query, ?string $role): Builder
    {
        return $query->when($role, fn (Builder $q) => $q->role($role));
    }

    // -------------------------------------------------- Accessors & helpers

    /**
     * Send the verification email with a one-time code beside the link.
     *
     * Overrides the framework's link-only message. Minting the code here means
     * every route that asks for verification — registration, the resend
     * button, an address changed in the profile — sends one email the
     * recipient can act on either way, instead of making them request a second
     * one to get a code.
     */
    public function sendEmailVerificationNotification(): void
    {
        $minted = app(OtpService::class)->mint(
            $this->getEmailForVerification(),
            OtpService::PURPOSE_EMAIL_VERIFICATION,
            $this,
            request()?->ip(),
        );

        $this->notify(new VerifyEmailWithCode($minted['code']));
    }

    /**
     * Active Managing Director accounts. The MD oversees every division, so
     * they are copied on each division's new quotations, enquiries and job
     * applications, and are asked to review documents the divisions submit.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function managingDirectors()
    {
        return static::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $q) => $q->where('name', \App\Support\Roles::MANAGING_DIRECTOR))
            ->get();
    }

    /**
     * An uploaded avatar wins; otherwise fall back to the picture from the
     * identity provider, so accounts created with Google already have one.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->mediaUrl(
            $this->avatar,
            $this->provider_avatar ?: asset('images/placeholders/avatar.svg')
        );
    }

    /** True when this account signs in through an identity provider. */
    public function usesSocialLogin(): bool
    {
        return filled($this->provider);
    }

    public function getInitialsAttribute(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $part) => Str::upper(Str::substr($part, 0, 1)))
            ->implode('');
    }

    /**
     * Anyone who should be able to reach the admin panel at all.
     *
     * Clients and plain Employees are excluded — an employee with no
     * administrative role belongs in the self-service portal. Holding the
     * Employee role alongside an administrative one is fine.
     */
    public function canAccessAdmin(): bool
    {
        if (! $this->is_active || $this->hasRole(\App\Support\Roles::CLIENT)) {
            return false;
        }

        $administrative = array_diff(
            \App\Support\Roles::all(),
            [\App\Support\Roles::CLIENT, \App\Support\Roles::EMPLOYEE]
        );

        return $this->hasAnyRole($administrative);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(\App\Support\Roles::SUPER_ADMIN);
    }

    public function recordLogin(?string $ip): void
    {
        $this->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $ip,
        ])->saveQuietly();
    }

    /**
     * A group-level account has no division. Treating that as "belongs to
     * everyone" would hand a division head the entire staff list.
     */
    public function unassignedBelongsToGroup(): bool
    {
        return false;
    }
}
