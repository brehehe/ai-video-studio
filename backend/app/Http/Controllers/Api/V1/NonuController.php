<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\VideoProject;
use App\Services\Animation\AnimationCatalog;
use App\Services\Animation\KaggleQuota;
use App\Services\Nonu\CharacterVault;
use App\Services\Nonu\NonuProjectManager;
use App\Services\Nonu\NonuScriptParser;
use App\Services\Nonu\NonuStorage;
use App\Services\Nonu\NonuVoiceMapper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NonuController extends Controller
{
    public function __construct(
        private NonuProjectManager $manager,
        private CharacterVault $vault,
        private NonuScriptParser $parser,
    ) {}

    public function capabilities(): JsonResponse
    {
        $cat = AnimationCatalog::raw();

        return response()->json([
            'nonu' => array_merge($this->manager->bootstrapConfig(), [
                'version' => '2.0',
                'endpoints' => [
                    'characters' => '/api/v1/characters',
                    'parse' => '/api/v1/nonu/parse',
                    'projects' => '/api/v1/nonu/projects',
                ],
                'catalog' => [
                    'sets' => array_keys($cat['sets'] ?? []),
                    'props' => array_keys($cat['props'] ?? []),
                    'voices' => array_column($cat['voices'] ?? [], 'key'),
                ],
                'kaggle' => app(KaggleQuota::class)->state(),
            ]),
        ]);
    }

    public function characters(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->vault->library($request->user(), $request->boolean('with_drafts'))]);
    }

    public function storeCharacter(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'age' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:20'],
            'style_type' => ['sometimes', 'string', 'in:3d_cartoon,human_realistic'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'voice_profile_id' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', array_keys(NonuVoiceMapper::voices()))],
            'save' => ['sometimes', 'boolean'],
        ]);
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $c = $this->vault->createDraft($request->user(), $request->only(['name', 'age', 'gender', 'description', 'voice_profile_id']),
            (string) $request->input('style_type', '3d_cartoon'), $request->boolean('save', true));

        return response()->json(['data' => $this->vault->payload($c, $request->user())], 201);
    }

    public function promoteCharacter(Request $request, string $character): JsonResponse
    {
        $c = $this->vault->promote(Character::query()->findOrFail($character), $request->user());

        return response()->json(['data' => $this->vault->payload($c, $request->user())]);
    }

    public function characterAsset(Request $request, string $character): BinaryFileResponse
    {
        $c = Character::query()->findOrFail($character);
        $can = ((int) $c->user_id === (int) $request->user()->id) || ($c->is_saved && $c->user_id === null);
        abort_unless($can, 403);
        if (! $c->asset_path || ! is_file(NonuStorage::abs($c->asset_path))) {
            $this->vault->writeSheet($c);
            $c->refresh();
        }
        $abs = NonuStorage::abs((string) $c->asset_path);
        abort_unless(is_file($abs), 404);

        return response()->file($abs, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'private, max-age=600']);
    }

    public function parseScript(Request $request): JsonResponse
    {
        $web = new \App\Http\Controllers\Web\NonuController($this->manager, $this->vault, $this->parser);

        // logika sama dengan endpoint web; panggil lewat method publiknya
        return $web->parseScript($request);
    }

    public function index(Request $request): JsonResponse
    {
        $items = VideoProject::query()->where('user_id', $request->user()->id)->orderByDesc('updated_at')->limit(50)->get();

        return response()->json(['data' => $items->map(fn (VideoProject $p) => $this->manager->payload($p, false))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $web = new \App\Http\Controllers\Web\NonuController($this->manager, $this->vault, $this->parser);

        return $web->storeProject($request);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $p = $this->owned($request, $id);

        return response()->json(['data' => $this->manager->payload($p, true)]);
    }

    public function render(Request $request, string $id): JsonResponse
    {
        $web = new \App\Http\Controllers\Web\NonuController($this->manager, $this->vault, $this->parser);

        return $web->renderProject($request, $id);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $p = $this->manager->cancel($this->owned($request, $id));

        return response()->json(['data' => $this->manager->payload($p, true)]);
    }

    public function export(Request $request, string $id, string $kind): BinaryFileResponse
    {
        $web = new \App\Http\Controllers\Web\NonuController($this->manager, $this->vault, $this->parser);

        return $web->exportFile($request, $id, $kind);
    }

    private function owned(Request $request, string $id): VideoProject
    {
        return VideoProject::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
