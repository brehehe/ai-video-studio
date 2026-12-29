<?php

namespace App\Services\Animation;

use Illuminate\Support\Facades\Cache;

class HeavySlot
{
    public const KEY = 'animation:heavy-slot';

    private static function lock(string $owner)
    {
        return Cache::store('redis')->lock(self::KEY, (int) config('animation.heavy_slot_ttl', 180), $owner);
    }

    public static function tryAcquire(string $jobId): bool
    {
        try {
            return self::lock($jobId)->get();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function refresh(string $jobId): void
    {
        if (! self::lock($jobId)->refresh()) {
            throw new \RuntimeException('Kunci pekerjaan CPU kedaluwarsa. Lanjutkan dari tahap terakhir.');
        }
    }

    public static function release(string $jobId): void
    {
        self::lock($jobId)->release();
    }

    public static function busy(): bool
    {
        return self::lock('probe')->isLocked();
    }
}
