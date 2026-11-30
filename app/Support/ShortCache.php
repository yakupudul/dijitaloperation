<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * A read that many screens repeat within minutes (search numbers of the same addresses, whether an account has central
 * rows) kept for a short while. Tests read straight through, since they add rows between calls.
 */
final class ShortCache
{
    /**
     * @template T
     *
     * @param  callable(): T  $read
     * @return T
     */
    public static function remember(string $key, int $seconds, callable $read): mixed
    {
        if (app()->runningUnitTests()) {
            return $read();
        }

        return Cache::remember('short:'.$key, $seconds, $read);
    }
}
