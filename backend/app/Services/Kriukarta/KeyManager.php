<?php

namespace App\Services\Kriukarta;

use App\Models\KkKey;
use App\Models\KkKeyVoice;
use App\Models\KkPool;
use App\Models\KkSnapshot;
use App\Models\KkVoice;
use App\Support\KriukartaContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KeyManager
{
    public function __construct(private readonly SecretVault $vault) {}

    public function addKey(array $data, ?string $teamId = null): KkKey
    {
        $teamId ??= KriukartaContext::teamId();
        $token = trim((string) ($data['token'] ?? ''));
        if (strlen($token) < 12 || strlen($token) > 512 || preg_match('/[\s\x00-\x1f]/', $token)) {
            throw ValidationException::withMessages(['token' => 'Format API key tidak valid.']);
        }
        $fp = $this->vault->fingerprint($token);
        if (KkKey::withTrashed()->where('team_id', $teamId)->where('hmac_fingerprint', $fp)->exists()) {
            throw ValidationException::withMessages(['token' => 'API key ini sudah terdaftar.']);
        }
        $id = (string) Str::uuid7();
        $key = KkKey::query()->create([
            'id' => $id,
            'team_id' => $teamId,
            'label' => trim((string) $data['label']),
            'ciphertext' => $this->vault->encrypt($token, $id),
            'kek_version' => 'v1',
            'hmac_fingerprint' => $fp,
            'masked_suffix' => SecretVault::suffix($token),
            'purpose' => (string) ($data['purpose'] ?? 'production'),
            'environment' => (string) ($data['environment'] ?? 'production'),
            'priority' => (int) ($data['priority'] ?? 10),
            'service_account_user_id' => $data['service_account_user_id'] ?? null,
            'provider_key_id' => $data['provider_key_id'] ?? null,
            'enabled' => (bool) ($data['enabled'] ?? true),
            'status' => 'pending_verification',
            'internal_cap' => isset($data['internal_cap']) && $data['internal_cap'] !== '' ? (float) $data['internal_cap'] : null,
            'allowed_permissions' => [],
            'capabilities' => [],
        ]);
        KriukartaAudit::event(null, 'admin.key_added', null, ['key_id' => $key->id, 'label' => $key->label, 'suffix' => $key->masked_suffix]);

        return $key;
    }

    public function token(KkKey $key): string
    {
        return $this->vault->decrypt((string) $key->ciphertext, (string) $key->id);
    }

    public function client(KkKey $key): ElevenLabsClient
    {
        return new ElevenLabsClient($this->token($key));
    }

    public function updatePolicy(KkKey $key, array $data): KkKey
    {
        $allowed = array_intersect_key($data, array_flip(['label', 'priority', 'enabled', 'internal_cap', 'purpose', 'environment', 'cooldown_until']));
        if (array_key_exists('internal_cap', $allowed)) {
            $allowed['internal_cap'] = $allowed['internal_cap'] === null || $allowed['internal_cap'] === '' ? null : max(0, (float) $allowed['internal_cap']);
            if ($allowed['internal_cap'] !== null && $allowed['internal_cap'] < 1) {
                throw ValidationException::withMessages(['internal_cap' => 'Plafon lokal minimal 1 kredit.']);
            }
        }
        if (isset($allowed['priority'])) {
            $allowed['priority'] = max(1, (int) $allowed['priority']);
        }
        if (isset($allowed['cooldown_until'])) {
            $allowed['cooldown_until'] = $allowed['cooldown_until'] ? Carbon::parse($allowed['cooldown_until']) : null;
        }
        $key->forceFill($allowed)->save();
        KriukartaAudit::event(null, 'admin.key_updated', null, ['key_id' => $key->id, 'fields' => array_keys($allowed)]);

        return $key->fresh();
    }

    public function disable(KkKey $key): KkKey
    {
        $key->forceFill(['enabled' => false, 'status' => 'disabled'])->save();
        KriukartaAudit::event(null, 'admin.key_disabled', null, ['key_id' => $key->id]);

        return $key->fresh();
    }

    public function rotate(KkKey $key, string $newToken): KkKey
    {
        $newToken = trim($newToken);
        if (strlen($newToken) < 12 || strlen($newToken) > 512 || preg_match('/[\s\x00-\x1f]/', $newToken)) {
            throw ValidationException::withMessages(['token' => 'Format API key baru tidak valid.']);
        }
        $fp = $this->vault->fingerprint($newToken);
        if (KkKey::withTrashed()->where('team_id', $key->team_id)->where('hmac_fingerprint', $fp)->where('id', '!=', $key->id)->exists()) {
            throw ValidationException::withMessages(['token' => 'API key baru sudah terdaftar pada key lain.']);
        }
        // Read-only verification of the new secret before replacing the stored ciphertext.
        try {
            $client = new ElevenLabsClient($newToken);
            $inspect = $client->inspect((string) $key->service_account_user_id, (string) $key->provider_key_id);
        } catch (ElevenLabsException $e) {
            throw ValidationException::withMessages(['token' => 'Verifikasi baca-saja key baru gagal: '.$e->errorCode]);
        }
        DB::transaction(function () use ($key, $newToken, $fp, $inspect): void {
            $key->forceFill([
                'ciphertext' => $this->vault->encrypt($newToken, (string) $key->id),
                'hmac_fingerprint' => $fp,
                'masked_suffix' => SecretVault::suffix($newToken),
                'status' => 'pending_verification',
                'problem' => null,
                'sync_at' => null,
                'enabled' => true,
            ])->save();
        });
        $this->applyInspect($key->fresh(), $inspect);
        KriukartaAudit::event(null, 'admin.key_rotated', null, ['key_id' => $key->id, 'suffix' => $key->masked_suffix]);

        return $key->fresh();
    }

    public function syncKey(KkKey $key): KkKey
    {
        try {
            $inspect = $this->client($key)->inspect((string) $key->service_account_user_id, (string) $key->provider_key_id);
        } catch (ElevenLabsException $e) {
            $problem = $e->errorCode;
            $updates = ['problem' => $problem, 'status' => $e->httpStatus === 401 ? 'auth_failed' : 'pending_verification'];
            if ($e->httpStatus === 401) {
                $updates['enabled'] = false;
            }
            $key->forceFill($updates)->save();
            throw $e;
        }

        return $this->applyInspect($key, $inspect);
    }

    public function applyInspect(KkKey $key, array $inspect): KkKey
    {
        $teamId = (string) $key->team_id;
        return DB::transaction(function () use ($key, $inspect, $teamId) {
            $pool = KkPool::query()->firstOrNew([
                'team_id' => $teamId,
                'provider_workspace_id' => (string) $inspect['pool'],
            ]);
            if (! $pool->exists) {
                $pool->id = (string) Str::uuid7();
                $pool->billing_scope = $inspect['pool'];
                $pool->unit = 'credits';
            }
            $resetAt = isset($inspect['reset']) && is_numeric($inspect['reset']) && (int) $inspect['reset'] > 0
                ? Carbon::createFromTimestampUTC((int) $inspect['reset']) : null;
            $planStatus = (string) ($inspect['plan_status'] ?? '');
            $poolActive = ($inspect['plan_limit'] !== null && $inspect['plan_used'] !== null && $inspect['left'] !== null && $inspect['model'] !== null && $planStatus !== 'disabled');
            $pool->fill([
                'tier' => $inspect['plan'] ?? null,
                'plan_limit' => $inspect['plan_limit'],
                'plan_used' => $inspect['plan_used'],
                'reset_at' => $resetAt,
                'sync_at' => now(),
                'status' => $poolActive ? 'active' : 'pending_verification',
                'meta' => array_merge((array) ($pool->meta ?? []), [
                    'model' => $inspect['model'],
                    'rate' => $inspect['rate'],
                    'maximum' => $inspect['maximum'],
                    'left' => $inspect['left'],
                    'plan_status' => $planStatus,
                    'capabilities' => $inspect['capabilities'],
                ]),
            ])->save();

            KkSnapshot::query()->create([
                'team_id' => $teamId,
                'pool_id' => $pool->id,
                'key_id' => null,
                'observed_at' => now(),
                'scope' => 'pool',
                'unit' => 'credits',
                'source' => 'provider_subscription',
                'limit_kind' => 'package',
                'observed_limit' => $inspect['plan_limit'],
                'observed_usage' => $inspect['plan_used'],
                'reset_at' => $resetAt,
                'period_id' => $resetAt ? $resetAt->utc()->format('Y-m-d') : now()->utc()->format('Y-m'),
                'sanitized' => [
                    'workspace' => $inspect['pool'],
                    'tier' => $inspect['plan'] ?? null,
                    'status' => $planStatus,
                    'model' => $inspect['model'],
                    'rate' => $inspect['rate'],
                    'maximum' => $inspect['maximum'],
                    'capabilities' => $inspect['capabilities'],
                ],
            ]);
            app(BudgetLedger::class)->markPoolReflected($pool);

            $detail = $inspect['detail'] ?? null;
            $problem = null;
            $status = 'active';
            if ($inspect['model'] === null) {
                $problem = 'MODEL_NOT_AVAILABLE';
                $status = 'pending_verification';
            } elseif ($inspect['left'] === null) {
                $problem = 'PLAN_UNKNOWN';
                $status = 'pending_verification';
            }
            if (is_array($detail) && ($detail['disabled'] ?? false)) {
                $status = 'disabled';
                $problem = 'KEY_DISABLED_AT_PROVIDER';
            } elseif (is_array($detail) && ($detail['conflict'] ?? false)) {
                $problem = 'PROVIDER_METER_CONFLICT';
            }
            $updates = [
                'pool_id' => $pool->id,
                'status' => $status,
                'problem' => $problem,
                'sync_at' => now(),
                'capabilities' => $inspect['capabilities'] ?? [],
                'own_limit' => is_array($detail) ? $detail['limit'] : null,
                'own_used' => is_array($detail) ? $detail['usage'] : null,
                'allowed_permissions' => is_array($detail) ? ($detail['permissions'] ?? []) : [],
                'expires_at' => is_array($detail) && ! empty($detail['expires_at_unix'])
                    ? Carbon::createFromTimestampUTC((int) $detail['expires_at_unix']) : null,
            ];
            if (is_array($detail) && ($detail['disabled'] ?? false)) {
                $updates['enabled'] = false;
            }
            $key->forceFill($updates)->save();
            if (is_array($detail)) {
                KkSnapshot::query()->create([
                    'team_id' => $teamId,
                    'pool_id' => $pool->id,
                    'key_id' => $key->id,
                    'observed_at' => now(),
                    'scope' => 'key',
                    'unit' => 'credits',
                    'source' => 'provider_key',
                    'limit_kind' => (string) ($detail['kind'] ?? 'unknown'),
                    'observed_limit' => $detail['limit'] ?? null,
                    'observed_usage' => $detail['usage'] ?? null,
                    'reset_at' => $resetAt,
                    'period_id' => $resetAt ? $resetAt->utc()->format('Y-m-d') : now()->utc()->format('Y-m'),
                    'sanitized' => [
                        'limit_kind' => $detail['kind'] ?? 'unknown',
                        'conflict' => (bool) ($detail['conflict'] ?? false),
                        'disabled' => (bool) ($detail['disabled'] ?? false),
                        'permissions' => array_values(array_filter((array) ($detail['permissions'] ?? []), 'is_string')),
                    ],
                ]);
            }

            return $key->fresh();
        });
    }

    public function syncVoices(KkKey $key): array
    {
        if ($key->status === 'pending_verification' || $key->pool_id === null) {
            $key = $this->syncKey($key);
        }
        $pool = KkPool::query()->findOrFail($key->pool_id);
        try {
            $voices = $this->client($key)->voices();
        } catch (ElevenLabsException $e) {
            $updates = ['problem' => $e->errorCode];
            if ($e->httpStatus === 401) {
                $updates['enabled'] = false;
                $updates['status'] = 'auth_failed';
            }
            $key->forceFill($updates)->save();
            throw $e;
        }
        $now = now();
        $count = 0;
        foreach ($voices as $v) {
            $row = KkVoice::query()->updateOrCreate(
                ['pool_id' => $pool->id, 'voice_id' => (string) $v['voice_id']],
                [
                    'team_id' => $key->team_id,
                    'name' => (string) ($v['name'] ?? $v['voice_id']),
                    'attributes' => [
                        'labels' => $v['labels'] ?? [],
                        'gender' => $v['gender'] ?? null,
                        'age' => $v['age'] ?? null,
                        'language' => $v['language'] ?? null,
                        'verified_languages' => $v['verified_languages'] ?? [],
                        'preview_url' => $v['preview_url'] ?? null,
                        'category' => $v['category'] ?? null,
                        'description' => $v['description'] ?? null,
                        'is_legacy' => (bool) ($v['is_legacy'] ?? false),
                        'add_blocked_reason' => $v['add_blocked_reason'] ?? null,
                        'tier' => $v['tier'] ?? null,
                        'rate' => $v['rate'] ?? null,
                        'free_users_allowed' => $v['free_users_allowed'] ?? null,
                        'account' => true,
                    ],
                    'access_status' => 'accessible',
                    'last_seen' => $now,
                ],
            );
            KkKeyVoice::query()->updateOrCreate(
                ['key_id' => $key->id, 'voice_row_id' => $row->id],
                ['team_id' => $key->team_id, 'pool_id' => $pool->id, 'status' => 'accessible', 'checked_at' => $now],
            );
            $count++;
        }
        $caps = (array) ($key->capabilities ?? []);
        $caps['voices_read'] = true;
        $caps['voices_synced_at'] = $now->toIso8601String();
        $key->forceFill(['capabilities' => $caps, 'problem' => null])->save();
        KriukartaAudit::event(null, 'admin.voices_synced', null, ['key_id' => $key->id, 'voices' => $count, 'pool_id' => $pool->id]);

        return ['key_id' => $key->id, 'pool_id' => $pool->id, 'voices' => $count];
    }

    /** @return array<int,array<string,mixed>> */
    public function syncTeamVoices(string $teamId): array
    {
        $out = [];
        $pools = KkPool::query()->where('team_id', $teamId)->get();
        foreach ($pools as $pool) {
            $keys = KkKey::query()->where('team_id', $teamId)->where('pool_id', $pool->id)
                ->where('enabled', true)->whereNull('deleted_at')->orderBy('priority')->orderBy('id')->get();
            $chosen = null;
            foreach ($keys as $k) {
                if ($k->status === 'active') {
                    $chosen = $k;
                    break;
                }
            }
            if (! $chosen) {
                continue;
            }
            try {
                $out[] = $this->syncVoices($chosen);
            } catch (ElevenLabsException $e) {
                $out[] = ['key_id' => $chosen->id, 'pool_id' => $pool->id, 'error' => $e->errorCode];
            }
        }

        return $out;
    }
}
