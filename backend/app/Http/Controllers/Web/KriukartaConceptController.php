<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateKriukartaPlanJob;
use App\Jobs\RunKriukartaConceptJob;
use App\Models\VideoProject;
use App\Services\Nonu\KriukartaConcept;
use App\Services\Nonu\NonuProjectManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class KriukartaConceptController extends Controller
{
    public function __construct(
        private KriukartaConcept $concept,
        private NonuProjectManager $manager,
    ) {}

    public function preview(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $user = $request->user();
        $token = (string) Str::uuid();
        Cache::put('kriukarta:preview:'.$token, ['status' => 'pending', 'user_id' => $user->id], Carbon::now()->addMinutes(45));
        GenerateKriukartaPlanJob::dispatch($token, $user->id, $data)->onQueue((string) config('animation.queue', 'animation'));

        return response()->json(['data' => ['preview_token' => $token, 'status' => 'pending']], 202);
    }

    public function previewStatus(Request $request, string $token): JsonResponse
    {
        abort_unless(Str::isUuid($token), 404);
        $row = Cache::get('kriukarta:preview:'.$token);
        if (! is_array($row)) {
            return response()->json(['message' => 'Pratinjau sudah kedaluwarsa. Klik Pratinjau Naskah lagi.'], 404);
        }
        abort_unless((int) ($row['user_id'] ?? 0) === (int) $request->user()->id, 403);

        return response()->json(['data' => array_merge(['preview_token' => $token], $row)]);
    }

    public function run(Request $request): JsonResponse
    {
        $data = $this->validated($request) + $request->validate([
            'plan_token' => ['sometimes', 'nullable', 'uuid'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $user = $request->user();
        $rawKey = $request->header('Idempotency-Key') ?: ($data['idempotency_key'] ?? null) ?: (string) Str::uuid();
        $key = 'kriukarta-'.mb_substr((string) $rawKey, 0, 64);
        $existing = VideoProject::query()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
        if ($existing) {
            return response()->json(['data' => $this->manager->payload($existing, true)]);
        }
        $placeholder = VideoProject::query()->create([
            'user_id' => $user->id,
            'title' => mb_substr((string) $data['title'], 0, 120),
            'narrative_raw' => (string) $data['concept'],
            'visual_style' => '2d_cartoon',
            'status' => 'processing', 'stage' => 'storyboard', 'progress' => 1,
            'message' => 'Menyusun naskah & adegan dengan AI…',
            'options' => ['ratio' => $data['ratio'], 'caption' => $data['caption'], 'title_mode' => $data['title_mode'], 'artwork' => []],
            'settings' => [],
            'idempotency_key' => $key,
        ]);
        RunKriukartaConceptJob::dispatch($placeholder->id, $user->id, $data)->onQueue((string) config('animation.queue', 'animation'));

        return response()->json(['data' => $this->manager->payload($placeholder->fresh(), true)], 202);
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'concept' => ['required', 'string', 'max:2000'],
            'duration_sec' => ['sometimes', 'integer', 'min:10', 'max:60'],
            'ratio' => ['sometimes', 'in:16:9,9:16,1:1'],
            'cast_ids' => ['sometimes', 'array', 'max:8'],
            'cast_ids.*' => ['nullable', 'uuid'],
            'caption' => ['sometimes', 'in:burned_and_srt,srt_only,none'],
            'title_mode' => ['sometimes', 'in:hook,none'],
        ]) + [
            'duration_sec' => 30,
            'ratio' => '16:9',
            'cast_ids' => [],
            'caption' => 'burned_and_srt',
            'title_mode' => 'hook',
        ];
    }
}
