<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AnimationExport;
use App\Models\AnimationProject;
use App\Services\Animation\AnimationCatalog;
use App\Services\Animation\AnimationManager;
use App\Services\Animation\AnimationStorage;
use App\Services\Animation\KaggleQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnimationProjectController extends Controller
{
    public function __construct(private AnimationManager $manager) {}

    public function capabilities(): JsonResponse
    {
        return response()->json([
            'animation' => [
                'catalog' => AnimationCatalog::publicCatalog(),
                'durations' => array_values((array) config('animation.durations')),
                'ratios' => array_values((array) config('animation.ratios')),
                'default_duration' => (int) config('animation.default_duration'),
                'default_ratio' => (string) config('animation.default_ratio'),
                'max_duration' => (int) config('animation.max_duration'),
                'kaggle' => app(KaggleQuota::class)->state(),
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $items = AnimationProject::query()->where('user_id', $request->user()->id)->orderByDesc('updated_at')->limit(50)->get();

        return response()->json(['data' => $items->map(fn ($p) => $this->manager->projectPayload($p, false))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'prompt' => ['required', 'string', 'min:4', 'max:4000'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            'options' => ['sometimes', 'array'],
            'options.duration_seconds' => ['sometimes', 'integer', 'in:'.implode(',', config('animation.durations'))],
            'options.visual_engine' => ['sometimes', 'in:canvas2d,blender3d'],
            'options.fps' => ['sometimes', 'integer', 'in:24,30'],
            'options.actor_voices' => ['sometimes', 'array:'.implode(',', array_keys(AnimationCatalog::raw()['actors']))],
            'options.actor_voices.*' => ['string', 'in:'.implode(',', array_column(AnimationCatalog::raw()['voices'], 'key'))],
            'options.narrator_voice' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_column(AnimationCatalog::raw()['voices'], 'key'))],
            'options.background' => ['sometimes', 'in:auto,komedi,misteri,soft,off'],
            'options.narration' => ['sometimes', 'in:hybrid,single,dialogue'],
            'options.title_mode' => ['sometimes', 'in:hook,none'],
        ]);
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $idem = $request->header('Idempotency-Key') ?: $request->input('idempotency_key');
        $out = $this->manager->createProject($request->user(), (string) $request->input('prompt'), (array) $request->input('options', []), $idem ?: null);

        return response()->json(['data' => $this->manager->projectPayload($out['project']->fresh())], $out['created'] ? 201 : 200);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->manager->projectPayload($this->owned($request, $id), true)]);
    }

    public function patchShot(Request $request, string $id, string $shot): JsonResponse
    {
        $p = $this->owned($request, $id);
        $rev = $this->manager->patchShot($p, $shot, $request->only(['camera', 'light', 'set', 'cast', 'props', 'actions', 'speech', 'sfx', 'callout']));

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'revision' => ['id' => $rev->id, 'version' => $rev->version]]);
    }

    public function render(Request $request, string $id): JsonResponse
    {
        $p = $this->owned($request, $id);
        $job = $this->manager->render($p, (array) $request->input('options', []));

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'job_id' => $job->id], 202);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $p = $this->owned($request, $id);
        $res = $this->manager->cancel($p);

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'message' => $res['message']], $res['ok'] ? 200 : 409);
    }

    public function resume(Request $request, string $id): JsonResponse
    {
        $p = $this->owned($request, $id);
        $res = $this->manager->resume($p);

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'message' => $res['message']], $res['ok'] ? 202 : 409);
    }

    public function export(Request $request, string $id, string $export): BinaryFileResponse
    {
        $p = $this->owned($request, $id);
        $row = AnimationExport::query()->where('project_id', $p->id)->findOrFail($export);
        $root = rtrim((string) config('filesystems.disks.'.AnimationStorage::disk().'.root'), '/');
        $abs = ($root === '' ? storage_path('app/private') : $root).'/'.ltrim($row->path, '/');
        abort_unless(is_file($abs), 404);

        return response()->download($abs, basename($row->path), ['Content-Type' => $row->mime ?: 'application/octet-stream'], $request->boolean('inline') ? 'inline' : 'attachment');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $p = $this->owned($request, $id);
        $job = $p->activeJob;
        if ($job && in_array($job->status, AnimationManager::BUSY, true)) {
            return response()->json(['message' => 'Batalkan pekerjaan dulu.'], 409);
        }
        $p->delete();

        return response()->json(['ok' => true]);
    }

    private function owned(Request $request, string $id): AnimationProject
    {
        return AnimationProject::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
