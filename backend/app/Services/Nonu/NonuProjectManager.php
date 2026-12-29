<?php

namespace App\Services\Nonu;

use App\Jobs\RunNonuProjectJob;
use App\Models\Character;
use App\Models\ProjectScene;
use App\Models\StudioTask;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Animation\AnimationCatalog;
use App\Services\Animation\KaggleQuota;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NonuProjectManager
{
    public const BUSY = ['processing', 'rendering_kaggle'];

    public function __construct(
        private NonuScriptParser $parser,
        private CharacterVault $vault,
    ) {}

    /**
     * @param  array<string,mixed>  $data
     * @param  array<int,UploadedFile>  $sceneFiles  index scene (0-based) => file
     * @param  array<int,UploadedFile>  $globalFiles  daftar ilustrasi umum (dipetakan berurutan)
     */
    public function createProject(User $user, array $data, array $sceneFiles = [], array $globalFiles = [], ?string $idempotencyKey = null, bool $illustrated = false, bool $dispatch = true): VideoProject
    {
        if ($idempotencyKey) {
            $existing = VideoProject::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }
        $parent = ! empty($data['parent_id']) ? VideoProject::where('user_id', $user->id)->findOrFail($data['parent_id']) : null;
        $images = [];
        foreach (array_merge([$data['global_asset_id'] ?? null], array_column($data['scenes'] ?? [], 'asset_id')) as $assetId) {
            if ($assetId) {
                $images[$assetId] = StudioTask::imageFor($user, $assetId);
            }
        }
        $paste = trim((string) ($data['paste_text'] ?? ''));
        $parsed = $paste !== '' ? $this->parser->parseStructured($paste) : null;
        $title = trim((string) ($data['title'] ?? '')) ?: trim((string) ($parsed['title'] ?? ''));
        $narrative = trim((string) ($data['narrative_raw'] ?? '')) ?: trim((string) ($parsed['narrative_raw'] ?? ''));
        $style = (string) ($data['visual_style'] ?? '') ?: (string) ($parsed['visual_style'] ?? '3d_cartoon');
        if (! in_array($style, NonuScriptParser::STYLES, true)) {
            $style = '3d_cartoon';
        }

        $charInputs = $data['characters'] ?? null;
        if (! is_array($charInputs)) {
            $charInputs = [];
        }
        if (empty($charInputs) && $parsed && ! empty($parsed['characters'])) {
            $charInputs = $parsed['characters'];
        }
        $voiceMap = is_array($data['voice_over'] ?? null) ? $data['voice_over'] : [];
        if ($parsed && ! empty($parsed['voice_over'])) {
            $voiceMap = array_merge($parsed['voice_over'], $voiceMap);
        }
        // terapkan voice map ke input karakter baru berdasarkan nama
        foreach ($charInputs as $i => $ci) {
            if (! is_array($ci) || ! empty($ci['id'])) {
                continue;
            }
            $key = CharacterVault::normalizeName((string) ($ci['name'] ?? ''));
            if ($key !== '' && ! empty($voiceMap[$key]) && NonuVoiceMapper::isVoice($voiceMap[$key])) {
                $charInputs[$i]['voice_profile_id'] = $voiceMap[$key];
            }
        }
        $narratorVoice = NonuVoiceMapper::narratorVoice($data['narrator_voice'] ?? ($voiceMap['narrator'] ?? null));
        $title = $title !== '' ? mb_substr($title, 0, 120) : 'Video NONU';
        if ($narrative === '' && ! empty($data['scenes'])) {
            $narrative = implode("\n", array_map(fn ($row) => is_array($row) ? ($row['narration_text'] ?? '') : (string) $row, $data['scenes']));
        }
        if (trim($narrative) === '' && ! empty($data['recordings'])) {
            $narrative = 'Rekaman suara';
        }
        if ($narrative === '' && empty($charInputs)) {
            throw ValidationException::withMessages(['narrative_raw' => 'Tulis narasi atau pilih/tambahkan minimal satu karakter.']);
        }
        if ($narrative === '') {
            $names = array_map(fn ($c) => trim((string) ($c['name'] ?? 'Tokoh')), $charInputs);
            $who = $names[0] ?? 'Tokoh';
            $narrative = "Suatu hari, {$who} bersiap untuk cerita {$title}. ".(count($names) > 1 ? implode(' dan ', array_slice($names, 1)).' ikut serta. ' : '').'Cerita berjalan hangat sampai selesai.';
        }

        $titleMode = $data['title_mode'] ?? 'hook';
        if (! in_array($titleMode, ['hook', 'none'], true)) {
            $titleMode = 'hook';
        }
        $productionMode = $data['production_mode'] ?? 'full_automatic';
        if (! in_array($productionMode, ['full_automatic', 'semi_automatic', 'manual_director'], true)) {
            $productionMode = 'full_automatic';
        }
        $options = [
            'narrator_voice' => $narratorVoice,
            'bgm' => array_key_exists('bgm', $data) ? filter_var($data['bgm'], FILTER_VALIDATE_BOOLEAN) : true,
            'title_mode' => $titleMode,
            'title_text' => mb_substr(trim((string) ($data['title_text'] ?? '')), 0, 120),
            'production_mode' => $productionMode,
            'intro_text' => mb_substr(trim((string) ($data['intro_text'] ?? '')), 0, 240),
            'outro_text' => mb_substr(trim((string) ($data['outro_text'] ?? '')), 0, 240),
            'fps' => 30,
            'ratio' => $data['ratio'] ?? '9:16',
            'parent_id' => $parent?->id,
            'global_asset_id' => $data['global_asset_id'] ?? null,
            'director' => ($data['kind'] ?? '') === 'storyboard' ? 'qwen3:4b' : 'manual',
            'quality' => 'final',
            'music_mode' => $data['music_mode'] ?? 'soft',
            'sfx' => filter_var($data['sfx'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'resolution' => $data['resolution'] ?? 'hd',
            'caption' => $data['caption'] ?? 'burned_and_srt',
        ];

        if ($illustrated) {
            $options['artwork'] = $data['artwork'];
            $options['director'] = 'illustrated_script';
        }
        $characters = $this->vault->resolveForProject($user, $charInputs, $style, false);
        $charactersById = [];
        foreach ($characters as $c) {
            $charactersById[$c->id] = $c;
        }

        // scene dari form per-scene atau hasil pecah narasi
        $inputScenes = is_array($data['scenes'] ?? null) ? $data['scenes'] : [];
        $scenes = [];
        if (! empty($inputScenes)) {
            foreach (array_values($inputScenes) as $i => $s) {
                $text = trim((string) (is_array($s) ? ($s['narration_text'] ?? '') : $s));
                if ($text === '' && ! empty($data['recordings'][$i])) {
                    $text = '[Transkripsi otomatis]';
                }
                if ($text === '') {
                    throw ValidationException::withMessages(['scenes' => 'Lengkapi teks atau unggah suara di setiap adegan.']);
                }
                $dur = is_array($s) && isset($s['duration_sec']) && is_numeric($s['duration_sec'])
                    ? max(2.0, min(20.0, (float) $s['duration_sec'])) : $this->parser->estimateDurationSec($text);
                $scenes[] = [
                    'narration_text' => $text,
                    'duration_sec' => $dur,
                    'direction' => is_array($s) ? array_intersect_key($s, array_flip(['camera', 'location', 'illustration', 'asset_id', 'source_scene_id', ...($illustrated ? ['art'] : [])])) : [],
                    'action_emotion' => is_array($s) ? trim((string) ($s['action_emotion'] ?? '')) : '',
                    'character_ids' => is_array($s) && is_array($s['character_ids'] ?? null) ? array_values($s['character_ids']) : null,
                ];
            }
        }
        if (empty($scenes)) {
            foreach ($this->parser->splitScenes($narrative) as $chunk) {
                $scenes[] = [
                    'narration_text' => $chunk,
                    'duration_sec' => $this->parser->estimateDurationSec($chunk),
                    'action_emotion' => '',
                    'character_ids' => null,
                ];
            }
        }
        if (empty($scenes)) {
            $scenes[] = ['narration_text' => $narrative, 'duration_sec' => $this->parser->estimateDurationSec($narrative), 'action_emotion' => '', 'character_ids' => null];
        }
        // batasi maksimum 10 scene; gabungkan sisanya ke scene terakhir
        while (count($scenes) > 10) {
            $last = array_pop($scenes);
            $scenes[count($scenes) - 1]['narration_text'] .= ' '.$last['narration_text'];
            $scenes[count($scenes) - 1]['duration_sec'] = min(20.0, max($scenes[count($scenes) - 1]['duration_sec'], $last['duration_sec']));
        }

        $charSpecs = array_map(fn (Character $c) => $this->vault->engineSpec($c, $style), $characters);
        $initialSettings = ['characters' => array_map(fn ($c) => [
            'character_id' => $c['character_id'], 'engine_id' => $c['id'], 'label' => $c['label'],
            'name' => $c['name'], 'voice' => $c['voice'], 'pitch' => $c['pitch'], 'speed' => $c['speed'],
            'age' => $c['age'], 'gender' => $c['gender'], 'style_type' => $c['style_type'],
            'shirt' => $c['shirt'], 'skin' => $c['skin'] ?? null,
        ], $charSpecs)];
        $project = DB::transaction(function () use ($user, $title, $narrative, $style, $options, $idempotencyKey, $scenes, $characters, $charactersById, $initialSettings) {
            $project = VideoProject::query()->create([
                'user_id' => $user->id, 'title' => $title, 'narrative_raw' => $narrative,
                'visual_style' => $style, 'status' => 'processing', 'stage' => 'queued', 'progress' => 0,
                'message' => 'Dalam antrean produksi…', 'options' => $options, 'settings' => $initialSettings,
                'idempotency_key' => $idempotencyKey,
            ]);
            foreach ($scenes as $i => $s) {
                $shotChars = $this->charactersForScene($s['narration_text'].' '.($s['action_emotion'] ?? ''), $s['character_ids'], $characters, $charactersById);
                $pivotId = $shotChars[0]['id'] ?? null;
                $emotion = $s['action_emotion'] ?: $this->deriveActionEmotion($s['narration_text']);
                $scene = ProjectScene::query()->create([
                    'project_id' => $project->id, 'scene_order' => $i + 1,
                    'narration_text' => $s['narration_text'], 'duration_sec' => $s['duration_sec'],
                    'parsed_scene_prompt' => [
                        'direction' => $s['direction'] ?? [],
                        'narration_text' => $s['narration_text'], 'action_emotion' => $emotion,
                        'character_ids' => array_map(fn ($c) => $c['id'], $shotChars),
                        'illustration' => false, 'analysis_status' => 'pending',
                    ],
                ]);
                foreach ($shotChars as $c) {
                    $scene->characters()->attach($c['id'], ['action_emotion' => $emotion]);
                }
            }

            return $project;
        });

        // simpan ilustrasi per scene (di luar transaksi agar file tidak menggantung jika gagal)
        $sceneModels = $project->scenes()->get();
        Storage::disk(NonuStorage::disk())->makeDirectory(NonuStorage::projectRel($project->id).'/illustrations');
        foreach ($sceneModels as $i => $scene) {
            $recording = $data['recordings'][$i] ?? null;
            if ($recording instanceof UploadedFile) {
                $recordingPath = $recording->store(NonuStorage::projectRel($project->id).'/audio', NonuStorage::disk());
                abort_unless($recordingPath, 503, 'Rekaman gagal disimpan.');
                $scene->update(['parsed_scene_prompt' => [...$scene->parsed_scene_prompt, 'recording' => $recordingPath]]);
            } elseif ($parent && ($originalId = $scene->parsed_scene_prompt['direction']['source_scene_id'] ?? null)) {
                $source = $parent->scenes()->find($originalId);
                if (! empty($source?->parsed_scene_prompt['recording']) && empty($data['scenes'][$i]['detach_audio'])) {
                    $scene->update(['parsed_scene_prompt' => [...$scene->parsed_scene_prompt, 'recording' => $source->parsed_scene_prompt['recording']]]);
                }
            }
            $file = $sceneFiles[$i] ?? null;
            $assetId = $scene->parsed_scene_prompt['direction']['asset_id'] ?? $options['global_asset_id'];
            if (! $file && $assetId && isset($images[$assetId])) {
                $image = $images[$assetId];
                $scene->update(['illustration_image_path' => $image->path, 'parsed_scene_prompt' => [
                    ...$scene->parsed_scene_prompt, 'source_asset_id' => $assetId, 'vision' => $image->result['vision'] ?? null,
                ]]);

                continue;
            }
            if (! $file && ! $globalFiles && empty($data['scenes'][$i]['detach_image']) && $parent && ($sourceId = $scene->parsed_scene_prompt['direction']['source_scene_id'] ?? null)) {
                $source = $parent->scenes()->find($sourceId);
                if ($source?->illustration_image_path) {
                    $scene->update(['illustration_image_path' => $source->illustration_image_path]);

                    continue;
                }
            }
            if (! $file && ! empty($globalFiles)) {
                $file = count($globalFiles) === 1 ? $globalFiles[0] : ($globalFiles[$i] ?? null);
            }
            if ($file instanceof UploadedFile && $file->isValid()) {
                $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
                if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $ext = 'png';
                }
                $name = sprintf('scene_%02d_%s.%s', $scene->scene_order, Str::lower(Str::random(6)), $ext);
                $path = Storage::disk(NonuStorage::disk())->putFileAs(NonuStorage::projectRel($project->id).'/illustrations', $file, $name);
                $scene->update(['illustration_image_path' => $path]);
            }
        }

        $fresh = $project->fresh();
        $fresh->wasRecentlyCreated = true;
        if ($dispatch) {
            RunNonuProjectJob::dispatch($fresh->id)->onQueue((string) config('animation.queue', 'animation'))->afterCommit();
        }

        return $fresh;
    }

    /**
     * @param  Character[]  $characters
     * @param  array<string,Character>  $byId
     * @return array<int,array{id:string,character_id:string,name:string,action_emotion:?string}>
     */
    private function charactersForScene(string $narration, ?array $explicitIds, array $characters, array $byId): array
    {
        $picked = [];
        if ($explicitIds !== null && $explicitIds !== []) {
            foreach ($explicitIds as $cid) {
                if (isset($byId[$cid])) {
                    $picked[$cid] = $byId[$cid];
                }
            }
        }
        if ($picked === [] && $characters !== []) {
            $low = ' '.mb_strtolower($narration).' ';
            foreach ($characters as $c) {
                $names = array_merge([$c->name], is_array($c->aliases) ? $c->aliases : []);
                foreach ($names as $n) {
                    $needle = mb_strtolower(ltrim(trim((string) $n), '@'));
                    if ($needle === '') {
                        continue;
                    }
                    $pattern = '/(?<![\p{L}\p{N}])@?'.preg_quote($needle, '/').'(?![\p{L}\p{N}])/iu';
                    if (preg_match($pattern, $low)) {
                        $picked[$c->id] = $c;
                        break;
                    }
                }
            }
        }
        if ($picked === [] && $characters !== []) {
            foreach (array_slice($characters, 0, min(2, count($characters))) as $c) {
                $picked[$c->id] = $c;
            }
        }

        return array_map(function (Character $c) use ($narration) {
            return [
                'id' => $c->id,
                'engine_id' => 'nc_'.substr(str_replace('-', '', $c->id), -12),
                'character_id' => $c->id, 'name' => $c->name,
                'action_emotion' => $this->deriveActionEmotion($narration),
            ];
        }, array_values($picked));
    }

    public function deriveActionEmotion(string $text): string
    {
        $t = mb_strtolower($text);
        $map = [
            'kaget|terkejut|kaget|wow' => 'kaget',
            'sedih|menangis|kecewa|murung' => 'sedih menunduk',
            'marah|kesal|jengkel' => 'marah menggeleng',
            'malu|tersipu|grogi' => 'malu menunduk',
            'bingung|heran|garuk' => 'bingung garuk kepala',
            'tertawa|tertawa|senang|gembira|ceria|tersenyum|ramah' => 'tersenyum ramah',
            'makan|menyantap|menyeruput|memesan|membeli' => 'memesan dengan ramah',
            'menunjuk|menunjukkan' => 'menunjuk dengan yakin',
            'melambai|berpamitan' => 'melambai ramah',
            'berjalan|datang|menghampiri' => 'berjalan santai',
            'berpikir|merenung' => 'berpikir tenang',
        ];
        foreach ($map as $pat => $label) {
            if (preg_match('/'.$pat.'/iu', $t)) {
                return $label;
            }
        }

        return 'berbicara dan bereaksi';
    }

    public function payload(VideoProject $p, bool $full = true): array
    {
        $p->loadMissing('scenes.characters');
        $settings = $p->settings ?? [];
        $scenesPayload = $p->scenes->map(function (ProjectScene $s) {
            $chars = $s->characters->map(fn (Character $c) => [
                'id' => $c->id, 'name' => $c->name, 'action_emotion' => $c->pivot->action_emotion,
            ])->values()->all();

            return [
                'id' => $s->id, 'scene_order' => $s->scene_order, 'narration_text' => $s->narration_text,
                'illustration_image_path' => $s->illustration_image_path,
                'illustration_url' => $s->illustration_image_path ? '/nonu/projects/'.$s->project_id.'/scenes/'.$s->id.'/illustration' : null,
                'parsed_scene_prompt' => $s->parsed_scene_prompt,
                'duration_sec' => $s->duration_sec, 'characters' => $chars,
            ];
        })->values()->all();

        $exports = [];
        if ($p->status === 'completed') {
            if (is_file(NonuStorage::workAbs($p->id).'/warung.zip')) {
                $exports[] = ['kind' => 'warung', 'label' => 'Audio Warung Sore · ZIP', 'url' => '/nonu/projects/'.$p->id.'/exports/warung'];
            }
            if (is_file(NonuStorage::workAbs($p->id).'/hyperframes.zip')) {
                $exports[] = ['kind' => 'hyperframes', 'label' => 'Proyek HyperFrames HTML · ZIP', 'url' => '/nonu/projects/'.$p->id.'/exports/hyperframes'];
            }
            foreach (['warung_bgm' => 'BGM Komedi (WAV)', 'warung_ambience' => 'Ambience Warung (WAV)', 'warung_sfx' => 'SFX Denting (WAV)'] as $kind => $label) {
                if (is_file(NonuStorage::workAbs($p->id).'/assets/'.match ($kind) {
                    'warung_bgm' => 'gerobak.wav', 'warung_ambience' => 'warung.wav', default => 'denting.wav'
                })) {
                    $exports[] = ['kind' => $kind, 'label' => $label, 'url' => '/nonu/projects/'.$p->id.'/exports/'.$kind];
                }
            }
            foreach (['mp4' => 'Video MP4', 'poster' => 'Poster', 'srt' => 'Subtitle SRT', 'ass' => 'Subtitle ASS', 'bundle' => 'Bundle ZIP', 'plan' => 'Plan JSON', 'qa_status' => 'QA Status', 'mix_report' => 'Mix Report', 'provenance' => 'Provenance', 'dialog_stem' => 'Dialog WAV', 'voice' => 'Timing suara', 'visual_qc' => 'QC Visual', 'render_report' => 'Render', 'clean' => 'Tanpa subtitle', 'no_music' => 'Tanpa musik'] as $kind => $label) {
                if ($kind === 'ass' && ($p->options['caption'] ?? '') === 'none') {
                    continue;
                }
                if (in_array($kind, ['clean', 'no_music'], true) && ! is_file(NonuStorage::workAbs($p->id).'/'.$kind.'.mp4')) {
                    continue;
                }
                $exports[] = ['kind' => $kind, 'label' => $label, 'url' => '/nonu/projects/'.$p->id.'/exports/'.$kind];
            }
        }
        $rawChars = $settings['characters'] ?? [];
        $charModels = Character::query()->whereIn('id', array_values(array_filter(array_map(fn ($c) => $c['character_id'] ?? null, $rawChars))))->get()->keyBy('id');
        $projectChars = collect($rawChars)->map(function ($c) use ($charModels, $p) {
            $cid = $c['character_id'] ?? null;
            $m = $cid ? $charModels->get($cid) : null;

            return [
                'id' => $cid, 'engine_id' => $c['engine_id'] ?? null, 'name' => $c['label'] ?? $c['name'] ?? '',
                'voice' => $c['voice'] ?? null, 'age' => $c['age'] ?? null, 'style_type' => $c['style_type'] ?? null,
                'gender' => $c['gender'] ?? null,
                'is_saved' => $m ? (bool) $m->is_saved : false,
                'owned' => $m ? ((int) $m->user_id === (int) $p->user_id && $m->user_id !== null) : false,
                'asset_url' => $cid ? '/nonu/characters/'.$cid.'/asset' : null,
            ];
        })->values()->all();

        $base = [
            'id' => $p->id, 'title' => $p->title, 'narrative_raw' => $p->narrative_raw,
            'visual_style' => $p->visual_style, 'status' => $p->status, 'stage' => $p->stage,
            'progress' => (int) $p->progress, 'message' => $p->message,
            'output_mp4_path' => $p->output_mp4_path,
            'has_video' => $p->status === 'completed' && $p->output_mp4_path,
            'video_url' => $p->status === 'completed' ? '/nonu/projects/'.$p->id.'/exports/mp4' : null,
            'poster_url' => $p->status === 'completed' ? '/nonu/projects/'.$p->id.'/exports/poster' : null,
            'options' => $full ? ($p->options ?? []) : array_diff_key($p->options ?? [], ['artwork' => true]),
            'artwork_style' => $p->options['artwork']['style'] ?? null,
            'created_at' => $p->created_at?->toIso8601String(), 'updated_at' => $p->updated_at?->toIso8601String(),
            'scenes_count' => count($scenesPayload),
            'characters_count' => count($projectChars),
            'exports' => $exports,
        ];
        if (! $full) {
            return $base;
        }

        return array_merge($base, [
            'scenes' => $scenesPayload,
            'characters' => $projectChars,
            'analysis' => $settings['analysis'] ?? [],
            'verified' => $settings['verified'] ?? null,
            'qa' => $settings['qa'] ?? null,
            'png_meta' => $settings['png_meta'] ?? null,
        ]);
    }

    public function projectPayload(VideoProject $p, bool $full = true): array
    {
        return $this->payload($p, $full);
    }

    public function render(VideoProject $p, array $overrides = []): VideoProject
    {
        if (in_array($p->status, self::BUSY, true)) {
            throw ValidationException::withMessages(['status' => 'Proyek masih diproses. Tunggu selesai atau batalkan dulu.']);
        }
        $options = array_merge($p->options ?? [], $overrides);
        $p->update([
            'status' => 'processing', 'stage' => 'queued', 'progress' => 0, 'message' => 'Dalam antrean produksi…',
            'options' => $options, 'settings' => array_filter($p->settings ?? [], fn ($k) => ! in_array($k, ['verified', 'qa', 'exports'], true), ARRAY_FILTER_USE_KEY),
        ]);
        RunNonuProjectJob::dispatch($p->id)->onQueue((string) config('animation.queue', 'animation'));

        return $p->fresh();
    }

    public function cancel(VideoProject $p): VideoProject
    {
        if (in_array($p->status, self::BUSY, true)) {
            $settings = $p->settings ?? [];
            $settings['cancel_requested'] = true;
            $p->update(['status' => 'draft', 'stage' => 'cancelled', 'message' => 'Dibatalkan pengguna.', 'settings' => $settings]);
        }

        return $p->fresh();
    }

    /** Ringkasan konfigurasi untuk UI NONU. */
    public function bootstrapConfig(): array
    {
        $cat = AnimationCatalog::raw();

        return [
            'styles' => [
                ['id' => '3d_cartoon', 'label' => '3D Cartoon', 'hint' => 'Kartun 3D ekspresif (default)'],
                ['id' => 'human_realistic', 'label' => 'Manusia Semi-Realistis', 'hint' => 'Proporsi manusia, kulit natural, pakaian kalem'],
            ],
            'voices' => collect($cat['voices'] ?? [])->map(fn ($v) => ['key' => $v['key'], 'label' => $v['label'], 'gender' => $v['gender'] ?? null, 'engine' => $v['engine']])->values()->all(),
            'narrator_voice' => NonuVoiceMapper::narratorVoice(null),
            'kaggle' => app(KaggleQuota::class)->state(),
            'full_motion' => app(KaggleMotion::class)->availability(),
            'fps' => 30,
            'width' => 720, 'height' => 1280,
        ];
    }
}
