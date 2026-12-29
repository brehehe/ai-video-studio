<?php

namespace App\Services\Nonu;

use App\Jobs\RunNonuProjectJob;
use App\Models\Character;
use App\Models\ElevenAccount;
use App\Models\ProjectScene;
use App\Models\StudioTask;
use App\Models\User;
use App\Models\VideoProject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alur "Konsep + Judul → Video" Kriukarta:
 * naskah AI → gambar adegan (latar vektor + potongan tokoh) → suara ElevenLabs → HyperFrames 2D CPU.
 */
class KriukartaConcept
{
    public function __construct(
        private KriukartaStudio $studio,
        private ConceptDirector $director,
        private NonuProjectManager $manager,
        private KriukartaChoreography $choreography,
        private KriukartaLocationDesigner $locations,
        private KriukartaAudioDesigner $audioDesigner,
    ) {}

    /**
     * Lengkapi satu adegan dengan koreografi visual & posisi tokoh.
     *
     * @param  array<string,mixed>  $scene
     * @return array<string,mixed>
     */
    public function prepareScene(array $scene, string $ratio, int $index = 0): array
    {
        $scene = $this->choreography->enrich($scene, $index);
        $blocking = is_array($scene['blocking'] ?? null) ? $scene['blocking'] : [];
        $props = array_values(array_filter(array_map('strval', (array) ($scene['props'] ?? []))));
        $layers = $this->studio->layout((array) $scene['cast'], $ratio, $blocking, $props);
        $scene['background'] = $scene['setting'];
        $scene['layers'] = $layers;
        $scene['table'] = $this->studio->tableNeeded($layers, $props);
        $scene['camera'] = count($layers) >= 3 ? 'lebar' : (count($layers) === 2 ? 'dua_tokoh' : 'dekat');

        return $scene;
    }

    /**
     * @param  array{title:string,concept:string,duration_sec:int,ratio:string,cast_ids:array<int,string>,caption?:string,title_mode?:string}  $input
     * @return array<string,mixed>
     */
    public function generate(User $user, array $input): array
    {
        $this->ensureInstalled($user);
        $selected = $this->selectedNames($user, $input['cast_ids'] ?? []);
        $plan = $this->director->generate([
            'title' => $input['title'],
            'concept' => $input['concept'],
            'duration_sec' => (int) $input['duration_sec'],
            'cast' => $selected,
        ]);
        $decorated = $this->decorate($user, $plan, $input);
        $token = (string) Str::uuid();
        Cache::put('kriukarta:plan:'.$token, ['user_id' => $user->id, 'input' => $input, 'plan' => $decorated], Carbon::now()->addMinutes(90));
        $decorated['plan_token'] = $token;

        return $decorated;
    }

    /**
     * @param  array{title:string,concept:string,duration_sec:int,ratio:string,cast_ids:array<int,string>,caption?:string,title_mode?:string,plan_token?:?string}  $input
     */
    public function run(User $user, array $input, ?string $idempotencyKey = null): VideoProject
    {
        return $this->materialize($user, $input, null, $idempotencyKey);
    }

    /**
     * Bangun proyek secara sinkron. Bila $placeholderId diisi (jalur antrean web),
     * hasilnya digabung ke proyek placeholder lalu pipeline dijadwalkan.
     *
     * @param  array{title:string,concept:string,duration_sec:int,ratio:string,cast_ids:array<int,string>,caption?:string,title_mode?:string,plan_token?:?string}  $input
     */
    public function materialize(User $user, array $input, ?string $placeholderId = null, ?string $idempotencyKey = null): VideoProject
    {
        $key = 'kriukarta-'.($idempotencyKey ?: Str::uuid());
        if ($placeholderId === null) {
            $existing = VideoProject::query()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }
        }
        $this->ensureInstalled($user);
        $plan = null;
        if (! empty($input['plan_token'])) {
            $cached = Cache::get('kriukarta:plan:'.$input['plan_token']);
            if (is_array($cached) && (int) ($cached['user_id'] ?? 0) === (int) $user->id) {
                $plan = $cached['plan'];
            }
        }
        if (! is_array($plan) || empty($plan['scenes'])) {
            $plan = $this->generate($user, $input);
        }

        $byName = [];
        foreach ($this->studio->characters($user) as $c) {
            $byName[$c->name] = $c;
        }
        $usedNames = [];
        foreach ($plan['scenes'] as $scene) {
            foreach ((array) $scene['cast'] as $name) {
                $usedNames[$name] = true;
            }
        }
        $castChars = [];
        foreach (array_keys($usedNames) as $name) {
            if (! isset($byName[$name])) {
                throw ValidationException::withMessages(['cast_ids' => 'Tokoh Kriukarta tidak ditemukan: '.$name]);
            }
            $castChars[] = $byName[$name];
        }
        if ($castChars === []) {
            throw ValidationException::withMessages(['concept' => 'Tidak ada tokoh yang tampil dalam adegan.']);
        }

        [$speechModel, $elevenVoices, $elevenSettings] = $this->voiceSetup($user, $castChars);
        $ratio = in_array($input['ratio'] ?? '16:9', ['16:9', '9:16', '1:1'], true) ? (string) ($input['ratio'] ?? '16:9') : '16:9';
        $caption = in_array($input['caption'] ?? 'burned_and_srt', ['burned_and_srt', 'srt_only', 'none'], true) ? (string) ($input['caption'] ?? 'burned_and_srt') : 'burned_and_srt';
        $titleMode = ($input['title_mode'] ?? 'hook') === 'none' ? 'none' : 'hook';

        $rows = [];
        $images = [];
        $hfScenes = [];
        $sfxCues = [];
        $voicesLocal = [];
        $focusList = [];
        $cumMs = 0;
        $musicMode = null;
        $audioDesign = [];
        foreach ($plan['scenes'] as $i => $scene) {
            $scene = $this->choreography->enrich($scene, $i);
            $blocking = is_array($scene['blocking'] ?? null) ? $scene['blocking'] : [];
            $props = array_values(array_filter(array_map('strval', (array) ($scene['props'] ?? []))));
            $layers = $this->studio->layout((array) $scene['cast'], $ratio, $blocking, $props);
            $scene['table'] = $this->studio->tableNeeded($layers, $props);
            $motionPaths = is_array($scene['motion_paths'] ?? null) ? $scene['motion_paths'] : [];
            $flipMap = is_array($scene['flip_map'] ?? null) ? $scene['flip_map'] : [];
            $secondaryMap = is_array($scene['secondary_motion'] ?? null) ? $scene['secondary_motion'] : [];
            $envMotion = is_array($scene['environment_motion'] ?? null) ? $scene['environment_motion'] : [];
            $expressions = is_array($scene['expressions'] ?? null) ? $scene['expressions'] : [];
            $expressionTransitions = is_array($scene['expression_transitions'] ?? null) ? $scene['expression_transitions'] : [];
            $locSystem = is_array($scene['location_system'] ?? null) ? $scene['location_system'] : [];
            $design = $this->locations->ensure($locSystem, (string) ($scene['archetype'] ?? $scene['setting'] ?? 'gang'));
            $backgroundRel = $design['background_rel'];
            $focus = [];
            $hfLayers = [];
            foreach ($layers as $layer) {
                $char = $byName[$layer['name']] ?? null;
                if (! $char) {
                    continue;
                }
                $focus[$layer['name']] = $layer['focus'];
                $path = is_array($motionPaths[$layer['name']] ?? null) ? $motionPaths[$layer['name']] : [];
                $hfLayers[] = [
                    'name' => $layer['name'], 'image' => $char->asset_path,
                    'x' => $layer['x'], 'bottom' => $layer['bottom'], 'height' => $layer['height'],
                    'flip' => (bool) ($flipMap[$layer['name']] ?? false),
                    'posture' => $layer['posture'] ?? 'berdiri',
                    'motion_path' => count($path) >= 2 ? $path : null,
                    'secondary' => array_values(array_map('strval', (array) ($secondaryMap[$layer['name']] ?? []))),
                    'expression' => (string) ($expressions[$layer['name']] ?? 'focused_rushed'),
                    'expression_transition' => is_array($expressionTransitions[$layer['name']] ?? null) ? $expressionTransitions[$layer['name']] : null,
                ];
            }
            $layers = array_values(array_filter($layers, fn ($l) => isset($byName[$l['name']])));
            if ($layers === []) {
                throw ValidationException::withMessages(['concept' => 'Adegan '.($i + 1).' tidak memiliki tokoh yang valid.']);
            }
            $assetId = $this->composeScene($user, $plan, $scene, $layers, $i, $backgroundRel);
            $images[] = $assetId;
            $focusList[] = $focus;
            $lines = [];
            foreach ((array) $scene['lines'] as $line) {
                $lines[] = ['speaker' => (string) $line['speaker'], 'words' => (string) $line['words']];
            }
            $sceneChars = [];
            foreach ($layers as $layer) {
                $char = $byName[$layer['name']];
                $sceneChars[] = $char->id;
                if ($char->voice_profile_id) {
                    $voicesLocal[] = $char->voice_profile_id;
                }
                if ($speechModel !== 'local' && isset($elevenVoices[$char->name])) {
                    // sudah dipetakan di voiceSetup
                }
            }
            $camera = count($layers) >= 3 ? 'lebar' : (count($layers) === 2 ? 'dua_tokoh' : 'dekat');
            $rows[] = [
                'duration_sec' => (float) $scene['duration_sec'],
                'asset_id' => $assetId,
                'character_ids' => $sceneChars,
                'narration_text' => ($lines !== [] ? implode("\n", array_map(fn ($l) => $l['speaker'].': "'.$l['words'].'"', $lines)) : trim('[Tanpa dialog] '.$scene['action'])) ?: '[Tanpa dialog]',
                'illustration' => (string) $scene['action'],
                'action_emotion' => mb_substr((string) $scene['action'], 0, 250),
                'camera' => $camera,
                'art' => [
                    'cast' => $focus, 'detail' => null, 'steam' => false, 'camera' => $camera,
                    'sfx' => '', 'title' => (string) $scene['title'], 'lines' => $lines,
                ],
            ];
            $sceneDurMs = (int) round(((float) $scene['duration_sec']) * 1000);
            $beats = [];
            if (! empty($scene['fx'])) {
                $lastId = 's'.($i + 1).'_'.count($lines);
                $beats[] = [
                    'type' => 'fx', 'line' => $lastId, 'offset_ms' => 120, 'duration_ms' => 1100,
                    'text' => (string) $scene['fx'], 'x' => 0.5, 'y' => 0.3, 'size' => 165,
                    'color' => '#FFD23F', 'rotate' => -6,
                ];
                if (preg_match('/BRAK|DOR|BANG|DUAR|JREng|JRENG|JEDAR/iu', (string) $scene['fx'])) {
                    $beats[] = ['type' => 'shake', 'line' => $lastId, 'offset_ms' => 150, 'duration_ms' => 420, 'intensity' => 16];
                }
            }
            $actions = [];
            $hasEat = false;
            foreach ((array) ($scene['details'] ?? []) as $detail) {
                $type = (string) ($detail['type'] ?? '');
                $li = max(0, min(max(1, count($lines)) - 1, (int) ($detail['at_line'] ?? 0)));
                $lineId = 's'.($i + 1).'_'.($li + 1);
                $offset = (int) ($detail['offset_ms'] ?? 0);
                $actDur = (int) ($detail['duration_ms'] ?? 1500);
                $base = ['type' => $type, 'line' => $lineId, 'offset_ms' => $offset, 'duration_ms' => $actDur];
                if ($type === 'call_split') {
                    $actions[] = $base + ['left' => (string) $detail['left'], 'right' => (string) $detail['right']];
                    $sfxCues[] = ['sound' => 'dering', 'line_id' => $lineId, 'offset_ms' => $offset, 'gain' => 0.6];
                    if ($sceneDurMs > 5200) {
                        $sfxCues[] = ['sound' => 'dering', 'line_id' => $lineId, 'offset_ms' => $offset + 1800, 'gain' => 0.55];
                    }
                } elseif ($type === 'phone_buzz') {
                    $actions[] = $base + ['target' => (string) $detail['target']];
                    $sfxCues[] = ['sound' => 'getar', 'line_id' => $lineId, 'offset_ms' => $offset + 100, 'gain' => 0.65];
                    if ($actDur > 1300) {
                        $sfxCues[] = ['sound' => 'getar', 'line_id' => $lineId, 'offset_ms' => $offset + 1000, 'gain' => 0.6];
                    }
                } elseif ($type === 'eat') {
                    $hasEat = true;
                    $actions[] = $base + ['target' => (string) $detail['target'], 'bites' => (int) ($detail['bites'] ?? 3)];
                    foreach ([600, 1450, 2300] as $k => $off) {
                        if ($k < (int) ($detail['bites'] ?? 3)) {
                            $sfxCues[] = ['sound' => 'gigit', 'line_id' => $lineId, 'offset_ms' => $offset + $off, 'gain' => 0.7];
                        }
                    }
                } elseif ($type === 'pay') {
                    $actions[] = $base + ['from' => (string) $detail['from'], 'to' => (string) $detail['to']];
                    $sfxCues[] = ['sound' => 'koin', 'line_id' => $lineId, 'offset_ms' => $offset + 700, 'gain' => 0.75];
                } elseif ($type === 'gesture') {
                    $actions[] = $base + ['kind' => (string) ($detail['kind'] ?? 'point'), 'target' => (string) $detail['target']];
                }
            }
            foreach ((array) ($scene['extra_sfx'] ?? []) as $k => $sound) {
                if (is_string($sound) && $sound !== '') {
                    $sfxCues[] = ['sound' => $sound, 'at_ms' => $cumMs + 350 + $k * 430, 'gain' => 0.55];
                }
            }
            $hfScenes[] = [
                'background' => $backgroundRel,
                'layers' => $hfLayers,
                'focus_map' => array_map(fn ($p) => [$p['x'], $p['y']], $focus),
                'focus_scale' => count($layers) >= 3 ? 1.16 : 1.13,
                'beats' => $beats,
                'actions' => $actions,
                'table' => (bool) ($scene['table'] ?? false),
                'parallax' => $scene['parallax'] ?? ['dir' => 'drift', 'strength' => 0.014],
                'environment_motion' => $envMotion,
                'split_screen' => $scene['split_screen'] ?? ['enabled' => false],
                'fresh_design_twist' => $locSystem['fresh_design_twist'] ?? null,
                'location' => ['id' => $design['location_id'], 'archetype' => $design['archetype'], 'mode' => $design['mode'], 'svg' => $design['svg_rel']],
            ];
            $audio = is_array($scene['audio'] ?? null) ? $scene['audio'] : [];
            $sceneMusic = $this->audioDesigner->resolveMusicMode($audio, 'komedi');
            if ($musicMode === null && $sceneMusic !== 'off') {
                $musicMode = $sceneMusic;
            }
            $audioDesign[] = [
                'scene' => $i + 1, 'music_mode' => $sceneMusic,
                'backsound' => $audio['backsound']['cache_key'] ?? null,
                'ambience' => $audio['ambience']['cache_key'] ?? null,
            ];
            if (in_array('Kasbon', (array) $scene['cast'], true) && ! $hasEat && empty($scene['extra_sfx']) && $sceneDurMs > 2600) {
                $firstLine = 's'.($i + 1).'_1';
                $sfxCues[] = ['sound' => 'kring', 'line_id' => $firstLine, 'offset_ms' => 350, 'gain' => 0.55];
                $sfxCues[] = ['sound' => 'meong', 'line_id' => $firstLine, 'offset_ms' => 900, 'gain' => 0.62];
            }
            $cumMs += $sceneDurMs;
        }

        $musicMode = $musicMode ?: 'komedi';
        $title = mb_substr(trim((string) $plan['title']), 0, 120);
        $scriptText = $this->scriptText($plan, $ratio);
        $artwork = [
            'warung_audio' => false,
            'speech_model' => $speechModel,
            'eleven_voices' => $elevenVoices,
            'eleven_settings' => $elevenSettings,
            'motion' => false,
            'full_motion' => false,
            'gpu_provider' => 'auto',
            'renderer' => 'remotion',
            'hyperframes' => ['enabled' => true, 'title' => $title, 'engine' => 'kriukarta_2d_layers', 'scenes' => $hfScenes],
            'motion_prompts' => [], 'motion_prompt_continues' => [], 'motion_ranges' => [], 'motion_takes' => [],
            'motion_resolution' => 'high', 'motion_steps' => 36, 'no_stills' => false, 'position_lock' => [],
            'script' => $scriptText, 'style' => $plan['style'], 'genre' => 'Komedi keseharian', 'location' => 'Kriukarta · Gang Celetuk & Warung Bu Taktik',
            'portraits' => [], 'images' => $images, 'voices' => array_values(array_unique($voicesLocal)), 'focus' => $focusList, 'sfx_cues' => $sfxCues,
            'audio_design' => $audioDesign,
            'kriukarta' => ['source' => $plan['source'] ?? 'llm', 'logline' => $plan['logline'] ?? '', 'concept' => $plan['concept'] ?? ''],
        ];
        $charInputs = array_map(fn (Character $c) => ['id' => $c->id], $castChars);
        $project = $this->manager->createProject($user, [
            'title' => $title,
            'visual_style' => '2d_cartoon',
            'narrative_raw' => trim(($plan['logline'] ?? '')."\n\n".($plan['concept'] ?? '')),
            'ratio' => $ratio,
            'characters' => $charInputs,
            'scenes' => $rows,
            'title_mode' => $titleMode,
            'title_text' => $title,
            'production_mode' => 'full_automatic',
            'bgm' => $musicMode !== 'off',
            'music_mode' => $musicMode,
            'sfx' => true,
            'resolution' => 'fullhd',
            'caption' => $caption,
            'artwork' => $artwork,
        ], [], [], $placeholderId !== null ? 'kriukarta-tmp-'.Str::uuid() : $key, true, $placeholderId === null);

        if ($placeholderId === null) {
            return $project;
        }
        $placeholder = VideoProject::query()->where('user_id', $user->id)->findOrFail($placeholderId);
        $temp = $project;
        DB::transaction(function () use ($placeholder, $temp, $input): void {
            ProjectScene::query()->where('project_id', $temp->id)->update(['project_id' => $placeholder->id]);
            $options = $temp->options;
            if (! empty($input['preview'])) {
                $options['preview'] = [
                    'episode_id' => $input['preview_episode_id'] ?? null,
                    'scene_index' => $input['preview_scene_index'] ?? null,
                    'scene_id' => $input['preview_scene_id'] ?? null,
                ];
            }
            $placeholder->update([
                'title' => $temp->title, 'narrative_raw' => $temp->narrative_raw, 'visual_style' => $temp->visual_style,
                'status' => 'processing', 'stage' => 'queued', 'progress' => 2,
                'message' => 'Naskah & adegan siap, masuk antrean render…',
                'options' => $options, 'settings' => $temp->settings,
            ]);
            $temp->delete();
        });
        Storage::disk(NonuStorage::disk())->deleteDirectory(NonuStorage::projectRel($temp->id));
        RunNonuProjectJob::dispatch($placeholder->id)->onQueue((string) config('animation.queue', 'animation'));

        return $placeholder->fresh();
    }

    private function ensureInstalled(User $user): void
    {
        if ($this->studio->characters($user)->count() >= 15) {
            return;
        }
        if ((int) $this->studio->owner()?->id === (int) $user->id) {
            $this->studio->install();
        }
    }

    /**
     * @param  array<int,string>  $ids
     * @return array<int,string>
     */
    private function selectedNames(User $user, array $ids): array
    {
        $ids = array_values(array_filter($ids));
        if ($ids === []) {
            return [];
        }
        $chars = $this->studio->characters($user)->keyBy('id');
        $names = [];
        foreach ($ids as $id) {
            if ($chars->has($id)) {
                $names[] = (string) $chars->get($id)->name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @return array{0:string,1:array<string,string>,2:array<string,array<string,mixed>>}
     */
    private function voiceSetup(User $user, array $castChars): array
    {
        $available = [];
        foreach (ElevenAccount::query()->where('user_id', $user->id)->where('enabled', true)->get() as $acc) {
            foreach ((array) ($acc->voices ?? []) as $voice) {
                if (! empty($voice['id'])) {
                    $available[(string) $voice['id']] = true;
                }
            }
        }
        $voices = [];
        $settings = [];
        $allReady = $available !== [];
        foreach ($castChars as $char) {
            $profile = $char->appearance['voice_profile'] ?? [];
            if (($profile['type'] ?? '') !== 'tts') {
                continue;
            }
            $id = (string) ($profile['voice_id'] ?? '');
            if ($id === '' || ! isset($available[$id])) {
                $allReady = false;
                break;
            }
            $voices[$char->name] = $id;
            $settings[$char->name] = ElevenSpeech::voiceSettings((array) ($profile['settings'] ?? []));
        }
        if (! $allReady || $voices === []) {
            return ['local', [], []];
        }

        return ['eleven_multilingual_v2', $voices, $settings];
    }

    /**
     * @param  array<string,mixed>  $scene
     * @param  array<int,array<string,mixed>>  $layers
     */
    private function composeScene(User $user, array $plan, array $scene, array $layers, int $index, ?string $backgroundRel = null): string
    {
        $task = new StudioTask;
        $task->id = (string) Str::uuid();
        $rel = 'nonu/assets/'.$user->id.'/'.$task->id.'.jpg';
        $abs = NonuStorage::abs($rel);
        $bgAbs = $backgroundRel ? NonuStorage::abs($backgroundRel) : '';
        if ($bgAbs === '' || ! is_file($bgAbs)) {
            $bgAbs = $this->studio->backgroundAbs((string) ($scene['setting'] ?? 'gang'));
        }
        $this->studio->composite($bgAbs, $layers, $abs);
        $task->fill([
            'user_id' => $user->id, 'kind' => 'illustration', 'status' => 'ready', 'path' => $rel,
            'input' => [
                'kind' => 'illustration', 'upload' => true, 'style' => '2d', 'shape' => 'landscape',
                'prompt' => mb_substr($plan['title'].' · Adegan '.($index + 1).' · '.$scene['action'], 0, 500),
                'kriukarta' => true, 'setting' => $scene['setting'],
            ],
            'result' => [
                'sha256' => hash_file('sha256', $abs), 'model' => 'Kriukarta 2D Scene Composer',
                'vision' => ['description' => mb_substr($plan['title'].' — '.$scene['action'], 0, 400)],
            ],
        ]);
        $task->save();

        return $task->id;
    }

    /**
     * @param  array<string,mixed>  $plan
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private function decorate(User $user, array $plan, array $input): array
    {
        $ratio = in_array($input['ratio'] ?? '16:9', ['16:9', '9:16', '1:1'], true) ? (string) ($input['ratio'] ?? '16:9') : '16:9';
        $scenes = [];
        foreach ($plan['scenes'] as $i => $scene) {
            $scenes[] = $this->prepareScene($scene, $ratio, $i);
        }
        $plan['scenes'] = $scenes;
        $plan['ratio'] = $ratio;
        $plan['style'] = (string) config('kriukarta.style');
        $plan['slogan'] = (string) config('kriukarta.slogan');
        $plan['cast_ids'] = $input['cast_ids'] ?? [];

        return $plan;
    }

    /** @param array<string,mixed> $plan */
    private function scriptText(array $plan, string $ratio): string
    {
        $text = "Judul: {$plan['title']}\nGenre: Komedi keseharian\nVisual: {$plan['style']}\nDurasi: {$plan['duration_sec']} detik\nRasio: {$ratio}\nLokasi: Kriukarta — Gang Celetuk / Warung Bu Taktik\n\n";
        $text .= "## Karakter\n";
        $seen = [];
        foreach ($plan['scenes'] as $scene) {
            foreach ($scene['cast'] as $name) {
                $seen[$name] = true;
            }
        }
        $catalog = collect($this->studio->catalog())->keyBy('name');
        foreach (array_keys($seen) as $name) {
            $row = $catalog->get($name);
            if ($row) {
                $text .= "- {$row['name']} ({$row['age']}) — {$row['role']}. {$row['look']}\n";
            }
        }
        $cursor = 0.0;
        foreach ($plan['scenes'] as $i => $scene) {
            $start = $cursor;
            $cursor += (float) $scene['duration_sec'];
            $text .= sprintf("\nScene %02d — %s\nDurasi: %.1f–%.1f detik\nLatar: %s\nAksi: %s\nDialog\n", $i + 1, $scene['title'], $start, $cursor, $scene['setting'], $scene['action']);
            foreach ($scene['lines'] as $line) {
                $text .= "{$line['speaker']}: “{$line['words']}”\n";
            }
            if (! empty($scene['fx'])) {
                $text .= "Efek: {$scene['fx']}\n";
            }
        }

        return $text;
    }
}
