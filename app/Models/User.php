<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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
    ];

    /** A password only this person knows. Ends their sign-ins on other devices. */
    public function setOwnPassword(string $password): void
    {
        $this->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();
        if ($this->is(auth()->user())) {
            session()->put('password_hash_' . auth()->getDefaultDriver(), $this->getAuthPassword());
        }
    }

    /** The administrator, or anyone else, knows the password they have now. */
    public function mustChangePassword(): void
    {
        $this->forceFill(['must_change_password' => true])->save();
    }

    /** Blocked people keep their name on their cases, but cannot sign in. */
    public function setBlocked(bool $blocked): void
    {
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
