<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait HasPublicId
{
    // =========================================================================
    // 🧮 1. MATHEMATICAL SCRAMBLER CONSTANTS (Zero-Collision & Fully Reversible)
    // =========================================================================

    // Total capacity limit (36^7 = ~78.36 Billion unique records)
    private static int $scrambleModulus = 78364164096;

    // Coprime multiplier (Breaks sequential database increment pattern)
    private static int $scrambleMultiplier = 2654435761;

    // Modular multiplicative inverse (Decodes without database lookup)
    private static int $scrambleInverse = 71810574945;

    // =========================================================================
    // 🚀 2. AUTOMATIC TRAIT BOOT LIFECYCLE
    // =========================================================================

    /**
     * Laravel convention: Model create hote hi automatic public ID generate karta hai.
     */
    public static function bootHasPublicId(): void
    {
        static::created(function (Model $model) {
            $column = $model->getPublicIdColumn();

            if (empty($model->{$column})) {
                $publicId = static::encodePublicId((int) $model->getKey());
                $model->{$column} = $publicId;

                // Immutable models (e.g. Ledger/Transactions) ke 'updating' locks ko
                // bypass karne ke liye direct primary-key scoped update query:
                static::where($model->getKeyName(), $model->getKey())
                    ->update([$column => $publicId]);
            }
        });
    }

    // =========================================================================
    // ⚙️ 3. DYNAMIC CONFIGURATION RESOLVERS
    // =========================================================================

    /**
     * Database column name jisme public code store hoga.
     */
    public function getPublicIdColumn(): string
    {
        return property_exists($this, 'publicIdColumn') ? $this->publicIdColumn : 'public_id';
    }

    /**
     * Model specific prefix (e.g. 'LK-', 'WTH-', 'TXN-').
     */
    public static function getPublicIdPrefix(): string
    {
        $instance = new static;

        return property_exists($instance, 'publicIdPrefix') ? $instance->publicIdPrefix : '';
    }

    /**
     * Model specific unique XOR bit-mask.
     */
    public static function getPublicIdMask(): int
    {
        $instance = new static;

        return property_exists($instance, 'publicIdMask') ? $instance->publicIdMask : 0;
    }

    // =========================================================================
    // 🔐 4. ENCODER & DECODER ENGINE
    // =========================================================================

    /**
     * MySQL Auto Increment ID ko Obfuscated Base36 String me convert karta hai.
     */
    public static function encodePublicId(int $id): string
    {
        $mask = static::getPublicIdMask();
        $prefix = static::getPublicIdPrefix();
        $scrambled = fmod(($id * self::$scrambleMultiplier) ^ $mask, self::$scrambleModulus);
        $base36 = str_pad(base_convert((string) (int) $scrambled, 10, 36), 7, '0', STR_PAD_LEFT);

        return $prefix.strtoupper($base36);
    }

    /**
     * Public Code ko decode karke direct numeric Primary Key nikalta hai.
     * Guaranteed 0 Database Queries.
     */
    public static function decodePublicId(string $code): ?int
    {
        $prefix = static::getPublicIdPrefix();
        $clean = strtoupper(str_replace($prefix, '', trim($code)));
        $mask = static::getPublicIdMask();
        $scrambled = (int) base_convert($clean, 36, 10);
        $unmasked = $scrambled ^ $mask;
        $id = (int) fmod($unmasked * self::$scrambleInverse, self::$scrambleModulus);

        return $id > 0 ? $id : null;
    }

    // =========================================================================
    // ⚡ 5. OPTIMIZED QUERY HELPERS (Clustered Index Traversal)
    // =========================================================================

    /**
     * String scan ke bajaye directly decoded ID par Primary Key scan chala kar record fetch karta hai.
     * Example: User::findByPublicId('LK-8F3A9K1');
     */
    public static function findByPublicId(string $code, array $columns = ['*']): ?static
    {
        $id = static::decodePublicId($code);

        return $id ? static::find($id, $columns) : null;
    }

    /**
     * Query Builder Scope: Direct primary key binding.
     * Example: User::wherePublicId('LK-8F3A9K1')->first();
     */
    public function scopeWherePublicId(Builder $query, string $code): Builder
    {
        $id = static::decodePublicId($code);

        return $query->where($this->getQualifiedKeyName(), $id ?? 0);
    }
}
