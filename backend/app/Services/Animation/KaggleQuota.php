<?php

namespace App\Services\Animation;

use App\Models\AnimationKaggleRun;
use App\Models\AnimationSetting;
use Carbon\CarbonImmutable;

/**
 * Pelacak kuota Kaggle (±30 jam/minggu) untuk menghindari limit otomatis
 * dan kembali memakai Kaggle otomatis saat kuota tersedia lagi.
 */
class KaggleQuota
{
    private const SETTING = 'kaggle';

    public function state(): array
    {
        $cfg = (array) config('animation.kaggle', []);
        $st = (array) AnimationSetting::getValue(self::SETTING, []);
        $now = CarbonImmutable::now('UTC');
        $weekStart = $now->startOfWeek(CarbonImmutable::MONDAY);
        $reset = $st['week_start'] ?? null;
        $used = (int) ($st['used_seconds'] ?? 0);
        if (! $reset || CarbonImmutable::parse($reset, 'UTC')->lt($weekStart)) {
            $used = 0;
            $reset = $weekStart->toIso8601String();
        }
        $override = array_key_exists('enabled', $st) && $st['enabled'] !== null ? (bool) $st['enabled'] : null;
        $enabled = $override ?? (bool) ($cfg['enabled'] ?? false);
        $configured = ! empty($cfg['username']) && ! empty($cfg['key']) && ! empty($cfg['notebook']) && ! empty($cfg['dataset']);
        $limit = (int) ($cfg['weekly_limit_seconds'] ?? 108000);
        $reserve = (int) ($cfg['reserve_seconds'] ?? 900);
        $cooldown = isset($st['cooldown_until']) && $st['cooldown_until'] ? CarbonImmutable::parse($st['cooldown_until'], 'UTC') : null;
        $inCooldown = $cooldown !== null && $cooldown->gt($now);
        $remaining = max(0, $limit - $used);
        $available = $enabled && $configured && ! $inCooldown && ($remaining > $reserve);
        $reason = null;
        if (! $enabled) {
            $reason = 'Sakelar KAGGLE_ENABLED mati — semua tugas berjalan lokal.';
        } elseif (! $configured) {
            $reason = 'Kredensial/notebook Kaggle belum dikonfigurasi — berjalan lokal.';
        } elseif ($inCooldown) {
            $reason = 'Kuota Kaggle sedang dibatasi sampai ' . $cooldown->toIso8601String() . ' — otomatis kembali setelahnya.';
        } elseif (! $available) {
            $reason = 'Sisa kuota mingguan tidak cukup — berjalan lokal.';
        }

        return [
            'enabled' => $enabled,
            'configured' => $configured,
            'available' => $available,
            'in_cooldown' => $inCooldown,
            'cooldown_until' => $inCooldown ? $cooldown->toIso8601String() : null,
            'used_seconds' => $used,
            'limit_seconds' => $limit,
            'remaining_seconds' => $remaining,
            'reserve_seconds' => $reserve,
            'week_start' => $reset,
            'resets_at' => CarbonImmutable::parse($reset, 'UTC')->addWeek()->toIso8601String(),
            'last_error' => $st['last_error'] ?? null,
            'last_run_at' => $st['last_run_at'] ?? null,
            'reason' => $reason,
            'runs' => AnimationKaggleRun::query()->latest('created_at')->limit(5)->get()->toArray(),
        ];
    }

    public function setEnabled(bool $enabled): void
    {
        $st = (array) AnimationSetting::getValue(self::SETTING, []);
        $st['enabled'] = $enabled;
        AnimationSetting::putValue(self::SETTING, $st);
    }

    /** @return array{eligible:bool, reason:?string} */
    public function eligibility(): array
    {
        $s = $this->state();

        return ['eligible' => (bool) $s['available'], 'reason' => $s['reason']];
    }

    public function recordUsage(int $seconds): void
    {
        $now = CarbonImmutable::now('UTC');
        $weekStart = $now->startOfWeek(CarbonImmutable::MONDAY);
        $st = (array) AnimationSetting::getValue(self::SETTING, []);
        $reset = $st['week_start'] ?? null;
        $used = (int) ($st['used_seconds'] ?? 0);
        if (! $reset || CarbonImmutable::parse($reset, 'UTC')->lt($weekStart)) {
            $used = 0;
        }
        $st['week_start'] = $weekStart->toIso8601String();
        $st['used_seconds'] = $used + max(0, $seconds);
        $st['last_run_at'] = $now->toIso8601String();
        $st['last_error'] = null;
        AnimationSetting::putValue(self::SETTING, $st);
    }

    public function markLimited(string $reason, ?CarbonImmutable $until = null): void
    {
        $now = CarbonImmutable::now('UTC');
        $until ??= $now->startOfWeek(CarbonImmutable::MONDAY)->addWeek();
        $st = (array) AnimationSetting::getValue(self::SETTING, []);
        $st['cooldown_until'] = $until->toIso8601String();
        $st['last_error'] = mb_substr($reason, 0, 480);
        $st['week_start'] = $now->startOfWeek(CarbonImmutable::MONDAY)->toIso8601String();
        AnimationSetting::putValue(self::SETTING, $st);
    }

    public function recordFailure(string $reason): void
    {
        $st = (array) AnimationSetting::getValue(self::SETTING, []);
        $st['last_error'] = mb_substr($reason, 0, 480);
        AnimationSetting::putValue(self::SETTING, $st);
    }
}
