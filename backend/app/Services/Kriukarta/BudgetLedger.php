<?php

namespace App\Services\Kriukarta;

use App\Models\KkKey;
use App\Models\KkPool;
use App\Models\KkReservation;
use App\Models\KkSnapshot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BudgetLedger
{
    public const HOLD_STATES = ['pending', 'reserved', 'sent', 'ambiguous'];

    public function estimate(int $characters, float $rate, ?float $margin = null): float
    {
        if ($characters <= 0 || $rate <= 0) {
            return 0.0;
        }
        $margin ??= (float) config('kriukarta.cost_margin', 0.10);
        $raw = $characters * $rate * (1 + max(0, $margin));

        return (float) max(1, ceil($raw));
    }

    public function periodId(KkPool $pool): string
    {
        if ($pool->reset_at) {
            return $pool->reset_at->utc()->format('Y-m-d');
        }

        return now()->utc()->format('Y-m');
    }

    public function isFresh(KkPool $pool): bool
    {
        if (! $pool->sync_at) {
            return false;
        }

        return $pool->sync_at->greaterThanOrEqualTo(now()->subSeconds((int) config('kriukarta.quota_fresh_seconds', 60)));
    }

    private function held(string $teamId, string $poolId, ?string $keyId, string $periodId): float
    {
        $q = KkReservation::query()->where('team_id', $teamId)->where('pool_id', $poolId)
            ->where('period_id', $periodId)->whereIn('state', self::HOLD_STATES);
        if ($keyId !== null) {
            $q->where('key_id', $keyId);
        }

        return (float) $q->selectRaw('coalesce(sum(coalesce(actual, estimated)), 0) as total')->value('total');
    }

    private function confirmedUnreflected(string $teamId, string $poolId, ?string $keyId, string $periodId): float
    {
        $q = KkReservation::query()->where('team_id', $teamId)->where('pool_id', $poolId)
            ->where('period_id', $periodId)->where('state', 'confirmed')->whereNull('reflected_at');
        if ($keyId !== null) {
            $q->where('key_id', $keyId);
        }

        return (float) $q->selectRaw('coalesce(sum(coalesce(actual, estimated)), 0) as total')->value('total');
    }

    private function localConfirmed(string $teamId, string $poolId, string $keyId, string $periodId): float
    {
        return (float) KkReservation::query()->where('team_id', $teamId)->where('pool_id', $poolId)
            ->where('key_id', $keyId)->where('period_id', $periodId)->where('state', 'confirmed')
            ->selectRaw('coalesce(sum(coalesce(actual, estimated)), 0) as total')->value('total');
    }

    public function availability(KkKey $key, ?string $periodId = null): array
    {
        $key->loadMissing('pool');
        $pool = $key->pool;
        $teamId = (string) $key->team_id;
        if (! $pool) {
            return [
                'available' => null, 'pool_available' => null, 'provider_key_available' => null,
                'local_available' => null, 'period_id' => $periodId, 'fresh' => false, 'unknown' => true,
            ];
        }
        $periodId ??= $this->periodId($pool);
        $fresh = $this->isFresh($pool);
        $heldPool = $this->held($teamId, $pool->id, null, $periodId);
        $heldKey = $this->held($teamId, $pool->id, $key->id, $periodId);
        $deltaPool = $this->confirmedUnreflected($teamId, $pool->id, null, $periodId);
        $deltaKey = $this->confirmedUnreflected($teamId, $pool->id, $key->id, $periodId);

        $poolAvailable = null;
        if ($pool->plan_limit !== null && $pool->plan_used !== null) {
            $poolAvailable = max(0.0, (float) $pool->plan_limit - (float) $pool->plan_used - $heldPool - $deltaPool - (float) $pool->safety_floor);
        }

        $providerKey = null;
        if ($key->own_limit !== null && $key->own_used !== null) {
            $providerKey = max(0.0, (float) $key->own_limit - (float) $key->own_used - $heldKey - $deltaKey);
        }

        $local = null;
        if ($key->internal_cap !== null) {
            $localUsed = $this->localConfirmed($teamId, $pool->id, $key->id, $periodId);
            $local = max(0.0, (float) $key->internal_cap - $localUsed - $heldKey);
        }

        $unknown = false;
        $parts = [];
        if ($poolAvailable === null) {
            $unknown = true;
        } else {
            $parts[] = $poolAvailable;
        }
        if ($providerKey !== null) {
            $parts[] = $providerKey;
        }
        if ($local !== null) {
            $parts[] = $local;
        }
        if ($providerKey === null && $local === null) {
            $unknown = true;
        }
        $available = $unknown || ! $parts ? null : max(0.0, min($parts));

        return [
            'available' => $available,
            'pool_available' => $poolAvailable,
            'provider_key_available' => $providerKey,
            'local_available' => $local,
            'period_id' => $periodId,
            'fresh' => $fresh,
            'unknown' => $unknown,
            'sources' => [
                'pool' => $pool->sync_at?->toIso8601String(),
                'key' => $key->sync_at?->toIso8601String(),
            ],
        ];
    }

    public function reserve(
        KkKey $key,
        float $estimated,
        string $operationId,
        string $purpose = 'production',
        ?string $revisionId = null,
        ?string $segmentId = null,
        ?string $periodId = null,
    ): KkReservation {
        if ($estimated < 0 || ! is_finite($estimated)) {
            throw new BudgetException('ESTIMATE_INVALID');
        }
        $teamId = (string) $key->team_id;
        return DB::transaction(function () use ($key, $estimated, $operationId, $purpose, $revisionId, $segmentId, $periodId, $teamId) {
            $existing = KkReservation::query()->where('team_id', $teamId)->where('operation_id', $operationId)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $pool = KkPool::query()->where('team_id', $teamId)->where('id', $key->pool_id)->lockForUpdate()->first();
            if (! $pool) {
                throw new BudgetException('POOL_NOT_READY');
            }
            $freshKey = KkKey::withTrashed()->where('team_id', $teamId)->where('id', $key->id)->lockForUpdate()->first();
            if (! $freshKey || $freshKey->trashed() || ! $freshKey->enabled || $freshKey->status !== 'active' || $freshKey->pool_id !== $pool->id) {
                throw new BudgetException('KEY_NOT_READY');
            }
            if ($freshKey->cooldown_until && $freshKey->cooldown_until->isFuture()) {
                throw new BudgetException('KEY_COOLDOWN');
            }
            if ($freshKey->expires_at && $freshKey->expires_at->isPast()) {
                throw new BudgetException('KEY_EXPIRED');
            }
            $period = $periodId ?? $this->periodId($pool);
            $avail = $this->availability($freshKey, $period);
            if (! $this->isFresh($pool)) {
                throw new BudgetException('SNAPSHOT_STALE');
            }
            if ($avail['unknown'] || $avail['available'] === null) {
                throw new BudgetException('QUOTA_UNKNOWN');
            }
            if ($estimated > $avail['available'] + 1e-9) {
                throw new BudgetException('QUOTA_INSUFFICIENT');
            }
            return KkReservation::query()->create([
                'team_id' => $teamId,
                'pool_id' => $pool->id,
                'key_id' => $freshKey->id,
                'revision_id' => $revisionId,
                'segment_id' => $segmentId,
                'operation_id' => $operationId,
                'purpose' => $purpose,
                'period_id' => $period,
                'estimated' => $estimated,
                'actual' => null,
                'unit' => $pool->unit,
                'state' => 'reserved',
            ]);
        });
    }

    public function transition(KkReservation $reservation, string $to, ?float $actual = null, ?string $errorCode = null): KkReservation
    {
        return DB::transaction(function () use ($reservation, $to, $actual, $errorCode) {
            $r = KkReservation::query()->where('id', $reservation->id)->lockForUpdate()->firstOrFail();
            if ($r->state === $to) {
                return $r;
            }
            $allowed = [
                'pending' => ['reserved', 'rejected', 'released', 'sent'],
                'reserved' => ['sent', 'rejected', 'released', 'confirmed'],
                'sent' => ['confirmed', 'rejected', 'ambiguous'],
                'ambiguous' => ['confirmed', 'rejected'],
                'confirmed' => [],
                'rejected' => [],
                'released' => [],
            ];
            if (! in_array($to, $allowed[$r->state] ?? [], true)) {
                throw new BudgetException('STATE_INVALID');
            }
            $updates = ['state' => $to];
            if ($to === 'confirmed') {
                $updates['actual'] = $actual !== null ? $actual : (float) $r->estimated;
                $updates['reflected_at'] = null;
            } elseif ($to === 'rejected' || $to === 'released') {
                $updates['actual'] = $actual !== null ? max(0, $actual) : 0.0;
            } elseif ($actual !== null) {
                $updates['actual'] = $actual;
            }
            $r->forceFill($updates)->save();

            return $r->fresh();
        });
    }

    public function markPoolReflected(KkPool $pool): int
    {
        return KkReservation::query()->where('team_id', $pool->team_id)->where('pool_id', $pool->id)
            ->where('state', 'confirmed')->whereNull('reflected_at')
            ->update(['reflected_at' => now()]);
    }

    public function overview(string $teamId): array
    {
        $pools = KkPool::query()->where('team_id', $teamId)->orderBy('created_at')->get();
        $keys = KkKey::query()->where('team_id', $teamId)->with('pool')->orderBy('priority')->orderBy('id')->get();
        $keyRows = $keys->map(function (KkKey $k) {
            $a = $this->availability($k);
            return [
                'id' => $k->id,
                'label' => $k->label,
                'masked_suffix' => $k->masked_suffix,
                'environment' => $k->environment,
                'priority' => $k->priority,
                'enabled' => $k->enabled,
                'status' => $k->status,
                'problem' => $k->problem,
                'pool_id' => $k->pool_id,
                'workspace' => $k->pool?->provider_workspace_id,
                'own_limit' => $k->own_limit,
                'own_used' => $k->own_used,
                'internal_cap' => $k->internal_cap,
                'availability' => $a,
                'sync_at' => $k->sync_at?->toIso8601String(),
            ];
        })->all();
        $reservations = KkReservation::query()->where('team_id', $teamId)->orderByDesc('created_at')->limit(50)->get()->map(fn ($r) => [
            'id' => $r->id, 'key_id' => $r->key_id, 'pool_id' => $r->pool_id, 'revision_id' => $r->revision_id,
            'segment_id' => $r->segment_id, 'purpose' => $r->purpose, 'state' => $r->state,
            'estimated' => $r->estimated, 'actual' => $r->actual, 'unit' => $r->unit, 'period_id' => $r->period_id,
            'operation_id' => $r->operation_id, 'created_at' => $r->created_at?->toIso8601String(),
            'reflected_at' => $r->reflected_at?->toIso8601String(),
        ])->all();
        $poolRows = $pools->map(function (KkPool $p) use ($teamId) {
            $period = $this->periodId($p);
            $held = $this->held($teamId, $p->id, null, $period);
            $ambiguous = KkReservation::query()->where('team_id', $teamId)->where('pool_id', $p->id)
                ->where('state', 'ambiguous')->sum('estimated');
            $remaining = ($p->plan_limit !== null && $p->plan_used !== null)
                ? max(0, (float) $p->plan_limit - (float) $p->plan_used - (float) $p->safety_floor) : null;
            return [
                'id' => $p->id, 'workspace' => $p->provider_workspace_id, 'billing_scope' => $p->billing_scope,
                'tier' => $p->tier, 'unit' => $p->unit, 'plan_limit' => $p->plan_limit, 'plan_used' => $p->plan_used,
                'safety_floor' => $p->safety_floor, 'remaining' => $remaining, 'reset_at' => $p->reset_at?->toIso8601String(),
                'sync_at' => $p->sync_at?->toIso8601String(), 'status' => $p->status, 'fresh' => $this->isFresh($p),
                'held' => $held, 'ambiguous' => (float) $ambiguous, 'period_id' => $period, 'meta' => $p->meta,
                'safety_floor_ratio' => ($p->plan_limit && $p->plan_used !== null && $p->plan_limit > 0)
                    ? (float) $p->plan_used / (float) $p->plan_limit : null,
            ];
        })->all();
        $snapshots = KkSnapshot::query()->where('team_id', $teamId)->orderByDesc('observed_at')->limit(30)->get()->map(fn ($s) => [
            'id' => $s->id, 'pool_id' => $s->pool_id, 'key_id' => $s->key_id, 'observed_at' => $s->observed_at?->toIso8601String(),
            'scope' => $s->scope, 'source' => $s->source, 'limit_kind' => $s->limit_kind,
            'observed_limit' => $s->observed_limit, 'observed_usage' => $s->observed_usage,
            'reset_at' => $s->reset_at?->toIso8601String(), 'sanitized' => $s->sanitized,
        ])->all();

        return ['pools' => $poolRows, 'keys' => $keyRows, 'reservations' => $reservations, 'snapshots' => $snapshots];
    }
}
