<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\SecuritySettings;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    use HasRoles, HasApiTokens, HasFactory, Notifiable;

    /**
     * Gate for the Filament admin panel itself — separate from any
     * permission checked once inside it. Only super_admin may log in here;
     * everyone else gets a 403 at the panel's own auth layer.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'signature_path',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
        'mfa_last_step',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'mfa_required' => 'boolean',
        'mfa_secret' => 'encrypted',
        'mfa_recovery_codes' => 'encrypted:array',
        'mfa_confirmed_at' => 'datetime',
        'blocked_at' => 'datetime',
        'must_change_password' => 'boolean',
        'password_changed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_changed_at = now();
            }
        });
    }

    /** Checked before anything is touched: the roles package takes the roles away as soon as a delete starts. */
    public function delete()
    {
        if ($this->isLastAdmin()) {
            throw new \DomainException(self::LAST_ADMIN);
        }

        return parent::delete();
    }

    /** When this password runs out, or null if passwords last for ever. */
    public function passwordExpiresAt(): ?Carbon
    {
        $minutes = SecuritySettings::passwordMinutes();

        return $minutes > 0 ? $this->password_changed_at?->copy()->addMinutes($minutes) : null;
    }

    /** The last 14 days; for a short test period, the second half of it. */
    public function passwordExpiresSoon(): bool
    {
        $warnMinutes = min(14 * 24 * 60, intdiv(SecuritySettings::passwordMinutes(), 2));

        return (bool) $this->passwordExpiresAt()?->subMinutes($warnMinutes)->isPast();
    }

    /** They can do nothing else until they choose a new password. */
    public function needsNewPassword(): bool
    {
        // Each rule is enforced only while it is turned on in the admin panel,
        // so turning one off there frees anyone it had already caught.
        return (SecuritySettings::passwordMinutes() > 0 && session()->has('password_expired'))
            || ($this->must_change_password && ! config('auth.practice_passwords') && SecuritySettings::newPasswordFirst());
    }

    /** A password only this person knows. Ends their sign-ins on other devices. */
    public function setOwnPassword(string $password): void
    {
        $this->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();
        if ($this->is(auth()->user())) {
            session()->forget('password_expired');
            session()->put('password_hash_' . auth()->getDefaultDriver(), $this->getAuthPassword());
        }
    }

    /** The administrator, or anyone else, knows the password they have now. */
    public function mustChangePassword(): void
    {
        $this->forceFill(['must_change_password' => true])->save();
    }

    public const LAST_ADMIN = 'There must always be at least one administrator who can sign in. Make someone else an administrator first.';

    /** Whether this is the only administrator who can sign in, so blocking, deleting or demoting them would lock everyone out of admin. */
    public function isLastAdmin(): bool
    {
        return $this->hasRole('super_admin') && ! $this->blocked_at
            && ! static::role('super_admin')->whereNull('blocked_at')->whereKeyNot($this->getKey())->exists();
    }

    /** Blocked people keep their name on their cases, but cannot sign in. */
    public function setBlocked(bool $blocked): void
    {
        if ($blocked && $this->isLastAdmin()) {
            throw new \DomainException(self::LAST_ADMIN);
        }
        $this->forceFill(['blocked_at' => $blocked ? now() : null])->save();
        Log::info($blocked ? 'Sign-in blocked' : 'Sign-in unblocked', ['user_id' => $this->id, 'by' => auth()->id()]);
    }

    public function cases()
{
    return $this->belongsToMany(CivilCase::class, 'case_counsels', 'user_id', 'civil_case_id')
                ->withPivot('type', 'created_by', 'updated_by', 'created_at', 'updated_at');
}

// In User model
public function legalTasks()
{
    return $this->hasMany(LegalTask::class, 'allocated_to');
}

}
