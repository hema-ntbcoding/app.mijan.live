<?php

namespace App\Models;

use App\Enums\MarketType;
use App\Enums\SpecialFeature;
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
        'ai_access_enabled',
        'ai_prompt_limit',
        'ai_prompts_used',
        'market_access',
        'feature_access',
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
            'ai_access_enabled' => 'boolean',
            'ai_prompt_limit' => 'integer',
            'ai_prompts_used' => 'integer',
            'market_access' => 'array',
            'feature_access' => 'array',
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

            $attributes = $user->getAttributes();

            if (! array_key_exists('ai_access_enabled', $attributes)) {
                $user->ai_access_enabled = true;
            }

            if (! array_key_exists('ai_prompt_limit', $attributes) || $user->ai_prompt_limit === null) {
                $user->ai_prompt_limit = max(1, (int) config('ai.chat.default_prompt_limit', 50));
            }

            if (! array_key_exists('ai_prompts_used', $attributes) || $user->ai_prompts_used === null) {
                $user->ai_prompts_used = 0;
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

    /**
     * Market types a user can see, chart and search. Null means unrestricted (legacy/default).
     *
     * @return array<int, string>
     */
    public function allowedMarketTypes(): array
    {
        $all = MarketType::values();

        if ($this->isAdmin()) {
            return $all;
        }

        $stored = $this->market_access;

        if ($stored === null) {
            return $all;
        }

        if (! is_array($stored)) {
            return [];
        }

        $values = array_map('strval', array_filter($stored, 'is_scalar'));

        return array_values(array_intersect($all, $values));
    }

    public function canAccessMarketType(?string $marketType): bool
    {
        if ($marketType === null || $marketType === '') {
            return true;
        }

        return in_array($marketType, $this->allowedMarketTypes(), true);
    }

    /**
     * Special chart features (Levels, FVG, Blocks, Replay) a user can use. Null means unrestricted (legacy/default).
     *
     * @return array<int, string>
     */
    public function allowedFeatures(): array
    {
        $all = SpecialFeature::values();

        if ($this->isAdmin()) {
            return $all;
        }

        $stored = $this->feature_access;

        if ($stored === null) {
            return $all;
        }

        if (! is_array($stored)) {
            return [];
        }

        $values = array_map('strval', array_filter($stored, 'is_scalar'));

        return array_values(array_intersect($all, $values));
    }

    public function canAccessFeature(?string $feature): bool
    {
        if ($feature === null || $feature === '') {
            return true;
        }

        return in_array($feature, $this->allowedFeatures(), true);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function drawings(): HasMany
    {
        return $this->hasMany(ChartDrawing::class);
    }

    public function tradingAccounts(): HasMany
    {
        return $this->hasMany(TradingAccount::class);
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
