<?php

namespace App\Services\Kriukarta;

use App\Models\KkCast;
use App\Models\KkKey;
use App\Models\KkRevision;
use App\Models\KkVoice;
use App\Support\KriukartaContext;
use Illuminate\Support\Str;

class CastingService
{
    public const SERIES = 'kriukarta';

    public function __construct(
        private readonly AssetCatalog $catalog,
        private readonly KriukartaSettings $settings,
        private readonly SecretVault $vault,
    ) {}

    public static function validVoiceId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[\w-]{1,128}$/', $value) === 1;
    }

    public function rankRole(array $role, array $voices): array
    {
        $model = (string) config('kriukarta.tts.model', 'eleven_multilingual_v2');
        $scored = [];
        foreach ($voices as $voice) {
            $score = $this->score($role, $voice, $model);
            if ($score['score'] < 0) {
                continue;
            }
            $scored[] = $score;
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($a['voice_id'], $b['voice_id']));

        return $scored;
    }

    private function score(array $role, array $v, string $model): array
    {
        $voiceId = (string) ($v['voice_id'] ?? '');
        $attrs = (array) ($v['attributes'] ?? []);
        $labels = (array) ($attrs['labels'] ?? []);
        $name = (string) ($v['name'] ?? $voiceId);
        $a = [
            'voice_id' => $voiceId,
            'voice_row_id' => $v['id'] ?? null,
            'name' => $name,
            'score' => -1,
            'reasons' => [],
        ];
        if (! self::validVoiceId($voiceId) || ($v['access_status'] ?? '') !== 'accessible') {
            $a['reasons'][] = 'tidak dapat diakses';
            return $a;
        }
        if (($attrs['is_legacy'] ?? false) || ! empty($attrs['add_blocked_reason']) || ($attrs['disabled'] ?? false)) {
            $a['reasons'][] = 'legacy/diblokir';
            return $a;
        }
        $gender = $attrs['gender'] ?? ($labels['gender'] ?? null);
        if ($gender && $role['gender'] && $gender !== $role['gender']) {
            $a['reasons'][] = 'gender tidak cocok';
            return $a;
        }
        $verified = collect($attrs['verified_languages'] ?? [])->contains(fn ($l) => is_array($l) && ($l['language'] ?? null) === 'id' && ($l['model_id'] ?? null) === $model);
        $langId = ($attrs['language'] ?? null) === 'id' || ($labels['language'] ?? null) === 'id';
        if (! $verified && ! $langId) {
            $a['reasons'][] = 'bukan suara Indonesia';
            return $a;
        }
        $age = $attrs['age'] ?? ($labels['age'] ?? null);
        if (($role['adult_character_actor'] ?? false) && preg_match('/child|kid|minor/i', $name.' '.($age ?? '').' '.($attrs['description'] ?? ''))) {
            $a['reasons'][] = 'aktor anak tidak boleh memerankan tokoh dewasa';
            return $a;
        }
        $score = $verified ? 35 : 26;
        if ($gender && $gender === ($role['gender'] ?? null)) {
            $score += 15;
            $a['reasons'][] = 'gender cocok (+15)';
        }
        if ($age && $age === ($role['register'] ?? null)) {
            $score += 12;
            $a['reasons'][] = 'register usia cocok (+12)';
        }
        $descr = mb_strtolower(implode(' ', array_filter([
            $attrs['description'] ?? '', $name, implode(' ', array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $labels)),
        ])));
        $tagHits = 0;
        foreach ((array) ($role['tags'] ?? []) as $tag) {
            if ($tag !== '' && str_contains($descr, mb_strtolower((string) $tag))) {
                $tagHits++;
            }
        }
        $score += min(15, $tagHits * 5);
        if ($tagHits > 0) {
            $a['reasons'][] = "tag gaya +".min(15, $tagHits * 5);
        }
        if (! empty($attrs['preview_url'])) {
            $score += 4;
        }
        if (($role['candidate'] ?? null) && ($role['candidate'] === $voiceId)) {
            $score += 12;
            $a['reasons'][] = 'kandidat contoh (+12)';
        }
        if (($attrs['account'] ?? true) === true) {
            $score += 7;
            $a['reasons'][] = 'milik akun (+7)';
        }
        $a['score'] = min(100, $score);
        $a['verified_language'] = $verified;
        $a['preview_url'] = $attrs['preview_url'] ?? null;
        $a['attributes'] = [
            'gender' => $gender, 'age' => $age, 'language' => $attrs['language'] ?? null,
            'labels' => $labels, 'rate' => $attrs['rate'] ?? null,
        ];

        return $a;
    }

    public function currentCastVersion(string $teamId): int
    {
        return (int) $this->settings->get('cast_version', 1);
    }

    /** @return array<int,array<string,mixed>> */
    public function candidatesForRole(string $teamId, string $roleSlug): array
    {
        $role = $this->catalog->roleBySlug($roleSlug);
        if (! $role) {
            return [];
        }
        $voices = KkVoice::query()->where('team_id', $teamId)->where('access_status', 'accessible')->get()->toArray();
        $ranked = $this->rankRole($role, $voices);

        return array_slice($ranked, 0, 3);
    }

    /** @return array<int,array<string,mixed>> */
    public function rolesView(string $teamId): array
    {
        $version = $this->currentCastVersion($teamId);
        $casts = KkCast::query()->where('team_id', $teamId)->where('series_slug', self::SERIES)
            ->where('version', $version)->with('voice.pool')->get()->keyBy('role_slug');
        $voices = KkVoice::query()->where('team_id', $teamId)->where('access_status', 'accessible')->get()->toArray();
        $out = [];
        foreach ($this->catalog->roles() as $role) {
            $slug = $role['role'];
            $cast = $casts->get($slug);
            $ranked = array_slice($this->rankRole($role, $voices), 0, 3);
            $voice = $cast?->voice;
            $status = $cast?->approved ? 'locked' : ($ranked ? 'unmatched' : 'unmatched');
            if ($cast && ! $voice) {
                $status = 'missing';
            }
            if ($cast && $voice && $voice->access_status !== 'accessible') {
                $status = 'no_access';
            }
            $id = (int) $role['id'];
            $portrait = null;
            if ($id >= 0) {
                $actor = $this->catalog->actors()[$id] ?? null;
                if ($actor && $actor['kind'] === 'human') {
                    $portrait = '02_Warga/'.$actor['slug'].'/utama.png';
                }
            }
            $out[] = [
                'role' => $slug,
                'id' => $id,
                'name' => $role['name'],
                'job' => $role['job'] ?? '',
                'gender' => $role['gender'] ?? null,
                'register' => $role['register'] ?? null,
                'brief' => $role['brief'] ?? '',
                'line' => $role['line'] ?? '',
                'search_hint' => $role['search_hint'] ?? null,
                'candidate' => $role['candidate'] ?? null,
                'settings' => $role['settings'] ?? [],
                'portrait' => $portrait,
                'locked' => $cast?->approved ?? false,
                'status' => $status,
                'cast' => $cast ? [
                    'id' => $cast->id,
                    'version' => $cast->version,
                    'voice_row_id' => $cast->voice_row_id,
                    'voice_id' => $voice?->voice_id,
                    'voice_name' => $voice?->name,
                    'model_id' => $cast->model_id,
                    'settings' => $cast->settings,
                    'locked_at' => $cast->locked_at?->toIso8601String(),
                    'workspace' => $voice?->pool?->provider_workspace_id,
                    'access_status' => $voice?->access_status,
                ] : null,
                'candidates' => $ranked,
            ];
        }

        return $out;
    }

    public function lockRole(string $teamId, string $roleSlug, string $voiceRowId, ?array $settingsOverride = null): KkCast
    {
        $role = $this->catalog->roleBySlug($roleSlug);
        if (! $role) {
            throw new CastingException('ROLE_UNKNOWN');
        }
        $voice = KkVoice::query()->where('team_id', $teamId)->where('id', $voiceRowId)->first();
        if (! $voice || $voice->access_status !== 'accessible') {
            throw new CastingException('VOICE_NOT_ACCESSIBLE');
        }
        $roleSettings = array_merge((array) ($role['settings'] ?? []), $settingsOverride ?? []);
        $currentVersion = $this->currentCastVersion($teamId);
        $currentRows = KkCast::query()->where('team_id', $teamId)->where('series_slug', self::SERIES)
            ->where('version', $currentVersion)->get()->keyBy('role_slug');
        $existing = $currentRows->get($roleSlug);
        if ($existing && $existing->voice_row_id === $voice->id && $existing->approved && empty($settingsOverride)) {
            return $existing;
        }
        $nextVersion = $this->settings->bumpCastVersion();
        foreach ($currentRows as $slug => $row) {
            if ($slug === $roleSlug) {
                continue;
            }
            KkCast::query()->create([
                'team_id' => $teamId,
                'series_slug' => self::SERIES,
                'version' => $nextVersion,
                'role_slug' => $slug,
                'voice_row_id' => $row->voice_row_id,
                'model_id' => $row->model_id,
                'settings' => $row->settings,
                'approved' => $row->approved,
                'source' => $row->source,
                'fallback' => $row->fallback,
                'locked_at' => $row->locked_at,
            ]);
        }
        $new = KkCast::query()->create([
            'team_id' => $teamId,
            'series_slug' => self::SERIES,
            'version' => $nextVersion,
            'role_slug' => $roleSlug,
            'voice_row_id' => $voice->id,
            'model_id' => (string) config('kriukarta.tts.model', 'eleven_multilingual_v2'),
            'settings' => $roleSettings,
            'approved' => true,
            'source' => 'admin',
            'fallback' => null,
            'locked_at' => now(),
        ]);
        KriukartaAudit::event(null, 'admin.cast_locked', null, ['role' => $roleSlug, 'version' => $nextVersion, 'voice_id' => $voice->voice_id]);

        return $new;
    }

    public function modeForRevision(): ?string
    {
        $liveEnv = (bool) config('kriukarta.tts.live');
        $liveRequested = $this->settings->ttsLiveRequested();
        if ($liveEnv && $liveRequested) {
            return 'elevenlabs';
        }
        if ($this->settings->localFallbackEnabled()) {
            return 'local';
        }

        return null;
    }

    /**
     * @param array<int,array<string,mixed>> $segments
     * @return array{mode:string,segments:array<int,array<string,mixed>>,roles:array<int,string>}
     */
    public function resolveForRevision(string $teamId, KkRevision $revision, array $segments, string $mode): array
    {
        $roles = [];
        foreach ($segments as $seg) {
            $speaker = (int) $seg['speaker'];
            $roles[(int) $seg['seq']] = $this->roleForSpeaker($speaker);
        }
        if ($mode === 'local') {
            $segmentsOut = [];
            foreach ($segments as $seg) {
                $roleSlug = $roles[(int) $seg['seq']];
                $role = $this->catalog->roleBySlug($roleSlug);
                $gender = $role['gender'] ?? 'male';
                $voiceId = $gender === 'female' ? 'local:nina' : 'local:omar';
                $pitchMap = [
                    'narator' => -1.0, 'bu-taktik' => 2.0, 'nala-nalar' => 3.8, 'jebri-kilat' => 2.2,
                    'cak-murdi' => -1.8, 'pak-wibowo' => -1.5, 'bu-rumpi' => 3.4, 'bang-bon' => -1.2,
                    'mbah-slamet' => -3.0, 'mbah-sri' => 1.0, 'pak-dedi' => -0.6, 'bu-siti' => 0.8,
                    'mas-bagas' => 1.2, 'cici-cuan' => 4.2, 'ucup' => 5.0, 'dinda' => 5.2,
                    'pak-kumis' => -2.0, 'bang-tarik' => -0.2, 'mas-antar' => 1.0, 'pak-roda' => -0.4,
                    'mang-bakso' => -0.8, 'bu-laris' => 2.8, 'pak-baut' => -1.6, 'bu-laila' => 2.2,
                    'dokter-budi' => -0.9, 'pak-juragan' => -1.4,
                ];
                $pitch = $pitchMap[$roleSlug] ?? ($gender === 'female' ? 1.5 : 0.0);
                $segmentsOut[(int) $seg['seq']] = [
                    'provider' => 'local',
                    'voice_id' => $voiceId,
                    'provider_voice_id' => $voiceId,
                    'voice_name' => ($voiceId === 'local:nina' ? 'Nina' : 'Omar').' (lokal uji · '.$role['name'].')',
                    'role_slug' => $roleSlug,
                    'role_id' => (int) $role['id'],
                    'model_id' => 'piper-local',
                    'settings' => [
                        'stability' => (float) ($role['settings']['stability'] ?? 0.5),
                        'speed' => (float) ($role['settings']['speed'] ?? 1.0),
                        'similarity_boost' => (float) ($role['settings']['similarity_boost'] ?? 0.76),
                        'pitch_semitones' => $pitch,
                    ],
                    'workspace' => 'local-test',
                    'pool_id' => null,
                    'voice_row_id' => null,
                    'cast_version' => 0,
                    'fallback' => false,
                ];
            }

            return ['mode' => 'local', 'segments' => $segmentsOut, 'roles' => $roles];
        }

        // ElevenLabs cast resolution
        $version = $revision->cast_version > 0 ? $revision->cast_version : $this->currentCastVersion($teamId);
        $casts = KkCast::query()->where('team_id', $teamId)->where('series_slug', self::SERIES)
            ->where('version', $version)->where('approved', true)->with('voice.pool')->get()->keyBy('role_slug');
        $narrator = $casts->get('narator');
        if (! $narrator || ! $narrator->voice || $narrator->voice->access_status !== 'accessible') {
            throw new CastingException('CAST_INCOMPLETE', ['narator']);
        }
        $missing = [];
        $segmentsOut = [];
        foreach ($segments as $seg) {
            $seq = (int) $seg['seq'];
            $roleSlug = $roles[$seq];
            $cast = $casts->get($roleSlug);
            $fallback = false;
            if (! $cast || ! $cast->voice || $cast->voice->access_status !== 'accessible') {
                if ($roleSlug === 'narator') {
                    $missing[] = 'narator';
                    continue;
                }
                if (! config('kriukarta.autopick_approved_only', true)) {
                    $missing[] = $roleSlug;
                    continue;
                }
                $cast = $narrator;
                $fallback = true;
            }
            $voice = $cast->voice;
            $pool = $voice->pool;
            $segmentsOut[$seq] = [
                'provider' => 'elevenlabs',
                'voice_id' => $voice->voice_id,
                'provider_voice_id' => $voice->voice_id,
                'voice_name' => $voice->name,
                'role_slug' => $roleSlug,
                'role_id' => (int) (($this->catalog->roleBySlug($roleSlug)['id']) ?? -1),
                'model_id' => $cast->model_id,
                'settings' => array_merge((array) (($this->catalog->roleBySlug($roleSlug)['settings']) ?? []), (array) ($cast->settings ?? [])),
                'workspace' => $pool?->provider_workspace_id,
                'pool_id' => $pool?->id,
                'voice_row_id' => $voice->id,
                'cast_version' => $cast->version,
                'fallback' => $fallback,
                'fallback_from' => $fallback ? $roleSlug : null,
            ];
        }
        if ($missing) {
            throw new CastingException('CAST_INCOMPLETE', array_values(array_unique($missing)));
        }

        return ['mode' => 'elevenlabs', 'segments' => $segmentsOut, 'roles' => $roles];
    }

    public function roleForSpeaker(int $speaker): string
    {
        if ($speaker < 0) {
            return 'narator';
        }
        $role = $this->catalog->roleByActorId($speaker);

        return $role['role'] ?? 'narator';
    }

    public function checkCasting(string $teamId): array
    {
        $version = $this->currentCastVersion($teamId);
        $locked = KkCast::query()->where('team_id', $teamId)->where('series_slug', self::SERIES)
            ->where('version', $version)->where('approved', true)->pluck('role_slug')->all();
        $required = ['narator'];
        $missing = array_values(array_diff($required, $locked));
        $voices = KkVoice::query()->where('team_id', $teamId)->count();

        return ['cast_version' => $version, 'voices' => $voices, 'locked' => $locked, 'required_missing' => $missing, 'ok' => ! $missing];
    }
}
