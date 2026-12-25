<?php

namespace App\Services\UserManagement;

use App\Enums\MarketType;
use App\Enums\SpecialFeature;
use App\Models\User;
use App\Services\Geo\TimezoneService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class UserService
{
    public const ROLES = ['admin', 'trader'];

    public const STATUSES = ['active', 'blocked', 'suspended'];

    /**
     * Visibility: admin sees trader accounts only.
     */
    protected function applyVisibility($query, ?User $actor = null)
    {
        $actor = $actor ?? auth()->user();

        if (! $actor || $actor->role !== 'admin') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('role', 'trader');
    }

    /**
     * Base query with visibility + search + status filters applied.
     */
    protected function filteredQuery(array $filters)
    {
        $query = $this->applyVisibility(User::query());

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('user_code', 'LIKE', "%{$search}%")
                    ->orWhere('username', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%")
                    ->orWhere('mobile', 'LIKE', "%{$search}%")
                    ->orWhere(DB::raw("CONCAT(first_name, ' ', COALESCE(last_name, ''))"), 'LIKE', "%{$search}%");
            });
        }

        if (! empty($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }

        return $query;
    }

    /**
     * Paginated trader list with search + status filters.
     */
    public function paginate(array $filters, int $perPage, string $pageName): LengthAwarePaginator
    {
        return $this->filteredQuery($filters)
            ->latest('id')
            ->paginate($perPage, ['*'], $pageName);
    }

    /**
     * All matching trader IDs (for "select all across pages").
     */
    public function matchingIds(array $filters): array
    {
        return $this->filteredQuery($filters)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Aggregated counts for dashboard widgets (unfiltered).
     */
    public function stats(): array
    {
        return $this->statsFor();
    }

    /**
     * Aggregated counts for filter-aware stat cards (traders table).
     */
    public function statsFor(array $filters = []): array
    {
        $row = $this->filteredQuery($filters)
            ->selectRaw("
            COUNT(*) as total,
            COALESCE(SUM(status = 'active'), 0) as active,
            COALESCE(SUM(status = 'blocked'), 0) as blocked,
            COALESCE(SUM(status = 'suspended'), 0) as suspended
        ")->first();

        return [
            'total' => (int) $row->total,
            'traders' => (int) $row->total,
            'active' => (int) $row->active,
            'blocked' => (int) $row->blocked,
            'suspended' => (int) $row->suspended,
            'new_today' => $this->filteredQuery($filters)->whereDate('created_at', today())->count(),
        ];
    }

    public function recentUsers(int $limit = 6)
    {
        return $this->applyVisibility(User::query())->latest('id')->limit($limit)->get();
    }

    /**
     * Create a new trader account (policy checked).
     */
    public function create(array $data, User $actor): User
    {
        Gate::forUser($actor)->authorize('create', User::class);

        return DB::transaction(function () use ($data, $actor) {
            return User::create([
                'first_name' => trim($data['first_name']),
                'last_name' => ! empty($data['last_name']) ? trim($data['last_name']) : null,
                'username' => strtolower(trim($data['username'])),
                'email' => strtolower(trim($data['email'])),
                'country_code' => $data['country_code'] ?? '+91',
                'mobile' => ! empty($data['mobile']) ? trim($data['mobile']) : null,
                'password' => $data['password'],
                'role' => 'trader',
                'created_by' => $actor->id,
                'timezone' => 'auto',
                'status' => $data['status'] ?? 'active',
                'status_reason' => ($data['status'] ?? 'active') !== 'active' && ! empty($data['status_reason']) ? trim($data['status_reason']) : null,
                'email_verified_at' => now(),
            ]);
        });
    }

    /**
     * Update an existing trader account (policy checked).
     */
    public function update(User $target, array $data, User $actor): User
    {
        Gate::forUser($actor)->authorize('update', $target);

        $payload = [
            'first_name' => trim($data['first_name']),
            'last_name' => ! empty($data['last_name']) ? trim($data['last_name']) : null,
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
            'country_code' => $data['country_code'] ?? $target->country_code,
            'mobile' => ! empty($data['mobile']) ? trim($data['mobile']) : null,
            'status' => $data['status'] ?? $target->status,
            'status_reason' => ($data['status'] ?? 'active') !== 'active' && ! empty($data['status_reason']) ? trim($data['status_reason']) : null,
        ];

        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        return DB::transaction(function () use ($target, $payload) {
            $target->update($payload);

            return $target->fresh();
        });
    }

    /**
     * Soft-delete a trader account (policy checked).
     */
    public function delete(User $target, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $target);

        if ($actor->id === $target->id) {
            throw ValidationException::withMessages(['general' => 'You cannot delete your own account.']);
        }

        DB::transaction(function () use ($target) {
            $target->delete();
        });
    }

    /**
     * Toggle the `can_login` permission for a trader.
     */
    public function toggleLoginAccess(User $target, User $actor): bool
    {
        Gate::forUser($actor)->authorize('update', $target);

        if ($actor->id === $target->id) {
            throw ValidationException::withMessages(['general' => 'You cannot change your own login access.']);
        }

        $permissions = $target->permissions ?? User::getDefaultPermissions($target->role);
        $permissions['can_login'] = ! (bool) ($permissions['can_login'] ?? true);

        $target->permissions = $permissions;
        $target->save();

        return $permissions['can_login'];
    }

    /**
     * Toggle the Trader Bot access flag for a trader.
     */
    public function toggleBotAccess(User $target, User $actor): bool
    {
        Gate::forUser($actor)->authorize('update', $target);

        $target->ai_access_enabled = ! (bool) $target->ai_access_enabled;
        $target->save();

        return (bool) $target->ai_access_enabled;
    }

    /**
     * Update the per-trader lifetime prompt quota.
     */
    public function updatePromptLimit(User $target, mixed $limit, User $actor): int
    {
        Gate::forUser($actor)->authorize('update', $target);

        $validator = validator(
            ['limit' => $limit],
            ['limit' => ['required', 'integer', 'min:1', 'max:'.max(1, (int) config('ai.chat.max_prompt_limit', 100000))]],
        );

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $target->ai_prompt_limit = (int) $validator->validated()['limit'];
        $target->save();

        return (int) $target->ai_prompt_limit;
    }

    /**
     * Replace the market types a trader is allowed to access. An empty list denies every market.
     *
     * @param  array<int, mixed>  $marketTypes
     * @return array<int, string>
     */
    public function updateMarketAccess(User $target, array $marketTypes, User $actor): array
    {
        Gate::forUser($actor)->authorize('update', $target);

        $selected = $this->validatedMarketTypes($marketTypes);

        $target->market_access = $selected;
        $target->save();

        return $selected;
    }

    /**
     * Replace the special chart features a trader can access. An empty list hides every special feature.
     *
     * @param  array<int, mixed>  $features
     * @return array<int, string>
     */
    public function updateFeatureAccess(User $target, array $features, User $actor): array
    {
        Gate::forUser($actor)->authorize('update', $target);

        $selected = $this->validatedFeatures($features);

        $target->feature_access = $selected;
        $target->save();

        return $selected;
    }

    /**
     * Replace both market-type access and special feature access atomically.
     *
     * @param  array<int, mixed>  $marketTypes
     * @param  array<int, mixed>  $features
     * @return array{markets: array<int, string>, features: array<int, string>}
     */
    public function updatePermissions(User $target, array $marketTypes, array $features, User $actor): array
    {
        Gate::forUser($actor)->authorize('update', $target);

        $markets = $this->validatedMarketTypes($marketTypes);
        $selectedFeatures = $this->validatedFeatures($features);

        $target->market_access = $markets;
        $target->feature_access = $selectedFeatures;
        $target->save();

        return ['markets' => $markets, 'features' => $selectedFeatures];
    }

    /**
     * @param  array<int, mixed>  $marketTypes
     * @return array<int, string>
     */
    protected function validatedMarketTypes(array $marketTypes): array
    {
        $allowed = MarketType::values();
        $submitted = [];

        foreach ($marketTypes as $marketType) {
            if (! is_string($marketType) || ! in_array($marketType, $allowed, true)) {
                throw ValidationException::withMessages(['market_access' => 'Invalid market type selected.']);
            }

            $submitted[] = $marketType;
        }

        return array_values(array_intersect($allowed, array_unique($submitted)));
    }

    /**
     * @param  array<int, mixed>  $features
     * @return array<int, string>
     */
    protected function validatedFeatures(array $features): array
    {
        $allowed = SpecialFeature::values();
        $submitted = [];

        foreach ($features as $feature) {
            if (! is_string($feature) || ! in_array($feature, $allowed, true)) {
                throw ValidationException::withMessages(['feature_access' => 'Invalid special feature selected.']);
            }

            $submitted[] = $feature;
        }

        return array_values(array_intersect($allowed, array_unique($submitted)));
    }

    /**
     * Bulk status update (policy filtered).
     */
    public function bulkUpdateStatus(array $ids, string $status, User $actor): int
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw ValidationException::withMessages(['general' => 'Invalid status value.']);
        }

        $users = User::query()->whereIn('id', array_map('intval', $ids))->get();
        $updated = 0;

        DB::transaction(function () use ($users, $status, $actor, &$updated) {
            foreach ($users as $user) {
                if ($user->id === $actor->id || ! Gate::forUser($actor)->allows('update', $user)) {
                    continue;
                }

                $user->status = $status;
                $user->status_reason = $status === 'active' ? null : 'Bulk action by '.$actor->full_name;
                $user->save();
                $updated++;
            }
        });

        return $updated;
    }

    /**
     * Bulk login permission update (policy filtered).
     */
    public function bulkUpdateLoginPermission(array $ids, bool $enable, User $actor): int
    {
        $users = User::query()->whereIn('id', array_map('intval', $ids))->get();
        $updated = 0;

        DB::transaction(function () use ($users, $enable, $actor, &$updated) {
            foreach ($users as $user) {
                if ($user->id === $actor->id || ! Gate::forUser($actor)->allows('update', $user)) {
                    continue;
                }

                $permissions = $user->permissions ?? User::getDefaultPermissions($user->role);
                $permissions['can_login'] = $enable;
                $user->permissions = $permissions;
                $user->save();
                $updated++;
            }
        });

        return $updated;
    }

    /**
     * Update own profile (self service for admin + trader).
     */
    public function updateOwnProfile(User $user, array $data): User
    {
        $payload = [
            'first_name' => trim($data['first_name']),
            'last_name' => ! empty($data['last_name']) ? trim($data['last_name']) : null,
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
        ];

        if (array_key_exists('country_code', $data) && ! empty($data['country_code'])) {
            $payload['country_code'] = $data['country_code'];
        }

        if (array_key_exists('mobile', $data)) {
            $payload['mobile'] = ! empty($data['mobile']) ? trim((string) $data['mobile']) : null;
        }

        if (array_key_exists('timezone', $data)) {
            $payload['timezone'] = TimezoneService::normalize($data['timezone'] ?? 'auto');
        }

        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        DB::transaction(function () use ($user, $payload) {
            $user->update($payload);
        });

        return $user->fresh();
    }

    /**
     * Change own password after verifying the current password.
     *
     * @throws ValidationException
     */
    public function updateOwnPassword(User $user, string $currentPassword, string $newPassword): User
    {
        if (! Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'The current password is incorrect.',
            ]);
        }

        DB::transaction(function () use ($user, $newPassword) {
            $user->update(['password' => $newPassword]);
        });

        return $user->fresh();
    }
}
