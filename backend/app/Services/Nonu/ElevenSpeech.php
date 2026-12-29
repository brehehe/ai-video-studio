<?php

namespace App\Services\Nonu;

use App\Models\ElevenAccount;
use App\Models\User;
use App\Models\VideoProject;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ElevenSpeech
{
    private const QUOTA_ERRORS = ['quota_exceeded', 'insufficient_credits', 'credit_limit_exceeded'];

    private function request(ElevenAccount $account, string $path, ?array $body = null): Response
    {
        try {
            $client = Http::baseUrl('https://api.elevenlabs.io')->withoutRedirecting()
                ->connectTimeout(6)->timeout(55)->withHeaders(['xi-api-key' => $account->api_key]);

            return $body === null ? $client->acceptJson()->get($path) : $client->accept('audio/mpeg')->post($path, $body);
        } catch (\Throwable) {
            throw new RuntimeException('Koneksi ElevenLabs gagal. Periksa koneksi atau kunci enkripsi server.');
        }
    }

    private function errorCode(Response $response, array $fields = ['detail.code', 'error.code', 'code', 'detail.status', 'detail.type', 'detail.0.type']): string
    {
        foreach ($fields as $field) {
            $value = $response->json($field);
            if (is_string($value) && preg_match('/\A(?!sk_)[a-z]{2,18}(?:_[a-z]{1,18}){0,6}\z/i', $value) && strlen($value) <= 60) {
                return strtolower($value);
            }
        }

        return '';
    }

    // Never echo provider messages, request headers or query strings. They can contain credentials.
    private function failure(Response $response, string $path, ElevenAccount $account): RuntimeException
    {
        [$stage, $scope] = match (strtok($path, '?')) {
            '/v1/user' => ['profil workspace', 'User → Read (user_read)'],
            '/v1/user/subscription' => ['saldo kredit', 'User → Read (user_read)'],
            '/v2/voices' => ['daftar suara', 'Voices → Read (voices_read)'],
            default => ['sintesis suara', 'Text to Speech → Access (text_to_speech)'],
        };
        $code = $this->errorCode($response);
        $requestId = $response->json('detail.request_id') ?? $response->json('request_id') ?? $response->header('x-trace-id');
        $diagnostics = [];
        $fields = ['kode' => $code];
        if ($response->status() === 400) {
            $fields['status'] = $this->errorCode($response, ['detail.status']);
            $fields['param'] = $this->errorCode($response, ['detail.param']);
        }
        foreach (array_unique($fields) as $name => $value) {
            if ($value !== '' && stripos($value, $account->api_key) === false) {
                $diagnostics[] = "$name=$value";
            }
        }
        if (is_string($requestId) && preg_match('/\A[a-f0-9]{32}\z/i', $requestId) && stripos($requestId, $account->api_key) === false) {
            $diagnostics[] = "request_id=$requestId";
        }
        $hint = match (true) {
            $code === 'invalid_api_key', $code === 'missing_api_key' => 'Key tidak diterima. Salin key lengkap dari ElevenLabs.',
            in_array($code, ['missing_permissions', 'missing_permission', 'insufficient_permissions'], true) => "Izin kurang. Edit key dan aktifkan $scope.",
            in_array($code, ['workspace_access_denied', 'workspace_not_found'], true) => 'Akses workspace ditolak. Periksa workspace tempat key dibuat dan keanggotaan akun.',
            in_array($code, self::QUOTA_ERRORS, true) => 'Periksa saldo workspace dan batas kredit key.',
            $code === 'detected_unusual_activity' => 'Akses dibatasi ElevenLabs. Periksa pemberitahuan akun atau hubungi dukungan ElevenLabs.',
            $response->status() === 429 => 'Terlalu banyak permintaan. Coba beberapa saat lagi.',
            in_array($response->status(), [401, 403], true) => "Akses ditolak. Periksa key lengkap dan izin $scope.",
            $response->serverError() => 'Layanan sedang bermasalah. Coba beberapa saat lagi.',
            ! is_array($response->json()) => 'Respons non-JSON. Periksa koneksi server dan proxy menuju api.elevenlabs.io.',
            $response->status() === 400 => 'Permintaan ditolak. Sertakan detail diagnostik saat menghubungi dukungan ElevenLabs.',
            default => 'Respons tidak sesuai. Periksa pengaturan akun dan layanan.',
        };

        $suffix = $diagnostics ? ' ['.implode(', ', $diagnostics).']' : '';

        return new RuntimeException("ElevenLabs gagal memproses $stage (HTTP {$response->status()}). $hint$suffix");
    }

    private function read(ElevenAccount $account, string $path): array
    {
        $r = $this->request($account, $path);
        if (! $r->successful() || ! is_array($r->json())) {
            throw $this->failure($r, $path, $account);
        }

        return $r->json();
    }

    public function connect(User $owner, string $label, #[\SensitiveParameter] string $key, int $reserve, int $priority): ElevenAccount
    {
        $a = new ElevenAccount;
        $a->user_id = $owner->id;
        $a->label = $label;
        $a->api_key = $key;
        $a->reserve = $reserve;
        $a->priority = $priority;
        $a->enabled = true;
        $this->refresh($a, true);

        return $a;
    }

    public function refresh(ElevenAccount $account, bool $voices = false): void
    {
        try {
            $result = $this->read($account, '/v1/user');
            if (empty($result['workspace_id'])) {
                throw new RuntimeException('Identitas workspace ElevenLabs tidak tersedia.');
            }
            $workspace = hash('sha256', $result['workspace_id']);
            if (! $account->exists && ElevenAccount::where('user_id', $account->user_id)->where('workspace', $workspace)->exists()) {
                throw new RuntimeException('Workspace sudah terhubung. Key lain di workspace yang sama berbagi kredit.');
            }
            if ($account->exists && $account->workspace !== $workspace) {
                throw new RuntimeException('Workspace berubah. Hubungkan kembali akun ini.');
            }
            $s = $result['subscription'] ?? [];
            if (! isset($s['character_limit'],$s['character_count'],$s['tier'])) {
                $s = $this->read($account, '/v1/user/subscription');
            }
            if (! is_numeric($s['character_limit'] ?? null) || ! is_numeric($s['character_count'] ?? null) || empty($s['tier'])) {
                throw new RuntimeException('Data kredit ElevenLabs belum tersedia.');
            }
            $account->workspace = $workspace;
            $account->tier = $s['tier'];
            $account->credits = max(0, (int) $s['character_limit']);
            $account->remaining = max(0, $account->credits - (int) $s['character_count']);
            $account->reset_at = empty($s['next_character_count_reset_unix']) ? null : Carbon::createFromTimestampUTC($s['next_character_count_reset_unix']);
            if ($voices) {
                $list = [];
                $token = '';
                for ($i = 0; $i < 10; $i++) {
                    $page = $this->read($account, '/v2/voices?page_size=100'.$token);
                    foreach ($page['voices'] ?? [] as $voice) {
                        $id = $voice['voice_id'] ?? '';
                        if (! preg_match('/^[a-zA-Z0-9_-]{5,100}$/D', $id)) {
                            continue;
                        }
                        $labels = $voice['labels'] ?? [];
                        $list[$id] = ['id' => $id, 'name' => mb_substr($voice['name'] ?? $id, 0, 100), 'gender' => $labels['gender'] ?? null, 'age' => $labels['age'] ?? null, 'accent' => $labels['accent'] ?? null, 'language' => $labels['language'] ?? $voice['fine_tuning']['language'] ?? null];
                    }
                    if (empty($page['has_more']) || empty($page['next_page_token'])) {
                        break;
                    }
                    $token = '&next_page_token='.rawurlencode($page['next_page_token']);
                }
                $account->voices = array_values($list);
            }
            $account->problem = null;
            $account->checked_at = now();
            $account->save();
        } catch (RuntimeException $e) {
            if ($account->exists && $e::class === RuntimeException::class) {
                $account->problem = mb_substr($e->getMessage(), 0, 255);
                $account->save();
            }
            throw $e;
        }
    }

    public function accounts(int $owner)
    {
        return ElevenAccount::where('user_id', $owner)->orderBy('priority')->orderBy('id')->get();
    }

    /** Hilangkan tag arahan kurung siku (mis. [angry]) agar tidak pernah dikirim sebagai teks mentah ke TTS. */
    public static function cleanText(string $text): string
    {
        $clean = preg_replace('/\[[^\]]{1,40}\]/u', ' ', $text) ?? $text;
        $clean = str_replace(['[', ']'], ' ', $clean);
        $clean = preg_replace('/[ \t]+/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\s+([,.!?;:…])/u', '$1', $clean) ?? $clean;
        $clean = trim($clean);

        return $clean;
    }

    /** @return array{stability:float,similarity_boost:float,style:float,speed:float,use_speaker_boost:bool} */
    public static function voiceSettings(array $input = []): array
    {
        $num = static function ($value, float $default, float $min, float $max): float {
            return is_numeric($value) ? max($min, min($max, (float) $value)) : $default;
        };

        return [
            'stability' => round($num($input['stability'] ?? null, 0.50, 0.0, 1.0), 2),
            'similarity_boost' => round($num($input['similarity_boost'] ?? null, 0.82, 0.0, 1.0), 2),
            'style' => round($num($input['style'] ?? null, 0.0, 0.0, 1.0), 2),
            'speed' => round($num($input['speed'] ?? null, 1.0, 0.7, 1.2), 2),
            'use_speaker_boost' => array_key_exists('use_speaker_boost', $input) ? (bool) $input['use_speaker_boost'] : true,
        ];
    }

    public function generate(int $owner, string $voice, string $model, string $text, array $settings = []): string
    {
        if (! in_array($model, ['eleven_v3', 'eleven_multilingual_v2'], true) || ! preg_match('/^[a-zA-Z0-9_-]{5,100}$/D', $voice)) {
            throw new RuntimeException('Model atau suara ElevenLabs tidak valid.');
        }
        $text = self::cleanText($text);
        if ($text === '') {
            throw new RuntimeException('Teks ucapan ElevenLabs kosong.');
        }
        $voiceSettings = self::voiceSettings($settings);

        return Cache::lock("eleven:speech:$owner", 420)->block(60, function () use ($owner, $voice, $model, $text, $voiceSettings) {
            $need = mb_strlen($text);
            $primary = null;
            $reason = 'Voice ID tidak ditemukan di akun aktif. Sinkronkan daftar suara.';
            foreach ($this->accounts($owner) as $account) {
                if (! $account->enabled || ! in_array($voice, array_column($account->voices ?? [], 'id'), true)) {
                    continue;
                }
                $this->refresh($account);
                // One free workspace may be used on its own. Only paid workspaces participate in failover.
                $primary ??= $account->tier;
                if (in_array($account->tier, ['free', 'trial'], true) && $account->tier !== $primary) {
                    continue;
                }
                $canSwitch = ! in_array($primary, ['free', 'trial'], true);
                $reason = 'Kredit ElevenLabs tidak cukup setelah cadangan. Periksa saldo dan akses Voice ID di akun cadangan.';
                if ($account->remaining < $account->reserve + $need) {
                    if (! $canSwitch) {
                        break;
                    }

                    continue;
                }
                $payload = ['text' => $text, 'model_id' => $model, 'language_code' => 'id', 'voice_settings' => $voiceSettings];
                $res = $this->request($account, '/v1/text-to-speech/'.$voice.'?output_format=mp3_44100_128', $payload);
                if (! $res->successful()) {
                    if (in_array($this->errorCode($res), self::QUOTA_ERRORS, true)) {
                        $account->problem = 'Kuota key atau workspace habis.';
                        $account->save();
                        if ($canSwitch) {
                            continue;
                        }
                        break;
                    }
                    throw $this->failure($res, '/v1/text-to-speech', $account);
                }
                if (! str_starts_with(strtolower((string) $res->header('Content-Type')), 'audio/') || strlen($res->body()) < 256) {
                    throw new RuntimeException('Respons audio ElevenLabs tidak lengkap.');
                }
                $account->remaining = max(0, $account->remaining - max(1, (int) ($res->header('character-cost') ?: $need)));
                $account->save();

                return $res->body();
            }
            throw new RuntimeException($reason);
        });
    }

    public function prepare(VideoProject $project, array $plan, string $work, callable $check): void
    {
        $art = $project->options['artwork'];
        $model = $art['speech_model'];
        $map = $art['eleven_voices'];
        $settingsMap = is_array($art['eleven_settings'] ?? null) ? $art['eleven_settings'] : [];
        $dir = NonuStorage::projectAbs($project->id).'/cache/eleven';
        File::ensureDirectoryExists($dir, 0700);
        $rows = [];
        foreach ($plan['shots'] as $shot) {
            foreach ($shot['speech'] as $i => $line) {
                $check();
                $speaker = collect($plan['cast'])->firstWhere('id', $line['speaker']);
                $name = $speaker['name'] ?? '';
                $id = $map[$name] ?? null;
                if (! $id) {
                    throw new RuntimeException('Suara ElevenLabs belum dipilih untuk setiap pemeran.');
                }
                $clean = self::cleanText($line['words']);
                $settings = self::voiceSettings(is_array($settingsMap[$name] ?? null) ? $settingsMap[$name] : []);
                $hash = hash('sha256', json_encode([$id, $model, $clean, $settings], JSON_THROW_ON_ERROR));
                $path = $dir.'/'.$hash.'.mp3';
                if (! is_file($path)) {
                    $bytes = $this->generate($project->user_id, $id, $model, $clean, $settings);
                    File::replace($path, $bytes);
                }
                $key = $shot['id'].'_'.($i + 1);
                $rows[$key] = ['path' => $path, 'voice' => $id, 'source' => 'ElevenLabs '.$model, 'words' => $line['words'], 'settings' => $settings];
            }
        }
        File::replace($work.'/speech_inputs.json', json_encode($rows, JSON_THROW_ON_ERROR));
    }
}
