<?php

namespace App\Services\Kriukarta;

use App\Models\KkKey;
use App\Models\KkKeyVoice;
use App\Models\KkPool;
use App\Models\KkRequest;
use App\Models\KkReservation;
use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Models\KkVoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class TtsSynthesisService
{
    public function __construct(
        private readonly KriukartaSettings $settings,
        private readonly KeyManager $keys,
        private readonly BudgetLedger $ledger,
        private readonly LocalTts $localTts,
    ) {}

    public function cacheKey(string $teamId, array $voice, string $spokenText): string
    {
        $settings = (array) ($voice['settings'] ?? []);
        ksort($settings);
        $payload = [
            'tenant' => $teamId,
            'provider' => $voice['provider'] ?? 'elevenlabs',
            'workspace' => $voice['workspace'] ?? null,
            'voice_id' => $voice['voice_id'] ?? null,
            'role_slug' => $voice['role_slug'] ?? null,
            'cast_version' => $voice['cast_version'] ?? null,
            'model_id' => $voice['model_id'] ?? null,
            'settings' => $settings,
            'text' => $spokenText,
            'format' => $voice['provider'] === 'local' ? 'wav_48000_mono' : config('kriukarta.tts.format', 'mp3_44100_128'),
            'catalog' => config('kriukarta.catalog_version'),
        ];

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function cacheAbs(string $teamId, string $suffix): string
    {
        return KriukartaPaths::cacheDir('tts/'.$teamId).'/'.$suffix;
    }

    public function readCache(string $teamId, string $cacheKey): ?array
    {
        $wav = $this->cacheAbs($teamId, $cacheKey.'.wav');
        $json = $this->cacheAbs($teamId, $cacheKey.'.json');
        if (! is_file($wav) || ! is_file($json)) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($json), true);
        if (! is_array($meta) || ($meta['status'] ?? '') !== 'ready') {
            return null;
        }
        $meta['path'] = 'cache/tts/'.$teamId.'/'.$cacheKey.'.wav';
        $meta['cache_hit'] = true;
        $meta['cache_key'] = $cacheKey;

        return $meta;
    }

    /**
     * @param array<string,mixed> $voice
     * @return array<string,mixed>
     */
    public function synthesize(KkRevision $revision, KkSegment $segment, array $voice): array
    {
        $teamId = (string) $revision->team_id;
        $cacheKey = $this->cacheKey($teamId, $voice, (string) $segment->spoken_text);
        $cached = $this->readCache($teamId, $cacheKey);
        if ($cached !== null) {
            return $cached;
        }
        if (($voice['provider'] ?? 'elevenlabs') === 'local') {
            return $this->synthesizeLocal($teamId, $segment, $voice, $cacheKey);
        }

        return $this->synthesizeElevenLabs($revision, $segment, $voice, $cacheKey);
    }

    private function writeMetadata(string $teamId, string $cacheKey, array $meta): void
    {
        $dir = KriukartaPaths::cacheDir('tts/'.$teamId);
        $jsonTmp = $dir.'/'.$cacheKey.'.json.part';
        $json = $dir.'/'.$cacheKey.'.json';
        file_put_contents($jsonTmp, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        rename($jsonTmp, $json);
        @unlink($dir.'/'.$cacheKey.'.pending');
    }

    private function synthesizeLocal(string $teamId, KkSegment $segment, array $voice, string $cacheKey): array
    {
        $dir = KriukartaPaths::cacheDir('tts/'.$teamId);
        $tmp = $dir.'/'.$cacheKey.'.part.wav';
        $final = $dir.'/'.$cacheKey.'.wav';
        try {
            $result = $this->localTts->synthesize((string) $segment->spoken_text, (string) $voice['voice_id'], $tmp, (array) ($voice['settings'] ?? []));
            if (! is_file($tmp)) {
                throw new TtsException('LOCAL_TTS_FAILED', 'failed');
            }
            rename($tmp, $final);
        } catch (TtsException $e) {
            @unlink($tmp);
            throw $e;
        } catch (Throwable $e) {
            @unlink($tmp);
            throw new TtsException('LOCAL_TTS_FAILED', 'failed');
        }
        $meta = [
            'status' => 'ready',
            'provider' => 'local',
            'engine' => $result['engine'],
            'voice_id' => $voice['voice_id'],
            'voice_name' => $voice['voice_name'] ?? null,
            'role_slug' => $voice['role_slug'] ?? null,
            'model_id' => 'piper-local',
            'settings' => $voice['settings'] ?? [],
            'cache_key' => $cacheKey,
            'text_length' => mb_strlen((string) $segment->spoken_text),
            'duration_sec' => $result['duration_sec'],
            'samples' => $result['samples'],
            'sample_rate' => $result['sample_rate'],
            'alignment' => $result['alignment'],
            'normalized_alignment' => null,
            'alignment_quality' => 'estimated',
            'cost_actual' => 0.0,
            'created_at' => now()->toIso8601String(),
        ];
        $this->writeMetadata($teamId, $cacheKey, $meta);
        $meta['path'] = 'cache/tts/'.$teamId.'/'.$cacheKey.'.wav';
        $meta['cache_hit'] = false;

        return $meta;
    }

    private function synthesizeElevenLabs(KkRevision $revision, KkSegment $segment, array $voice, string $cacheKey): array
    {
        $teamId = (string) $revision->team_id;
        $liveEnv = (bool) config('kriukarta.tts.live');
        $liveRequested = $this->settings->ttsLiveRequested();
        if (! ($liveEnv && $liveRequested)) {
            throw new TtsException('TTS_NOT_LIVE', 'waiting_setup');
        }
        $ceil = (float) config('kriukarta.episode_credit_ceiling', 0);
        if ($ceil <= 0) {
            throw new TtsException('BUDGET_POLICY', 'waiting_setup');
        }
        $workspace = (string) ($voice['workspace'] ?? '');
        $pool = KkPool::query()->where('team_id', $teamId)->where('provider_workspace_id', $workspace)->first();
        if (! $pool) {
            throw new TtsException('POOL_NOT_READY', 'waiting_setup');
        }
        if (! $this->ledger->isFresh($pool)) {
            // Attempt a read-only refresh with the highest priority active key in this pool.
            $refreshKey = KkKey::query()->where('team_id', $teamId)->where('pool_id', $pool->id)
                ->where('enabled', true)->whereNull('deleted_at')->orderBy('priority')->orderBy('id')->first();
            if (! $refreshKey) {
                throw new TtsException('SNAPSHOT_STALE', 'waiting_setup');
            }
            try {
                $this->keys->syncKey($refreshKey);
                $pool = $pool->fresh();
            } catch (Throwable) {
                throw new TtsException('SNAPSHOT_STALE', 'waiting_setup');
            }
        }
        $rate = $pool->meta['rate'] ?? null;
        if (! is_numeric($rate) || (float) $rate <= 0) {
            throw new TtsException('RATE_UNKNOWN', 'waiting_setup');
        }
        if ((float) $rate > (float) config('kriukarta.rate_ceiling', 1.0)) {
            throw new TtsException('RATE_POLICY', 'waiting_setup');
        }
        $estimate = $this->ledger->estimate(mb_strlen((string) $segment->spoken_text), (float) $rate);
        if ($estimate > $ceil) {
            throw new TtsException('EPISODE_CEILING', 'waiting_quota');
        }
        $period = $this->ledger->periodId($pool);
        $key = $this->selectKey($teamId, $pool, $voice, $estimate, $period);
        if (! $key) {
            throw new TtsException('QUOTA_INSUFFICIENT', 'waiting_quota');
        }

        $baseOp = hash('sha256', 'kk-tts|'.$revision->id.'|'.$segment->id.'|'.$cacheKey);
        $existingRows = KkReservation::query()->where('team_id', $teamId)
            ->where(function ($q) use ($baseOp) {
                $q->where('operation_id', $baseOp)->orWhere('operation_id', 'like', $baseOp.':%');
            })->get();
        if ($existingRows->contains(fn ($r) => in_array($r->state, ['pending', 'reserved', 'sent', 'ambiguous'], true))) {
            throw new TtsException('TTS_AMBIGUOUS', 'waiting_reconciliation');
        }
        if ($existingRows->contains(fn ($r) => $r->state === 'confirmed')) {
            // Confirmed without a readable cache file means the result is ambiguous; never re-POST blindly.
            throw new TtsException('TTS_AMBIGUOUS', 'waiting_reconciliation');
        }
        $operationId = $existingRows->isEmpty() ? $baseOp : $baseOp.':'.$existingRows->count();
        try {
            $reservation = $this->ledger->reserve($key, $estimate, $operationId, 'production', $revision->id, $segment->id, $period);
        } catch (BudgetException $e) {
            $state = str_starts_with($e->errorCode, 'KEY_') || str_starts_with($e->errorCode, 'POOL_') || str_starts_with($e->errorCode, 'SNAPSHOT_')
                ? 'waiting_setup' : 'waiting_quota';
            throw new TtsException($e->errorCode, $state);
        }
        if ($reservation->state === 'sent') {
            throw new TtsException('TTS_AMBIGUOUS', 'waiting_reconciliation');
        }
        $reservation = $this->ledger->transition($reservation, 'sent');
        $trace = (string) Str::uuid7();
        $request = KkRequest::query()->create([
            'team_id' => $teamId,
            'reservation_id' => $reservation->id,
            'attempt' => 1,
            'trace_id' => $trace,
            'provider_request_id' => null,
            'body_hash' => hash('sha256', json_encode(['text' => $segment->spoken_text, 'voice' => $voice])),
            'status' => 'sent',
            'error_code' => null,
            'retry_at' => null,
        ]);
        $dir = KriukartaPaths::cacheDir('tts/'.$teamId);
        $pending = $dir.'/'.$cacheKey.'.pending';
        file_put_contents($pending, json_encode(['operation_id' => $operationId, 'trace_id' => $trace, 'at' => now()->toIso8601String()]));

        try {
            $client = $this->keys->client($key);
            $result = $client->speech((string) $voice['voice_id'], (string) $segment->spoken_text, (array) ($voice['settings'] ?? []));
        } catch (ElevenLabsException $e) {
            if ($e->ambiguous || $e->httpStatus >= 500 || $e->errorCode === 'AUDIO_AMBIGUOUS') {
                $request->forceFill(['status' => 'ambiguous', 'error_code' => $e->errorCode])->save();
                $this->ledger->transition($reservation, 'ambiguous');
                throw new TtsException('TTS_AMBIGUOUS', 'waiting_reconciliation');
            }
            $request->forceFill(['status' => 'rejected', 'error_code' => $e->errorCode])->save();
            $this->ledger->transition($reservation, 'rejected', 0.0);
            @unlink($pending);
            if ($e->httpStatus === 401) {
                $key->forceFill(['enabled' => false, 'status' => 'auth_failed', 'problem' => $e->errorCode])->save();
            } elseif ($e->httpStatus === 429) {
                $seconds = $e->retryAfter ?? 60;
                $key->forceFill(['cooldown_until' => now()->addSeconds(max(1, $seconds)), 'problem' => $e->errorCode])->save();
            } elseif ($e->httpStatus === 403) {
                $key->forceFill(['problem' => $e->errorCode])->save();
            }
            $waiting = match (true) {
                $e->category === 'RATE' || $e->category === 'QUOTA' => 'waiting_quota',
                $e->category === 'AUTH' || $e->category === 'SCOPE' => 'waiting_setup',
                default => 'failed',
            };
            throw new TtsException($e->errorCode, $waiting);
        }

        $mp3 = $dir.'/'.$cacheKey.'.source.mp3';
        $tmpWav = $dir.'/'.$cacheKey.'.part.wav';
        $finalWav = $dir.'/'.$cacheKey.'.wav';
        try {
            file_put_contents($mp3, $result['mp3']);
            AudioTools::toWav48k($mp3, $tmpWav);
            if (! is_file($tmpWav) || filesize($tmpWav) < 1000) {
                throw new TtsException('AUDIO_AMBIGUOUS', 'waiting_reconciliation');
            }
            rename($tmpWav, $finalWav);
            $duration = AudioTools::duration($finalWav);
            $samples = AudioTools::samples48k($finalWav);
            $alignment = $this->sanitizeAlignment($result['alignment'], $duration);
            $normalized = $this->sanitizeAlignment($result['normalized_alignment'], $duration);
            $meta = [
                'status' => 'ready',
                'provider' => 'elevenlabs',
                'engine' => (string) ($voice['model_id'] ?? config('kriukarta.tts.model')),
                'voice_id' => $voice['voice_id'],
                'voice_name' => $voice['voice_name'] ?? null,
                'role_slug' => $voice['role_slug'] ?? null,
                'model_id' => $voice['model_id'] ?? config('kriukarta.tts.model'),
                'settings' => $voice['settings'] ?? [],
                'cache_key' => $cacheKey,
                'text_length' => mb_strlen((string) $segment->spoken_text),
                'duration_sec' => $duration,
                'samples' => $samples,
                'sample_rate' => (int) config('kriukarta.sample_rate', 48000),
                'alignment' => $alignment['alignment'] ?? null,
                'normalized_alignment' => $normalized['alignment'] ?? null,
                'alignment_quality' => ($alignment || $normalized) ? 'provider' : 'estimated',
                'request_id' => $result['request_id'] ?? null,
                'cost_estimate' => $estimate,
                'cost_actual' => $estimate,
                'created_at' => now()->toIso8601String(),
            ];
            $request->forceFill(['status' => 'received', 'provider_request_id' => $result['request_id'] ?? null])->save();
            $this->ledger->transition($reservation, 'confirmed', $estimate);
            $this->writeMetadata($teamId, $cacheKey, $meta);
            @unlink($mp3);
        } catch (TtsException $e) {
            @unlink($mp3);
            @unlink($tmpWav);
            $request->forceFill(['status' => 'ambiguous', 'error_code' => $e->errorCode])->save();
            $this->ledger->transition($reservation, 'ambiguous');
            throw $e;
        } catch (Throwable $e) {
            @unlink($mp3);
            @unlink($tmpWav);
            $request->forceFill(['status' => 'ambiguous', 'error_code' => 'AUDIO_DECODE_FAILED'])->save();
            $this->ledger->transition($reservation, 'ambiguous');
            throw new TtsException('TTS_AMBIGUOUS', 'waiting_reconciliation');
        }
        $meta['path'] = 'cache/tts/'.$teamId.'/'.$cacheKey.'.wav';
        $meta['cache_hit'] = false;

        return $meta;
    }

    private function selectKey(string $teamId, KkPool $pool, array $voice, float $estimate, string $period): ?KkKey
    {
        $keys = KkKey::query()->where('team_id', $teamId)->where('pool_id', $pool->id)
            ->where('enabled', true)->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('priority')->orderBy('id')->get();
        $candidates = [];
        foreach ($keys as $key) {
            if ($key->cooldown_until && $key->cooldown_until->isFuture()) {
                continue;
            }
            if ($key->expires_at && $key->expires_at->isPast()) {
                continue;
            }
            $perms = (array) ($key->allowed_permissions ?? []);
            if ($perms && ! in_array('text_to_speech', $perms, true)) {
                continue;
            }
            if (! empty($voice['voice_row_id'])) {
                $kvRows = KkKeyVoice::query()->where('key_id', $key->id)->get();
                if ($kvRows->isNotEmpty() && ! $kvRows->contains(fn ($r) => $r->voice_row_id === $voice['voice_row_id'] && $r->status === 'accessible')) {
                    continue;
                }
            }
            $avail = $this->ledger->availability($key, $period);
            if ($avail['available'] === null || $avail['available'] + 1e-9 < $estimate) {
                continue;
            }
            $candidates[] = ['key' => $key, 'available' => (float) $avail['available']];
        }
        if (! $candidates) {
            return null;
        }
        usort($candidates, fn ($a, $b) => $a['key']->priority <=> $b['key']->priority ?: $b['available'] <=> $a['available'] ?: strcmp($a['key']->id, $b['key']->id));

        return $candidates[0]['key'];
    }

    public function sanitizeAlignment(?array $a, float $duration): ?array
    {
        if (! is_array($a)) {
            return null;
        }
        $chars = $a['characters'] ?? null;
        $starts = $a['character_start_times_seconds'] ?? null;
        $ends = $a['character_end_times_seconds'] ?? null;
        if (! is_array($chars) || ! is_array($starts) || ! is_array($ends) || count($chars) === 0 || count($chars) !== count($starts) || count($chars) !== count($ends)) {
            return null;
        }
        $cleanChars = [];
        $cleanStarts = [];
        $cleanEnds = [];
        $prevEnd = 0.0;
        foreach ($chars as $i => $ch) {
            if (! is_string($ch) || ! is_numeric($starts[$i]) || ! is_numeric($ends[$i])) {
                return null;
            }
            $s = (float) $starts[$i];
            $e = (float) $ends[$i];
            if (! is_finite($s) || ! is_finite($e) || $s < -0.01 || $e < $s - 0.01 || $s > $duration + 0.5 || $e > $duration + 0.5) {
                return null;
            }
            $cleanChars[] = $ch;
            $cleanStarts[] = round(max(0, $s), 4);
            $cleanEnds[] = round(max($s, $e), 4);
            $prevEnd = $e;
        }

        return ['alignment' => [
            'characters' => $cleanChars,
            'character_start_times_seconds' => $cleanStarts,
            'character_end_times_seconds' => $cleanEnds,
        ]];
    }
}
