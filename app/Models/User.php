<?php

namespace App\Models;

use App\Traits\HasPublicId;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicId, Notifiable, SoftDeletes;

    // Public ID config (HasPublicId trait)
    protected string $publicIdColumn = 'user_code';

    protected string $publicIdPrefix = 'USR-';

    protected int $publicIdMask = 55555555555;

    protected $fillable = [
        'user_code',
        'role',
        'created_by',
        'status',
        'first_name',
        'last_name',
        'username',
        'email',
        'country_code',
        'mobile',
        'password',
        'permissions',
        'settings',
        'preferred_currency',
        'timezone',
        'login_redirect',
        'status_reason',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
            'settings' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->permissions)) {
                $user->permissions = self::getDefaultPermissions($user->role ?? 'trader');
            }

            // Follow the viewer's device timezone automatically unless a specific zone is chosen.
            if (empty($user->timezone)) {
                $user->timezone = 'auto';
            }
        });
    }

    public static function getDefaultPermissions(string $role): array
    {
        return match ($role) {
            'admin' => [
                'can_login' => true,
                'manage_users' => true,
                'can_impersonate' => true,
            ],
            default => [
                'can_login' => true,
            ],
        };
    }

    public function hasPermission(string $permission): bool
    {
        return (bool) ($this->permissions[$permission] ?? false);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTrader(): bool
    {
        return $this->role === 'trader';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function drawings(): HasMany
    {
        return $this->hasMany(ChartDrawing::class);
    }

    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }

    public function getFullNameAttribute(): string
    {
        return ucwords(strtolower(trim("{$this->first_name} {$this->last_name}")));
    }

    public function getFullPhoneAttribute(): string
    {
        return trim("{$this->country_code}{$this->mobile}");
    }

    public function getInitialsAttribute(): string
    {
        $first = substr($this->first_name ?? 'U', 0, 1);
        $last = substr($this->last_name ?? '', 0, 1);

        return strtoupper(trim($first.$last));
    }
}
