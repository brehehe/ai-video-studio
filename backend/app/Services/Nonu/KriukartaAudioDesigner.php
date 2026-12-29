<?php

namespace App\Services\Nonu;

use Illuminate\Support\Facades\Cache;

/**
 * Desain audio dinamis KRIUKARTA:
 * - backsound & ambience boleh baru per scene (mode generate_new / reuse / off) dengan cache by hash;
 * - SFX dipetakan ke pustaka suara lokal yang tersedia di pipeline (CPU, tanpa API);
 * - musik memilih warna komedi/soft/misteri dari prompt hint, ducking tetap aktif saat dialog.
 */
class KriukartaAudioDesigner
{
    /** @return array<string,mixed> */
    public function normalizeBacksound(mixed $in, string $defaultPrompt): array
    {
        $mode = 'generate_new';
        $prompt = $defaultPrompt;
        $ducking = true;
        if (is_string($in) && trim($in) !== '') {
            $prompt = trim($in);
        } elseif (is_array($in)) {
            $rawMode = strtolower(trim((string) ($in['mode'] ?? 'generate_new')));
            $mode = match (true) {
                in_array($rawMode, ['off', 'none', 'mute', 'silent'], true) => 'off',
                in_array($rawMode, ['reuse', 'existing', 'cache'], true) => 'reuse',
                default => 'generate_new',
            };
            $hint = trim((string) ($in['prompt_hint'] ?? $in['prompt'] ?? $in['description'] ?? ''));
            if ($hint !== '') {
                $prompt = $hint;
            }
            if (array_key_exists('ducking_enabled', $in)) {
                $ducking = (bool) $in['ducking_enabled'];
            } elseif (array_key_exists('ducking_during_dialogue', $in)) {
                $ducking = (bool) $in['ducking_during_dialogue'];
            }
        }
        $cacheKey = is_array($in) && ! empty($in['cache_key']) && is_string($in['cache_key'])
            ? $in['cache_key']
            : 'bgm_'.substr(hash('sha256', $mode.'|'.$prompt), 0, 16);

        return [
            'mode' => $mode,
            'prompt_hint' => $prompt,
            'ducking_enabled' => $ducking,
            'cache_key' => $cacheKey,
            'resolved_music_mode' => $mode === 'off' ? 'off' : $this->pickMusicMode($prompt),
        ];
    }

    /** @return array<string,mixed> */
    public function normalizeAmbience(mixed $in, string $defaultPrompt): array
    {
        $mode = 'generate_new';
        $prompt = $defaultPrompt;
        if (is_string($in) && trim($in) !== '') {
            $prompt = trim($in);
        } elseif (is_array($in)) {
            $rawMode = strtolower(trim((string) ($in['mode'] ?? 'generate_new')));
            $mode = match (true) {
                in_array($rawMode, ['off', 'none', 'mute', 'silent'], true) => 'off',
                in_array($rawMode, ['reuse', 'existing', 'cache'], true) => 'reuse',
                default => 'generate_new',
            };
            $hint = trim((string) ($in['prompt_hint'] ?? $in['prompt'] ?? $in['description'] ?? ''));
            if ($hint !== '') {
                $prompt = $hint;
            }
        }
        $cacheKey = is_array($in) && ! empty($in['cache_key']) && is_string($in['cache_key'])
            ? $in['cache_key']
            : 'amb_'.substr(hash('sha256', $mode.'|'.$prompt), 0, 16);

        return [
            'mode' => $mode,
            'prompt_hint' => $prompt,
            'cache_key' => $cacheKey,
            'resolved_profile' => $mode === 'off' ? 'off' : $this->pickAmbienceProfile($prompt),
        ];
    }

    public function pickMusicMode(string $prompt): string
    {
        $t = strtolower($prompt);
        if (preg_match('/misteri|tegang|horor|seram|suspense|curiga|detektif/', $t)) {
            return 'misteri';
        }
        if (preg_match('/sedih|lembut|tenang|kalem|sendu|romantis|soft|slow|piano/', $t)) {
            return 'soft';
        }

        return 'komedi';
    }

    public function pickAmbienceProfile(string $prompt): string
    {
        $t = strtolower($prompt);
        if (preg_match('/dalam|indoor|ruang|interior|warung|kedai|dapur|kompor/', $t)) {
            return 'indoor_warung';
        }
        if (preg_match('/malam|night|sepi|sunyi|ronda/', $t)) {
            return 'night_outdoor';
        }

        return 'outdoor_kampung';
    }

    /** @param array<string,mixed> $sceneAudio */
    public function resolveMusicMode(array $sceneAudio, string $fallback = 'komedi'): string
    {
        $back = is_array($sceneAudio['backsound'] ?? null) ? $sceneAudio['backsound'] : [];
        if (($back['mode'] ?? 'generate_new') === 'off') {
            return 'off';
        }
        $mode = (string) ($back['resolved_music_mode'] ?? $this->pickMusicMode((string) ($back['prompt_hint'] ?? '')));
        $cacheKey = (string) ($back['cache_key'] ?? '');
        if ($cacheKey !== '') {
            Cache::rememberForever('kriukarta:audio:'.$cacheKey, fn () => ['music_mode' => $mode, 'prompt_hint' => (string) ($back['prompt_hint'] ?? '')]);
        }

        return in_array($mode, ['komedi', 'soft', 'misteri', 'off'], true) ? $mode : $fallback;
    }

    /**
     * Petakan baris SFX JSON (id/description/sync_to) ke nama suara pustaka lokal.
     *
     * @param  array<string,mixed>|string  $row
     */
    public function soundFor(array|string $row): ?string
    {
        $text = is_array($row)
            ? (($row['id'] ?? '').' '.($row['description'] ?? '').' '.($row['sync_to'] ?? '').' '.($row['sync'] ?? ''))
            : $row;
        $rules = [
            'langkah' => '/footstep|footsteps|langkah|steps|step_bounce|light_jog|brisk_walk|jalan kaki|berlari|berjalan|jog\b/iu',
            'kring' => '/bell|lonceng|kring|gemerincing|chime/iu',
            'dering' => '/phone ring|phone_call|dering|ringing|telepon|call_ring/iu',
            'getar' => '/buzz|getar|vibrat/iu',
            'gigit' => '/bite|gigit|kunyah|kriuk|munch|chew|makan|bakwan|crunch/iu',
            'koin' => '/coin|koin|uang|pay|bayar|rupiah|payment/iu',
            'ketuk' => '/knock|ketuk|tok tok|tap/iu',
            'tepuk' => '/clap|tepuk/iu',
            'motor' => '/motor|engine|mesin/iu',
            'peluit' => '/whistle|peluit/iu',
            'meong' => '/meong|meow/iu',
        ];
        foreach ($rules as $sound => $pattern) {
            if (preg_match($pattern, $text)) {
                return $sound;
            }
        }

        return null;
    }

    /**
     * @param  array<int,mixed>  $rows
     * @return array<int,string>
     */
    public function soundsFor(array $rows, int $limit = 6): array
    {
        $sounds = [];
        foreach ($rows as $row) {
            if (! is_array($row) && ! is_string($row)) {
                continue;
            }
            $sound = $this->soundFor($row);
            if ($sound !== null && ! in_array($sound, $sounds, true)) {
                $sounds[] = $sound;
            }
            if (count($sounds) >= $limit) {
                break;
            }
        }

        return $sounds;
    }

    public function defaultBacksoundPrompt(string $label, string $timeOfDay, int $index): string
    {
        $open = $index === 0 ? 'Musik pembuka ' : 'Musik ';
        $time = match (true) {
            str_contains($timeOfDay, 'morning') => 'pagi',
            str_contains($timeOfDay, 'night') => 'malam',
            str_contains($timeOfDay, 'sunset') || str_contains($timeOfDay, 'evening') => 'sore',
            default => 'siang',
        };

        return $open.$time.' yang ceria, ringan, dan hidup untuk komedi kehidupan sehari-hari KRIUKARTA di '.$label.', tempo sedang, mudah di-ducking saat dialog.';
    }

    public function defaultAmbiencePrompt(string $label, string $archetype, string $timeOfDay): string
    {
        if (preg_match('/dalam|interior|indoor|warung|rumah|pos/', $archetype)) {
            return 'Suasana dalam ruang '.$label.' yang hangat: dengung pelan ruangan, aktivitas kecil, dan ambience natural tanpa menutupi dialog.';
        }

        return 'Suasana luar '.$label.' yang hidup: angin pelan, dedaunan, dan kehidupan kampung yang halus pada '.$timeOfDay.'.';
    }
}
