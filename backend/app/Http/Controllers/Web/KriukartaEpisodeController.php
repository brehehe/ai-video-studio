<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateKriukartaEpisodeJsonJob;
use App\Models\KriukartaEpisode;
use App\Services\Nonu\KriukartaEpisodeEngine;
use App\Services\Nonu\NonuProjectManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class KriukartaEpisodeController extends Controller
{
    public function __construct(
        private KriukartaEpisodeEngine $engine,
        private NonuProjectManager $manager,
    ) {}

    public function template(): JsonResponse
    {
        return response()->json(['data' => $this->engine->template()]);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = KriukartaEpisode::query()->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->limit(30)->get()
            ->map(fn (KriukartaEpisode $e) => $this->engine->payload($e))->values()->all();

        return response()->json(['data' => $rows]);
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'concept' => ['required', 'string', 'max:2000'],
            'duration_sec' => ['sometimes', 'integer', 'between:35,45'],
            'aspect_ratio' => ['sometimes', 'in:9:16,16:9,1:1'],
        ]) + ['duration_sec' => 40, 'aspect_ratio' => '9:16'];
        $user = $request->user();
        $episode = KriukartaEpisode::query()->create([
            'user_id' => $user->id,
            'episode_key' => 'kriukarta-ep-'.date('ymd-His').'-'.strtolower(Str::random(3)),
            'title' => mb_substr(trim($data['title']), 0, 120),
            'payload' => [
                'episode' => [
                    'episode_number' => 1,
                    'episode_id' => 'kriukarta-ep-'.date('ymd-His'),
                    'saga' => 'KRIUKARTA', 'brand' => 'NONU Studio',
                    'title' => trim($data['title']), 'tagline' => (string) config('kriukarta.slogan'),
                    'genre' => 'komedi_kehidupan_sehari_hari',
                    'aspect_ratio' => $data['aspect_ratio'],
                    'duration_plan_sec' => ['min_total' => 35, 'max_total' => 45, 'ideal_total' => (int) $data['duration_sec'], 'scene_range' => [5, 8]],
                    'ideal_duration_sec' => (int) $data['duration_sec'],
                    'visual_progression' => [
                        'initial_stage' => '2D_cartoon_motion_comic', 'target_stage' => '3D_stylized_cartoon',
                        'current_stage' => '2D_cartoon_motion_comic_to_3D_stylized_cartoon', 'anti_flat_style' => true,
                    ],
                    'cast_universe' => ['total_characters' => 15, 'core_characters' => ['jebri_kilat', 'nala_nalar', 'bu_taktik', 'cak_murdi', 'kasbon']],
                    'locks_and_generation_rules' => [
                        'character_identity_locked' => true, 'character_voice_locked' => true, 'allow_new_characters' => false,
                        'allow_new_locations' => true, 'allow_character_fit_design' => true,
                        'allow_new_backsound' => true, 'allow_new_sfx' => true,
                        'text_overlays_for_action_or_emotion' => false, 'title_overlay_allowed' => 'opening_or_closing_only',
                    ],
                ],
                'episode_id' => 'kriukarta-ep-'.date('ymd-His'),
                'project' => 'KRIUKARTA', 'brand' => 'NONU Studio', 'title' => trim($data['title']), 'tagline' => (string) config('kriukarta.slogan'),
                'aspect_ratio' => $data['aspect_ratio'], 'target_episode_duration_sec' => (int) $data['duration_sec'],
                'ideal_duration_sec' => (int) $data['duration_sec'],
                'visual_stage' => '2D_cartoon_motion_comic_to_3D_stylized_cartoon',
                'master_bible' => $this->engine->bible(),
                'scenes' => [],
            ],
            'status' => 'generating',
        ]);
        GenerateKriukartaEpisodeJsonJob::dispatch($episode->id, $user->id, $data)
            ->onQueue((string) config('animation.queue', 'animation'));

        return response()->json(['data' => $this->engine->payload($episode)], 202);
    }

    public function validateJson(Request $request): JsonResponse
    {
        $raw = $this->rawPayload($request);
        $existing = $this->findExistingByRaw($request, $raw);
        $raw = $this->mergeSingularScene($existing, $raw);
        $res = $this->engine->normalize($raw);

        return response()->json(['data' => ['payload' => $res['episode'], 'warnings' => $res['warnings']]]);
    }

    public function store(Request $request): JsonResponse
    {
        $raw = $this->rawPayload($request);
        $user = $request->user();
        $episode = $this->findExistingByRaw($request, $raw);
        $raw = $this->mergeSingularScene($episode, $raw);
        $res = $this->engine->normalize($raw);
        $payload = $res['episode'];
        if (! $episode) {
            $episode = KriukartaEpisode::query()->where('user_id', $user->id)->where('episode_key', $payload['episode_id'])->first();
        }
        if ($episode) {
            $episode->update(['payload' => $payload, 'episode_key' => $payload['episode_id'], 'title' => $payload['title'], 'status' => 'draft', 'error' => null]);
        } else {
            $episode = KriukartaEpisode::query()->create([
                'user_id' => $user->id, 'episode_key' => $payload['episode_id'], 'title' => $payload['title'],
                'payload' => $payload, 'status' => 'draft',
            ]);
        }
        $out = $this->engine->payload($episode);
        $out['warnings'] = $res['warnings'];

        return response()->json(['data' => $out], $episode->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, KriukartaEpisode $episode): JsonResponse
    {
        $this->owned($request, $episode);

        return response()->json(['data' => $this->engine->payload($episode)]);
    }

    public function destroy(Request $request, KriukartaEpisode $episode): JsonResponse
    {
        $this->owned($request, $episode);
        $episode->delete();

        return response()->json(['data' => ['deleted' => true, 'id' => $episode->id]]);
    }

    public function update(Request $request, KriukartaEpisode $episode): JsonResponse
    {
        $this->owned($request, $episode);
        $raw = $this->rawPayload($request);
        $raw = $this->mergeSingularScene($episode, $raw);
        $res = $this->engine->normalize($raw);
        $payload = $res['episode'];
        $episode->update([
            'payload' => $payload, 'episode_key' => $payload['episode_id'], 'title' => $payload['title'],
            'status' => in_array($episode->status, ['completed', 'failed'], true) ? 'draft' : $episode->status, 'error' => null,
        ]);
        $out = $this->engine->payload($episode->fresh());
        $out['warnings'] = $res['warnings'];

        return response()->json(['data' => $out]);
    }

    public function previewScene(Request $request, KriukartaEpisode $episode): JsonResponse
    {
        $this->owned($request, $episode);
        $data = $request->validate([
            'scene_index' => ['required', 'integer', 'min:0'],
            'caption' => ['sometimes', 'in:burned_and_srt,srt_only,none'],
            'title_mode' => ['sometimes', 'in:hook,none'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $project = $this->engine->startRenderPreview($request->user(), $episode, (int) $data['scene_index'], $data);

        return response()->json(['data' => $this->manager->payload($project->fresh(), true)], 202);
    }

    public function render(Request $request, KriukartaEpisode $episode): JsonResponse
    {
        $this->owned($request, $episode);
        $options = $request->validate([
            'caption' => ['sometimes', 'in:burned_and_srt,srt_only,none'],
            'title_mode' => ['sometimes', 'in:hook,none'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $payload = $episode->payload;
        if (is_array($payload)) {
            try {
                $normalized = $this->engine->normalize($payload)['episode'];
                $episode->update(['payload' => $normalized, 'title' => $normalized['title'], 'episode_key' => $normalized['episode_id']]);
            } catch (\Throwable $e) {
                // biarkan error validasi ditangani startRender
            }
        }
        $project = $this->engine->startRender($request->user(), $episode->fresh(), $options);
        $status = $project->wasRecentlyCreated ? 202 : 200;

        return response()->json(['data' => $this->manager->payload($project->fresh(), true)], $status);
    }

    /** @return array<string,mixed> */
    private function rawPayload(Request $request): array
    {
        $data = $request->validate([
            'payload' => ['sometimes', 'array'],
            'json' => ['sometimes', 'nullable', 'string', 'max:200000'],
        ]);
        if (isset($data['payload']) && is_array($data['payload'])) {
            return $data['payload'];
        }
        $json = trim((string) ($data['json'] ?? ''));
        if ($json === '') {
            throw ValidationException::withMessages(['json' => 'Tempel JSON episode terlebih dahulu.']);
        }
        $decoded = json_decode($json, true);
        if (! is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            throw ValidationException::withMessages(['json' => 'JSON tidak valid: '.json_last_error_msg()]);
        }

        return $decoded;
    }

    /** @param array<string,mixed> $raw */
    private function findExistingByRaw(Request $request, array $raw): ?KriukartaEpisode
    {
        $meta = is_array($raw['episode'] ?? null) ? $raw['episode'] : (is_array($raw['episode_meta'] ?? null) ? $raw['episode_meta'] : []);
        $episodeId = trim((string) ($meta['episode_id'] ?? $raw['episode_id'] ?? ''));
        if ($episodeId === '') {
            return null;
        }

        return KriukartaEpisode::query()
            ->where('user_id', $request->user()->id)
            ->where('episode_key', $episodeId)
            ->first();
    }

    /**
     * JSON satu scene ("scene": {...}) digabung ke scene yang sudah ada berdasarkan scene_id/scene_number:
     * scene lain tidak terhapus. Format kanonik "scenes": [...] tetap menggantikan seluruh daftar scene.
     *
     * @param  array<string,mixed>  $raw
     * @return array<string,mixed>
     */
    private function mergeSingularScene(?KriukartaEpisode $existing, array $raw): array
    {
        $hasSingularScene = is_array($raw['scene'] ?? null) && empty($raw['scenes']);
        if (! $hasSingularScene || ! $existing) {
            return $raw;
        }
        try {
            $current = $this->engine->normalize((array) $existing->payload)['episode'];
        } catch (\Throwable $e) {
            return $raw;
        }
        $incoming = (array) $raw['scene'];
        $incomingNumber = is_numeric($incoming['scene_id'] ?? null)
            ? (int) $incoming['scene_id']
            : (is_numeric($incoming['scene_number'] ?? null) ? (int) $incoming['scene_number'] : null);
        $scenes = array_values((array) ($current['scenes'] ?? []));
        if ($incomingNumber === null) {
            $ids = [];
            foreach ($scenes as $i => $sc) {
                $ids[] = (int) ($sc['scene_id'] ?? ($i + 1));
            }
            $incomingNumber = $ids !== [] ? max($ids) + 1 : 1;
            $incoming['scene_id'] = $incomingNumber;
            $incoming['scene_number'] = $incomingNumber;
        }
        $replaced = false;
        foreach ($scenes as $i => $sc) {
            $id = (int) ($sc['scene_id'] ?? ($i + 1));
            if ($id === $incomingNumber) {
                $scenes[$i] = $incoming;
                $replaced = true;
                break;
            }
        }
        if (! $replaced) {
            $scenes[] = $incoming;
        }
        usort($scenes, fn ($a, $b) => ((int) ($a['scene_id'] ?? 0)) <=> ((int) ($b['scene_id'] ?? 0)));
        $current['scenes'] = $scenes;

        return $current;
    }

    private function owned(Request $request, KriukartaEpisode $episode): void
    {
        abort_unless((int) $episode->user_id === (int) $request->user()->id, 404);
    }
}
