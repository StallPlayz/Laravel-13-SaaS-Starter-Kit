<?php

namespace App\Models;

use App\Attributes\Casts;
use App\Concerns\HasCastsAttribute;
use App\Events\AdminDataUpdated;
use App\Notifications\CustomVerifyEmail;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $account_tier
 * @property int $max_workspaces
 * @property bool $is_simulation
 * @property Carbon|null $email_verified_at
 * @property CarbonInterface|null $account_tier_expires_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'phone_number', 'country', 'province', 'city', 'district', 'address', 'terms'])]
#[Hidden(['password', 'phone_number', 'address', 'is_simulation', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
#[Casts([
    'email_verified_at' => 'datetime',
    'account_tier_expires_at' => 'datetime',
    'password' => 'hashed',
    'terms' => 'boolean',
    'two_factor_confirmed_at' => 'datetime',
    'support_pin_expires_at' => 'datetime',
    'is_simulation' => 'boolean',
])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    public const PRO_WORKSPACE_LIMIT = 5;

    /** @use HasFactory<UserFactory> */
    use HasCastsAttribute, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * The workspaces that belong to the user.
     *
     * @return BelongsToMany<Workspace, $this>
     */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'assignee_id');
    }

    /** @return HasMany<SimulationMailboxMessage, $this> */
    public function simulationMailboxMessages(): HasMany
    {
        return $this->hasMany(SimulationMailboxMessage::class);
    }

    /** @return HasOne<GmailConnection, $this> */
    public function gmailConnection(): HasOne
    {
        return $this->hasOne(GmailConnection::class);
    }

    public function receivesBroadcastNotificationsOn(?Notification $notification = null): string
    {
        return 'users.'.$this->getKey().'.notifications';
    }

    /** @return BelongsToMany<Task, $this> */
    public function collaboratorTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class, 'task_collaborators')
            ->withPivot('status')
            ->withTimestamps();
    }

    /**
     * Get the user's role in the given workspace.
     */
    public function workspaceRole(Workspace $workspace): ?string
    {
        if ($this->id === $workspace->owner_id) {
            return 'owner';
        }

        $workspaceUser = $this->workspaces()->where('workspace_id', $workspace->id)->first();

        /** @var string|null $role */
        $role = $workspaceUser?->pivot?->getAttribute('role');

        return $role;
    }

    /**
     * Check if the user has a specific role in the given workspace.
     */
    public function hasWorkspaceRole(Workspace $workspace, string $role): bool
    {
        return $this->workspaceRole($workspace) === $role;
    }

    /**
     * Check if the user has global platform administrator privileges.
     */
    public function isSuperAdmin(): bool
    {
        return $this->platform_role === 'super_admin';
    }

    public function hasActiveProPlan(): bool
    {
        return $this->account_tier === 'pro'
            && $this->account_tier_expires_at?->isFuture() === true;
    }

    public function activeAccountTier(): string
    {
        if ($this->account_tier === 'enterprise') {
            return 'enterprise';
        }

        return $this->hasActiveProPlan() ? 'pro' : 'free';
    }

    public function workspaceLimit(): int
    {
        if ($this->hasActiveProPlan()) {
            return self::PRO_WORKSPACE_LIMIT;
        }

        return $this->account_tier === 'enterprise'
            ? max(1, (int) $this->max_workspaces)
            : 1;
    }

    /**
     * Get the user's current active workspace.
     */
    public function currentWorkspace(): ?Workspace
    {
        $activeWorkspaceId = request()->session()->get('active_workspace_id');

        if ($activeWorkspaceId) {
            return $this->workspaces()->whereKey($activeWorkspaceId)->first();
        }

        return $this->workspaces()->first();
    }

    /**
     * Override the default email verification notification.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new CustomVerifyEmail);
    }

    protected static function booted(): void
    {
        static::saved(function () {
            event(new AdminDataUpdated('user'));
        });

        static::deleted(function () {
            event(new AdminDataUpdated('user'));
        });
    }
}
