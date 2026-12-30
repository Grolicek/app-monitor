<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Enums\AccountSource;
use App\Modules\Account\Notifications\PasswordElsewhereNotification;
use App\Modules\Account\Notifications\ResetPasswordNotification;
use App\Modules\Account\Support\PasswordPlace;
use App\Modules\Account\Support\PasswordPolicy;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use SensitiveParameter;

#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'oidc_issuer', 'oidc_subject', 'directory_id'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'source' => 'local',
        'is_administrator' => false,
        'directory_id' => null,
        'username' => null,
        'directory_synced_at' => null,
        'directory_disabled_at' => null,
    ];

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<Membership, $this> */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->active();
    }

    /** @return BelongsToMany<Workspace, $this> */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'memberships')->withPivot('role')->wherePivotNull('invited_at')->wherePivotNull('blocked_at');
    }

    public function isPending(): bool
    {
        return $this->invited_at !== null;
    }

    public function hasLocalPassword(): bool
    {
        return $this->source === AccountSource::Local;
    }

    /**
     * The directory reported this person as gone or disabled, so no way of signing in works.
     */
    public function isDisabledByDirectory(): bool
    {
        return $this->directory_disabled_at !== null;
    }

    /**
     * Passwords of other sources do not live here, so these people learn where to change theirs.
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $hasPasswordHere = ! $this->isPending() && PasswordPolicy::allows($this);

        $this->notify($hasPasswordHere
            ? new ResetPasswordNotification($token)
            : new PasswordElsewhereNotification(PasswordPlace::of($this), isInvited: $this->isPending()));
    }

    public function preferredLocale(): string
    {
        return $this->locale;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'invited_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'password' => 'hashed',
            'source' => AccountSource::class,
            'directory_synced_at' => 'immutable_datetime',
            'directory_disabled_at' => 'immutable_datetime',
            'is_administrator' => 'boolean',
        ];
    }
}
