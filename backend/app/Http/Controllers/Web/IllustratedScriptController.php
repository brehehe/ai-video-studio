<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\StudioTask;
use App\Models\VideoProject;
use App\Services\Nonu\CharacterVault;
use App\Services\Nonu\ElevenSpeech;
use App\Services\Nonu\IllustratedScript;
use App\Services\Nonu\KaggleMotion;
use App\Services\Nonu\NonuProjectManager;
use App\Services\Nonu\NonuStorage;
use App\Services\Nonu\WarungAudio;
use App\Services\Nonu\NonuVoiceMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IllustratedScriptController extends Controller
{
    public function preview(Request $request, IllustratedScript $parser): JsonResponse
    {
        $input = $request->validate(['script' => 'required|string|max:30000']);

        return response()->json(['data' => $parser->parse($input['script'])]);
    }

    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:character,illustration', 'label' => 'required|string|max:180', 'file' => 'required|file|mimes:png,jpg,jpeg,webp|max:8192|dimensions:max_width=4096,max_height=4096']);
        $file = $request->file('file');
        $user = $request->user();
        $hash = hash_file('sha256', $file->getRealPath());
        $asset = StudioTask::where('user_id', $user->id)->where('kind', $data['kind'])->where('status', 'ready')->where('result->sha256', $hash)->first();
        if (! $asset) {
            $path = $file->store('nonu/assets/'.$user->id, NonuStorage::disk());
            abort_unless($path, 503, 'Gagal menyimpan gambar.');
            $asset = StudioTask::create(['user_id' => $user->id, 'kind' => $data['kind'], 'path' => $path, 'status' => 'ready',
                'input' => ['kind' => $data['kind'], 'prompt' => $data['label'], 'upload' => true, 'style' => '3d', 'shape' => $data['kind'] === 'character' ? 'portrait' : 'landscape'],
                'result' => ['sha256' => $hash, 'model' => 'Gambar asli']]);
        }

        return response()->json(['data' => $asset], 201);
    }

    public function store(Request $request, IllustratedScript $parser, CharacterVault $vault, NonuProjectManager $manager): JsonResponse
    {
        $data = $request->validate([
            'motion_ranges' => 'sometimes|array|list|max:10', 'motion_ranges.*' => 'array:start,end',
            'motion_ranges.*.start' => 'required|integer|min:0|max:80',
            'motion_ranges.*.end' => 'required|integer|min:20|max:100',
            'motion_takes' => 'sometimes|array|list|max:10', 'motion_takes.*' => 'nullable|array:seed,frames',
            'motion_takes.*.seed' => 'sometimes|integer|min:1|max:2147483647',
            'motion_takes.*.frames' => ['sometimes', 'integer', Rule::in(range(33, 161, 8))],
            'warung_audio' => 'sometimes|boolean',
            'speech_model' => 'sometimes|in:local,eleven_v3,eleven_multilingual_v2',
            'eleven_voices' => 'sometimes|array|list|max:4', 'eleven_voices.*' => 'nullable|string|alpha_dash:ascii|max:100',
            'eleven_settings' => 'sometimes|array',
            'full_motion' => 'sometimes|boolean', 'motion_prompts' => 'sometimes|array|list|max:10', 'motion_prompts.*' => 'nullable|string|max:1200',
            'motion_prompt_continues' => 'sometimes|array|list|max:10', 'motion_prompt_continues.*' => 'nullable|string|max:1200',
            'motion_resolution' => 'sometimes|in:standard,high', 'motion_steps' => 'sometimes|integer|min:20|max:44', 'no_stills' => 'sometimes|boolean',
            'position_lock' => 'sometimes|array',
            'motion' => 'sometimes|boolean', 'hyperframes' => 'sometimes|array', 'gpu_provider' => 'sometimes|in:auto,kaggle,hf_space,colab', 'parent_id' => 'nullable|uuid', 'script' => 'required|string|max:30000', 'idempotency_key' => 'required|string|max:64',
            'portraits' => 'sometimes|array|max:4', 'portraits.*' => 'nullable|uuid',
            'images' => 'required|array|max:10', 'images.*' => 'required|uuid',
            'voices' => 'sometimes|array|max:4', 'voices.*' => ['nullable', Rule::in(array_keys(NonuVoiceMapper::voices()))],
            'focus' => 'sometimes|array|max:10', 'focus.*' => 'array|max:5', 'focus.*.*' => 'array:x,y',
            'focus.*.*.x' => 'required|numeric|between:0,1', 'focus.*.*.y' => 'required|numeric|between:0,1',
            'resolution' => 'sometimes|in:hd,fullhd', 'caption' => 'sometimes|in:burned_and_srt,srt_only,none',
            'title_mode' => 'sometimes|in:hook,none', 'title_text' => 'sometimes|nullable|string|max:120',
            'production_mode' => 'sometimes|in:full_automatic,semi_automatic,manual_director',
        ]);
        $user = $request->user();
        $key = 'art-'.$data['idempotency_key'];
        $existing = VideoProject::where('user_id', $user->id)->where('idempotency_key', $key)->first();
        if ($existing) {
            return response()->json(['data' => $manager->payload($existing)]);
        }
        $parsed = $parser->parse($data['script']);
        if (! empty($data['parent_id'])) {
            VideoProject::where('user_id', $user->id)->findOrFail($data['parent_id']);
        }
        if (! empty($data['warung_audio']) && ! WarungAudio::available($user->id)) {
            throw ValidationException::withMessages(['warung_audio' => 'Paket audio Warung Sore belum tersedia untuk akun ini.']);
        }
        $speech = $data['speech_model'] ?? 'local';
        $ids = [];
        if ($speech !== 'local') {
            $available = app(ElevenSpeech::class)->accounts($user->id)->where('enabled', true)->pluck('voices')->flatten(1)->pluck('id')->all();
            foreach ($parsed['cast'] as $i => $person) {
                $voiceId = $data['eleven_voices'][$i] ?? null;
                if (! $voiceId || ! in_array($voiceId, $available, true)) {
                    throw ValidationException::withMessages(['eleven_voices' => 'Pilih suara ElevenLabs aktif untuk '.$person['name'].'.']);
                }
                $ids[$person['name']] = $voiceId;
            }
        }
        $images = $data['images'];
        if (count($images) !== count($parsed['scenes']) || ! array_is_list($images)) {
            throw ValidationException::withMessages(['images' => 'Pasangkan satu gambar untuk setiap adegan.']);
        }
        $fullMotion = (bool) ($data['full_motion'] ?? false);
        if ($fullMotion && ($reason = app(KaggleMotion::class)->availability()['reason'])) {
            throw ValidationException::withMessages(['full_motion' => $reason]);
        }
        foreach ($data['motion_ranges'] ?? [] as $range) {
            if ($range['end'] - $range['start'] < 20) {
                throw ValidationException::withMessages(['motion_ranges' => 'Pilih minimal 20% klip untuk tiap adegan.']);
            }
        }
        $elevenSettings = [];
        foreach ($parsed['cast'] as $i => $person) {
            $rawSettings = $data['eleven_settings'][$person['name']] ?? $data['eleven_settings'][$i] ?? null;
            if (is_array($rawSettings)) {
                $elevenSettings[$person['name']] = \App\Services\Nonu\ElevenSpeech::voiceSettings($rawSettings);
            }
        }
        $positionLock = [];
        foreach (($data['position_lock'] ?? []) as $who => $side) {
            if (is_string($who) && in_array($side, ['left', 'right', 'center', 'center_back'], true)) {
                $positionLock[$who] = $side;
            }
        }
        $prompts = [];
        $continuePrompts = [];
        foreach ($parsed['scenes'] as $i => $scene) {
            $prompt = trim($data['motion_prompts'][$i] ?? '');
            $default = implode(' ', array_filter([$scene['visual'], $scene['ekspresi'], ...array_column($scene['notes'], 'text'), $scene['ending'], $scene['kamera']]));
            $prompts[] = $prompt ?: mb_substr($default ?: 'Natural movement, subtle gestures, steady camera. Preserve the original style.', 0, 1200);
            $continue = trim((string) ($data['motion_prompt_continues'][$i] ?? ''));
            $continuePrompts[] = $continue !== '' ? mb_substr($continue, 0, 1200) : null;
        }
        $assets = [];
        foreach (array_filter(array_merge($images, $data['portraits'] ?? [])) as $id) {
            $assets[$id] = StudioTask::imageFor($user, $id);
        }
        $style = preg_match('/realis|foto|photo|live.action/iu', $parsed['style']) ? 'human_realistic' : (preg_match('/2d|dua dimensi|kartun 2d/iu', $parsed['style']) ? '2d_cartoon' : '3d_cartoon');
        $actors = [];
        $voices = [];
        foreach ($parsed['cast'] as $i => $person) {
            $portrait = $assets[$data['portraits'][$i] ?? ''] ?? null;
            $voice = $data['voices'][$i] ?? $person['voice'];
            $voices[] = $voice;
            $signature = hash('sha256', json_encode([$person, $portrait?->id, $voice, $parsed['style']]));
            $actor = Character::where('user_id', $user->id)->where('appearance->source_signature', $signature)->first();
            if (! $actor) {
                $actor = $vault->createDraft($user, [
                    'name' => $person['name'], 'age' => $person['age'], 'gender' => $person['gender'], 'voice_profile_id' => $voice,
                    'description' => mb_substr($person['look'].'. '.$person['traits'], 0, 500),
                ], $style, (bool) $portrait, true);
                $look = $actor->appearance;
                $look['locked'] = true;
                $look['source_signature'] = $signature;
                $look['visual_style'] = $parsed['style'];
                $look['profile'] = ['outfit' => $person['look'], 'personality' => $person['traits']];
                if ($portrait) {
                    $look['reference_ids'] = [$portrait->id];
                    $look['readiness'] = 'reference';
                }
                $actor->update(['appearance' => $look, 'asset_path' => $portrait?->path ?? $actor->asset_path, 'prompt_dna' => $actor->name.'. '.$parsed['style'].'. '.$actor->description]);
            }
            $actors[] = ['id' => $actor->id];
        }
        $rows = [];
        foreach ($parsed['scenes'] as $i => $s) {
            $byName = [];
            foreach ($parsed['cast'] as $j => $p) {
                if (isset($data['focus'][$i][$j])) {
                    $byName[$p['name']] = $data['focus'][$i][$j];
                }
            }
            $rows[] = ['duration_sec' => $s['duration_sec'], 'asset_id' => $images[$i], 'character_ids' => array_column($actors, 'id'),
                'narration_text' => implode("\n", array_map(fn ($l) => $l['speaker'].': "'.$l['words'].'"', $s['lines'])),
                'illustration' => $s['visual'], 'action_emotion' => implode(' ', array_filter([$s['ekspresi'], ...array_column($s['notes'], 'text'), $s['ending']])),
                'art' => ['cast' => $byName, 'detail' => $data['focus'][$i]['detail'] ?? null, 'steam' => $data['focus'][$i]['steam'] ?? null,
                    'camera' => $s['kamera'], 'sfx' => $s['sfx'], 'title' => $s['title'], 'lines' => $s['lines']]];
        }
        $project = $manager->createProject($user, [
            'parent_id' => $data['parent_id'] ?? null, 'title' => $parsed['title'], 'visual_style' => $style, 'narrative_raw' => $parsed['story'] ?: $parsed['title'],
            'ratio' => $parsed['ratio'], 'characters' => $actors, 'scenes' => $rows,
            'title_mode' => $data['title_mode'] ?? 'hook', 'title_text' => $data['title_text'] ?? $parsed['title'],
            'production_mode' => $data['production_mode'] ?? 'full_automatic', 'bgm' => false,
            'resolution' => $data['resolution'] ?? 'hd', 'caption' => $data['caption'] ?? 'burned_and_srt',
            'artwork' => ['warung_audio' => (bool) ($data['warung_audio'] ?? false), 'speech_model' => $speech, 'eleven_voices' => $ids, 'eleven_settings' => $elevenSettings, 'motion' => ! $fullMotion && ($data['motion'] ?? false), 'full_motion' => $fullMotion, 'gpu_provider' => $data['gpu_provider'] ?? 'auto', 'hyperframes' => $data['hyperframes'] ?? null, 'motion_prompts' => $prompts, 'motion_prompt_continues' => $continuePrompts, 'motion_ranges' => $data['motion_ranges'] ?? [], 'motion_takes' => $data['motion_takes'] ?? [], 'motion_resolution' => $data['motion_resolution'] ?? 'high', 'motion_steps' => $data['motion_steps'] ?? 36, 'no_stills' => $fullMotion ? true : (bool) ($data['no_stills'] ?? false), 'position_lock' => $positionLock, 'script' => $data['script'], 'style' => $parsed['style'], 'genre' => $parsed['genre'], 'location' => $parsed['location'],
                'portraits' => $data['portraits'] ?? [], 'images' => $images, 'voices' => $voices, 'focus' => $data['focus'] ?? []],
        ], [], [], $key, true);

        return response()->json(['data' => $manager->payload($project->fresh())], 201);
    }
}
