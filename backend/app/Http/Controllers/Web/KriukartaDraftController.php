<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\KriukartaDraft;
use App\Services\Nonu\KriukartaDrafts;
use App\Services\Nonu\NonuProjectManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KriukartaDraftController extends Controller
{
    public function __construct(
        private KriukartaDrafts $drafts,
        private NonuProjectManager $manager,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $rows = KriukartaDraft::query()->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->limit(24)->get()
            ->map(fn (KriukartaDraft $d) => $this->drafts->payload($d, false))->values()->all();

        return response()->json(['data' => $rows]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'concept' => ['required', 'string', 'max:2000'],
            'duration_sec' => ['sometimes', 'integer', 'min:10', 'max:60'],
            'ratio' => ['sometimes', 'in:16:9,9:16,1:1'],
            'cast_ids' => ['sometimes', 'array', 'max:8'],
            'cast_ids.*' => ['nullable', 'uuid'],
            'caption' => ['sometimes', 'in:burned_and_srt,srt_only,none'],
            'title_mode' => ['sometimes', 'in:hook,none'],
        ]) + ['duration_sec' => 30, 'ratio' => '16:9', 'cast_ids' => [], 'caption' => 'burned_and_srt', 'title_mode' => 'hook'];
        $draft = $this->drafts->create($request->user(), $data);

        return response()->json(['data' => $this->drafts->payload($draft)], 202);
    }

    public function show(Request $request, KriukartaDraft $draft): JsonResponse
    {
        $this->owned($request, $draft);

        return response()->json(['data' => $this->drafts->payload($draft)]);
    }

    public function updateScene(Request $request, KriukartaDraft $draft, int $index): JsonResponse
    {
        $this->owned($request, $draft);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:60'],
            'setting' => ['sometimes', 'in:warung,gang,halaman'],
            'action' => ['sometimes', 'string', 'max:400'],
            'duration_sec' => ['sometimes', 'numeric', 'min:4', 'max:20'],
            'fx' => ['sometimes', 'nullable', 'string', 'max:24'],
            'denah' => ['sometimes', 'nullable', 'string', 'max:180'],
            'props' => ['sometimes', 'array', 'max:6'],
            'props.*' => ['string', 'max:30'],
            'blocking' => ['sometimes', 'array', 'max:4'],
            'blocking.*.name' => ['required', 'string', 'max:60'],
            'blocking.*.posisi' => ['required', 'in:kiri,tengah,kanan'],
            'blocking.*.pose' => ['required', 'in:duduk,berdiri'],
            'cast' => ['sometimes', 'array', 'max:4'],
            'cast.*' => ['string', 'max:60'],
            'lines' => ['sometimes', 'array', 'min:1', 'max:3'],
            'lines.*.speaker' => ['required', 'string', 'max:60'],
            'lines.*.words' => ['required', 'string', 'max:160'],
        ]);
        $draft = $this->drafts->updateScene($draft, $index, $data);

        return response()->json(['data' => $this->drafts->payload($draft)]);
    }

    public function json(Request $request, KriukartaDraft $draft): JsonResponse
    {
        $this->owned($request, $draft);
        $payload = $this->drafts->exportPayload($draft);
        $filename = 'kriukarta-'.(Str::slug($draft->title) ?: 'episode').'.json';

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Content-Type' => 'application/json; charset=utf-8',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function assemble(Request $request, KriukartaDraft $draft): JsonResponse
    {
        $this->owned($request, $draft);
        $key = $request->header('Idempotency-Key') ?: $request->input('idempotency_key');
        $project = $this->drafts->assemble($draft, $key ? mb_substr((string) $key, 0, 64) : null);
        $status = $project->wasRecentlyCreated ? 202 : 200;

        return response()->json(['data' => $this->manager->payload($project->fresh(), true)], $status);
    }

    private function owned(Request $request, KriukartaDraft $draft): void
    {
        abort_unless((int) $draft->user_id === (int) $request->user()->id, 404);
    }
}
