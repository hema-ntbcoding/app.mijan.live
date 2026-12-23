<?php

namespace App\Services\Datasets;

/**
 * Small deterministic PRNG (32-bit LCG) so the same seed always yields the same dataset.
 */
class SeededRandom
{
    private int $state;

    public function __construct(int $seed)
    {
        $this->state = ($seed & 0x7FFFFFFF) ?: 1;
    }

    public function nextInt(): int
    {
        $this->state = (int) ((1103515245 * $this->state + 12345) & 0x7FFFFFFF);

        return $this->state;
    }

    /**
     * Uniform float in [0, 1).
     */
    public function float(): float
    {
        return $this->nextInt() / 0x80000000;
    }

    public function between(float $min, float $max): float
    {
        return $min + $this->float() * ($max - $min);
    }

    /**
     * Standard normal via Box-Muller transform.
     */
    public function normal(): float
    {
        $u1 = max($this->float(), 1e-9);
        $u2 = $this->float();

        return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }
}
