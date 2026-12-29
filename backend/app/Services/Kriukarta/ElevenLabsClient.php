<?php

namespace App\Services\Kriukarta;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class ElevenLabsClient
{
    private string $baseUrl;

    public function __construct(private readonly string $token, ?string $baseUrl = null)
    {
        if (strlen($token) < 12 || strlen($token) > 512 || preg_match('/[\s\x00-\x1f]/', $token)) {
            throw new ElevenLabsException('ELEVEN_KEY_FORMAT', 0, true);
        }
        $base = rtrim((string) ($baseUrl ?? config('kriukarta.tts.base_url')), '/');
        if (! str_starts_with($base, 'https://')) {
            throw new ElevenLabsException('ELEVEN_BASE_URL', 0, true);
        }
        $host = parse_url($base, PHP_URL_HOST);
        if (! $host || (! str_ends_with($host, 'elevenlabs.io') && ! app()->environment('testing'))) {
            throw new ElevenLabsException('ELEVEN_BASE_HOST', 0, true);
        }
        $this->baseUrl = $base;
    }

    public static function validId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[\w-]{1,128}$/', $value) === 1;
    }

    public static function keyMeter(mixed $list, string $sid, string $kid): ?array
    {
        if (! self::validId($kid) || ! self::validId($sid) || ! is_array($list)) {
            return null;
        }
        $rows = array_values(array_filter((array) ($list['api-keys'] ?? []), fn ($k) => is_array($k)
            && ($k['service_account_user_id'] ?? null) === $sid
            && ($k['key_id'] ?? null) === $kid));
        if (count($rows) !== 1) {
            return null;
        }
        $a = $rows[0];
        $credits = $a['platform_limits']['credits'] ?? null;
        $meters = [];
        if (is_int($credits['limit'] ?? null) && $credits['limit'] >= 0 && is_int($credits['usage'] ?? null) && $credits['usage'] >= 0) {
            $meters[] = [$credits['limit'], $credits['usage']];
        }
        if (is_int($a['character_limit'] ?? null) && $a['character_limit'] >= 0 && is_int($a['character_count'] ?? null) && $a['character_count'] >= 0) {
            $meters[] = [$a['character_limit'], $a['character_count']];
        }
        $limitKind = match (true) {
            count($meters) > 0 => 'provider',
            array_key_exists('limit', (array) $credits) && $credits['limit'] === null => 'tanpa-batas-individual',
            default => 'unknown',
        };
        $permissions = is_array($a['permissions'] ?? null) ? $a['permissions'] : [];
        $expired = isset($a['expires_at_unix']) && (int) $a['expires_at_unix'] > 0 && (int) $a['expires_at_unix'] <= time();

        return [
            'disabled' => ($a['is_disabled'] ?? false) === true || $expired || ($permissions && ! in_array('text_to_speech', $permissions, true)),
            'limit' => $meters ? min(array_column($meters, 0)) : null,
            'usage' => $meters ? max(array_column($meters, 1)) : null,
            'left' => $meters ? max(0, min(array_map(fn ($m) => $m[0] - $m[1], $meters))) : null,
            'kind' => $limitKind,
            'conflict' => count($meters) === 2 && ($meters[0][0] - $meters[0][1]) !== ($meters[1][0] - $meters[1][1]),
            'permissions' => array_values(array_filter($permissions, 'is_string')),
            'expires_at_unix' => $a['expires_at_unix'] ?? null,
        ];
    }

    private function get(string $path, int $timeout = 18): array
    {
        try {
            $res = Http::timeout($timeout)
                ->acceptJson()
                ->withHeaders(['xi-api-key' => $this->token])
                ->withoutRedirecting()
                ->get($this->baseUrl.$path);
        } catch (Throwable) {
            throw new ElevenLabsException('ELEVEN_NETWORK', 0, false, false);
        }

        return $this->decode($res, false);
    }

    private function decode(Response $res, bool $isPost): array
    {
        $status = $res->status();
        if ($status >= 300 && $status < 400) {
            throw new ElevenLabsException('ELEVEN_REDIRECT', $status, ! $isPost, $isPost);
        }
        if (! $res->successful()) {
            $detail = [];
            try {
                $decoded = $res->json();
                if (isset($decoded['detail']) && is_array($decoded['detail'])) {
                    $detail = $decoded['detail'];
                }
            } catch (Throwable) {
            }
            $reason = (string) ($detail['code'] ?? $detail['status'] ?? '');
            $category = match (true) {
                (bool) preg_match('/quota|credit/i', $reason) => 'QUOTA',
                $status === 429 => 'RATE',
                $status === 401 => 'AUTH',
                $status === 403 => 'SCOPE',
                $status === 422 => 'INVALID',
                $status >= 500 => 'SERVER',
                default => 'REQUEST',
            };
            $retry = $res->header('Retry-After');
            $retryAfter = is_numeric($retry) ? (int) $retry : null;
            $code = 'ELEVEN_'.$status.'_'.$category;
            $confirmed = in_array($status, [400, 401, 403, 404, 422, 429], true);
            $ambiguous = $isPost && ! $confirmed;
            throw new ElevenLabsException($code, $status, $confirmed, $ambiguous, $retryAfter, $category);
        }
        if (strlen($res->body()) > 8_000_000) {
            throw new ElevenLabsException('ELEVEN_RESPONSE_TOO_LARGE', $status, false, $isPost);
        }
        $json = $res->json();
        if (! is_array($json)) {
            throw new ElevenLabsException($isPost ? 'TTS_AMBIGUOUS' : 'ELEVEN_DATA', $status, false, $isPost);
        }

        return $json;
    }

    public function inspect(string $sid = '', string $kid = ''): array
    {
        $user = $this->get('/v1/user');
        $sub = $this->get('/v1/user/subscription');
        $models = $this->get('/v1/models');
        $workspace = $user['workspace_id'] ?? null;
        if (! self::validId($workspace)) {
            throw new ElevenLabsException('WORKSPACE_UNKNOWN', 0, true);
        }
        $targetModel = (string) config('kriukarta.tts.model', 'eleven_multilingual_v2');
        $model = null;
        $modelList = $models['models'] ?? $models;
        if (is_array($modelList)) {
            foreach ($modelList as $m) {
                if (($m['model_id'] ?? null) === $targetModel && ($m['can_do_text_to_speech'] ?? false)) {
                    foreach ((array) ($m['languages'] ?? []) as $l) {
                        if (($l['language_id'] ?? null) === 'id') {
                            $model = $m;
                            break 2;
                        }
                    }
                }
            }
        }
        $detail = null;
        if ($sid !== '' && $kid !== '' && self::validId($sid) && self::validId($kid)) {
            try {
                $detail = self::keyMeter($this->get('/v1/service-accounts/'.$sid.'/api-keys'), $sid, $kid);
            } catch (ElevenLabsException $e) {
                if (! in_array($e->httpStatus, [401, 403, 404], true)) {
                    throw $e;
                }
            }
        }
        $planLimit = is_int($sub['character_limit'] ?? null) ? $sub['character_limit'] : null;
        $planUsed = is_int($sub['character_count'] ?? null) ? $sub['character_count'] : null;
        $left = ($planLimit !== null && $planUsed !== null && $planLimit >= 0 && $planUsed >= 0) ? max(0, $planLimit - $planUsed) : null;

        return [
            'pool' => $workspace,
            'plan' => $sub['tier'] ?? null,
            'plan_status' => $sub['status'] ?? null,
            'plan_limit' => $planLimit,
            'plan_used' => $planUsed,
            'left' => $left,
            'reset' => $sub['next_character_count_reset_unix'] ?? null,
            'detail' => $detail,
            'model' => $model ? $targetModel : null,
            'rate' => $model['model_rates']['character_cost_multiplier'] ?? null,
            'maximum' => $model['maximum_text_length_per_request'] ?? null,
            'at' => now()->toIso8601String(),
            'capabilities' => ['user_read' => true, 'subscription_read' => true, 'models_read' => true, 'key_limit_read' => $detail !== null],
        ];
    }

    public function voices(): array
    {
        $seen = [];
        $next = '';
        $out = [];
        for ($i = 0; $i < 100; $i++) {
            $query = 'page_size=50'.($next !== '' ? '&next_page_token='.urlencode($next) : '');
            $data = $this->get('/v2/voices?'.$query);
            foreach ((array) ($data['voices'] ?? []) as $v) {
                $vid = $v['voice_id'] ?? null;
                if (! self::validId($vid)) {
                    continue;
                }
                $v['account'] = true;
                $out[$vid] = $v;
            }
            $hasMore = ($data['has_more'] ?? false) === true;
            if (! $hasMore) {
                return array_values($out);
            }
            $next = (string) ($data['next_page_token'] ?? '');
            if ($next === '' || isset($seen[$next])) {
                throw new ElevenLabsException('ELEVEN_PAGING');
            }
            $seen[$next] = true;
        }
        throw new ElevenLabsException('ELEVEN_PAGE_LIMIT');
    }

    public function speech(string $voiceId, string $text, array $settings): array
    {
        if (! self::validId($voiceId) || trim($text) === '') {
            throw new ElevenLabsException('BAD_TTS', 0, true);
        }
        $model = (string) config('kriukarta.tts.model', 'eleven_multilingual_v2');
        $allowed = array_filter([
            'stability' => $settings['stability'] ?? null,
            'similarity_boost' => $settings['similarity_boost'] ?? null,
            'style' => $settings['style'] ?? null,
            'speed' => $settings['speed'] ?? null,
            'use_speaker_boost' => $settings['use_speaker_boost'] ?? null,
        ], fn ($v) => $v !== null);
        $payload = ['text' => $text, 'model_id' => $model];
        if ($allowed) {
            $payload['voice_settings'] = $allowed;
        }
        // multilingual v2 deliberately omits language_code per official docs
        try {
            $res = Http::timeout(100)
                ->acceptJson()
                ->asJson()
                ->withHeaders(['xi-api-key' => $this->token])
                ->withoutRedirecting()
                ->post($this->baseUrl.'/v1/text-to-speech/'.$voiceId.'/with-timestamps?output_format='.config('kriukarta.tts.format', 'mp3_44100_128'), $payload);
        } catch (Throwable) {
            throw new ElevenLabsException('TTS_AMBIGUOUS', 0, false, true);
        }
        $data = $this->decode($res, true);
        $b64 = $data['audio_base64'] ?? null;
        if (! is_string($b64) || strlen($b64) > 16_000_000) {
            throw new ElevenLabsException('AUDIO_AMBIGUOUS', $res->status(), false, true);
        }
        $audio = base64_decode($b64, true);
        if ($audio === false || strlen($audio) < 320) {
            throw new ElevenLabsException('AUDIO_AMBIGUOUS', $res->status(), false, true);
        }

        return [
            'mp3' => $audio,
            'alignment' => is_array($data['alignment'] ?? null) ? $data['alignment'] : null,
            'normalized_alignment' => is_array($data['normalized_alignment'] ?? null) ? $data['normalized_alignment'] : null,
            'request_id' => $res->header('request-id') ?: ($res->header('x-request-id') ?: null),
        ];
    }
}
