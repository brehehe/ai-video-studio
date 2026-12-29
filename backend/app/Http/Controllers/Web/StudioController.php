<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AnimationExport;
use App\Models\AnimationJob;
use App\Models\AnimationProject;
use App\Services\Animation\AnimationCatalog;
use App\Services\Animation\AnimationManager;
use App\Services\Animation\AnimationStorage;
use App\Services\Animation\KaggleQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudioController extends Controller
{
    public function __construct(private AnimationManager $manager) {}

    public function showLogin(): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return Inertia::render('Login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        if (! Auth::attempt($credentials, false)) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak cocok.'])->onlyInput('email');
        }
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function configPayload(): array
    {
        return [
            'examples' => array_values(array_filter(['ibu', 'ayah', 'koin', 'nasi', 'cabai', 'tamu'], fn (string $id): bool => is_file(storage_path("app/private/samples/{$id}.mp4")) && is_file(storage_path("app/private/samples/{$id}.jpg"))
            )),
            'durations' => array_values((array) config('animation.durations', [15, 30, 45, 60, 90, 120])),
            'default_duration' => (int) config('animation.default_duration', 30),
            'fps_options' => array_values((array) config('animation.fps_options', [24, 30])),
            'default_fps' => (int) config('animation.default_fps', 30),
            'title_mode' => (string) config('animation.title_mode', 'hook'),
            'max_duration' => (int) config('animation.max_duration', 120),
            'ratios' => array_values((array) config('animation.ratios', ['9:16', '16:9', '1:1'])),
            'default_ratio' => (string) config('animation.default_ratio', '9:16'),
            'preview_height' => (int) config('animation.preview_height', 640),
            'final_height' => (int) config('animation.final_height', 1280),
            'llm' => [
                'provider' => (string) config('animation.llm.provider'),
                'model' => (string) config('animation.llm.model'),
            ],
        ];
    }

    private function projectsPayload(Request $request): array
    {
        return AnimationProject::query()->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')->limit(30)->get()->map(function (AnimationProject $p) {
                $job = $p->activeJob;

                return [
                    'id' => $p->id, 'title' => $p->title, 'prompt' => mb_substr($p->prompt, 0, 140),
                    'status' => $p->status, 'message' => $p->message, 'created_at' => $p->created_at?->toIso8601String(),
                    'updated_at' => $p->updated_at?->toIso8601String(),
                    'duration_seconds' => $p->options['duration_seconds'] ?? null,
                    'ratio' => $p->options['ratio'] ?? '9:16',
                    'visual_engine' => $p->options['visual_engine'] ?? 'blender3d',
                    'has_video' => $p->exports()->where('kind', 'mp4')->exists(),
                    'progress' => $job?->progress, 'frames_total' => $job?->frames_total, 'stage' => $job?->stage,
                ];
            })->values()->all();
    }

    /** Halaman utama: Animasi 2D dan 3D dari Satu Prompt (Inertia). */
    public function index(Request $request): Response
    {
        return Inertia::render('Studio', [
            'catalog' => AnimationCatalog::publicCatalog(),
            'config' => array_merge($this->configPayload(), ['kaggle' => app(KaggleQuota::class)->state()]),
            'projects' => $this->projectsPayload($request),
            'user' => ['name' => $request->user()->name, 'email' => $request->user()->email],
        ]);
    }

    /** JSON: data awal/segarkan daftar. */
    public function bootstrap(Request $request): JsonResponse
    {
        return response()->json([
            'catalog' => AnimationCatalog::publicCatalog(),
            'config' => array_merge($this->configPayload(), ['kaggle' => app(KaggleQuota::class)->state()]),
            'projects' => $this->projectsPayload($request),
        ]);
    }

    public function listProjects(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->projectsPayload($request)]);
    }

    public function storeProject(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'prompt' => ['required', 'string', 'min:4', 'max:4000'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:64'],
            'options' => ['sometimes', 'array'],
            'options.duration_seconds' => ['sometimes', 'integer', 'in:'.implode(',', (array) config('animation.durations'))],
            'options.ratio' => ['sometimes', 'string', 'in:'.implode(',', (array) config('animation.ratios'))],
            'options.quality' => ['sometimes', 'string', 'in:pratinjau,final'],
            'options.mode' => ['sometimes', 'string', 'in:auto,review'],
            'options.subtitle_burn' => ['sometimes', 'boolean'],
            'options.visual_engine' => ['sometimes', 'in:canvas2d,blender3d'],
            'options.fps' => ['sometimes', 'integer', 'in:24,30'],
            'options.title_mode' => ['sometimes', 'string', 'in:hook,none'],
            'options.background' => ['sometimes', 'in:auto,komedi,misteri,soft,off'],
            'options.narration' => ['sometimes', 'in:hybrid,single,dialogue'],
            'options.actor_voices' => ['sometimes', 'array:'.implode(',', array_keys(AnimationCatalog::raw()['actors']))],
            'options.actor_voices.*' => ['string', 'in:'.implode(',', array_column(AnimationCatalog::raw()['voices'], 'key'))],
            'options.narrator_voice' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_column(AnimationCatalog::raw()['voices'], 'key'))],
            'options.seed' => ['sometimes', 'integer', 'min:1', 'max:99999999'],
        ]);
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $idem = $request->header('Idempotency-Key') ?: $request->input('idempotency_key');
        $out = $this->manager->createProject($request->user(), (string) $request->input('prompt'), (array) $request->input('options', []), $idem ?: null);

        return response()->json(['data' => $this->manager->projectPayload($out['project']->fresh())], $out['created'] ? 201 : 200);
    }

    public function showProject(Request $request, string $project): JsonResponse
    {
        return response()->json(['data' => $this->manager->projectPayload($this->owned($request, $project), true)]);
    }

    public function updateProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        if ($request->has('options')) {
            $p->options = $this->manager->normalizeOptions(array_merge($p->options ?? [], array_diff_key((array) $request->input('options'), ['visual_engine' => true])));
            $p->save();
        }

        return response()->json(['data' => $this->manager->projectPayload($p->fresh())]);
    }

    public function patchShot(Request $request, string $project, string $shot): JsonResponse
    {
        $p = $this->owned($request, $project);
        $payload = $request->only(['camera', 'light', 'set', 'cast', 'props', 'actions', 'speech', 'sfx', 'callout']);
        $rev = $this->manager->patchShot($p, $shot, $payload);

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'revision' => ['id' => $rev->id, 'version' => $rev->version]]);
    }

    public function renderProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        $job = $this->manager->render($p, (array) $request->input('options', []));

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'job_id' => $job->id], 202);
    }

    public function cancelProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        $res = $this->manager->cancel($p);

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'message' => $res['message']], $res['ok'] ? 200 : 409);
    }

    public function resumeProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        $res = $this->manager->resume($p);

        return response()->json(['data' => $this->manager->projectPayload($p->fresh()), 'message' => $res['message']], $res['ok'] ? 202 : 409);
    }

    public function destroyProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        $job = $p->activeJob;
        if ($job && in_array($job->status, AnimationManager::BUSY, true)) {
            return response()->json(['message' => 'Batalkan pekerjaan dulu sebelum menghapus proyek.'], 409);
        }
        $p->delete();

        return response()->json(['ok' => true]);
    }

    public function exportFile(Request $request, string $project, string $export): BinaryFileResponse
    {
        $p = $this->owned($request, $project);
        $row = AnimationExport::query()->where('project_id', $p->id)->findOrFail($export);
        $abs = $this->absFromRel($row->path);
        abort_unless(is_file($abs), 404, 'Berkas ekspor tidak ditemukan.');
        $inline = in_array($row->kind, ['poster', 'mp4'], true) && ! $request->boolean('download');
        $headers = ['Content-Type' => $row->mime ?: 'application/octet-stream', 'Cache-Control' => 'private, max-age=0, no-store'];

        return response()->download($abs, basename($row->path), $headers, $inline ? 'inline' : 'attachment');
    }

    public function previewFile(Request $request, string $project, string $job, string $name): BinaryFileResponse
    {
        $p = $this->owned($request, $project);
        abort_unless(preg_match('/^shot-\d{2}\.jpg$/', $name), 404);
        $j = AnimationJob::query()->where('project_id', $p->id)->findOrFail($job);
        $abs = AnimationStorage::jobAbs($p->id, $j->id).'/previews/'.$name;
        abort_unless(is_file($abs), 404);

        return response()->file($abs, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=0, no-store']);
    }

    public function sample(Request $request, string $file): BinaryFileResponse
    {
        abort_unless(preg_match('/^(?:(ibu|ayah|koin|nasi|cabai|tamu)\.(jpg|mp4)|role-(?:ayah|ibu|raka)\.mp3|preview-[MF][1-5]-(?:misteri|komedi|soft|off)\.mp3)$/D', $file)
            || (preg_match('/^fx-([a-z_]+)\.mp3$/D', $file, $match) && isset(AnimationCatalog::raw()['sfx'][$match[1]])), 404);
        $path = storage_path('app/private/samples/'.$file);
        abort_unless(is_file($path), 404);
        $headers = ['Cache-Control' => 'private, no-store'];

        return $request->boolean('download')
            ? response()->download($path, str_replace(['ibu.', 'ayah.', 'koin.', 'nasi.', 'cabai.', 'tamu.'], ['Ibu-Menggoreng-Beras.', 'Ayah-Menanam-Uang.', 'Ayah-Menanam-Uang-2D.', 'Ibu-Menggoreng-Beras-2D.', 'Ibu-Menanam-Cabai-2D.', 'Bel-Pintu-Misterius.'], $file), $headers)
            : response()->file($path, $headers);
    }

    public function kaggleStatus(): JsonResponse
    {
        return response()->json(['data' => app(KaggleQuota::class)->state()]);
    }

    public function kaggleToggle(Request $request): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);
        app(KaggleQuota::class)->setEnabled((bool) $request->boolean('enabled'));

        return response()->json(['data' => app(KaggleQuota::class)->state()]);
    }

    private function owned(Request $request, string $id): AnimationProject
    {
        return AnimationProject::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function absFromRel(string $rel): string
    {
        $root = rtrim((string) config('filesystems.disks.'.AnimationStorage::disk().'.root'), '/');

        return ($root === '' ? storage_path('app/private') : $root).'/'.ltrim($rel, '/');
    }
}
