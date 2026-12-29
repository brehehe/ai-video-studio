<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\StudioTask;
use App\Models\VideoProject;
use App\Services\Nonu\CharacterVault;
use App\Services\Nonu\GpuProviderManager;
use App\Services\Nonu\HyperFramesRenderer;
use App\Services\Nonu\KriukartaStudio;
use App\Services\Nonu\NonuProjectManager;
use App\Services\Nonu\NonuScriptParser;
use App\Services\Nonu\NonuStorage;
use App\Services\Nonu\NonuVoiceMapper;
use App\Services\Nonu\RemotionRenderer;
use App\Services\Nonu\WarungAudio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NonuController extends Controller
{
    public function __construct(
        private NonuProjectManager $manager,
        private CharacterVault $vault,
        private NonuScriptParser $parser,
    ) {}

    private function configPayload(Request $request): array
    {
        return array_merge($this->manager->bootstrapConfig(), [
            'warung_audio' => WarungAudio::available($request->user()->id),
            'hyperframes' => app(HyperFramesRenderer::class)->available(),
            'remotion' => app(RemotionRenderer::class)->available(),
            'worker_providers' => app(GpuProviderManager::class)->statuses(),
            'kriukarta' => app(KriukartaStudio::class)->uiPayload($request->user()),
            'warung_audio_download' => WarungAudio::available($request->user()->id) ? '/nonu/audio/warung.zip' : null,
            'warung_audio_manifest' => WarungAudio::available($request->user()->id) ? WarungAudio::manifest($request->user()->id) : null,
            'structured_example' => "Judul: Bakso Sore di Kampung\nGaya Visual: 3D Cartoon\nNarasi:\nScene 1: Sore hari, Sari menghampiri gerobak bakso. Sari: \"Pak, satu bakso hangat ya.\"\nScene 2: Penjual Bakso: \"Siap, sebentar ya.\"\nKarakter:\n- Sari (28 Tahun) [Perempuan]\n- Penjual Bakso (56 Tahun) [Laki-laki, kumis, celemek biru]\nVoice Over:\nNarator: M2\nSari: F2\nPenjual Bakso: M1",
        ]);
    }

    private function projectsPayload(Request $request): array
    {
        return VideoProject::query()->where('user_id', $request->user()->id)
            ->withCount('scenes')->orderByDesc('updated_at')->limit(30)->get()
            ->map(fn (VideoProject $p) => array_merge($this->manager->payload($p, false), ['scenes_count' => $p->scenes_count]))
            ->values()->all();
    }

    public function warungLibrary(Request $request): BinaryFileResponse
    {
        $owner = (int) $request->user()->id;
        abort_unless(WarungAudio::available($owner), 404, 'Paket audio Warung Sore belum tersedia.');
        $tmp = tempnam(sys_get_temp_dir(), 'nonu-warung-');
        if ($tmp === false) {
            abort(503, 'Berkas sementara tidak dapat dibuat.');
        }
        try {
            WarungAudio::archive($owner, $tmp);
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }

        return response()->download($tmp, 'audio-warung-sore.zip', [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, max-age=0, no-store',
        ])->deleteFileAfterSend(true);
    }

    public function index(Request $request): Response
    {
        return Inertia::render('NonuStudio', [
            'config' => $this->configPayload($request),
            'characters' => $this->vault->library($request->user(), true),
            'projects' => $this->projectsPayload($request),
            'user' => ['name' => $request->user()->name, 'email' => $request->user()->email],
        ]);
    }

    public function bootstrap(Request $request): JsonResponse
    {
        return response()->json([
            'config' => $this->configPayload($request),
            'characters' => $this->vault->library($request->user(), true),
            'projects' => $this->projectsPayload($request),
        ]);
    }

    public function characters(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->vault->library($request->user(), true)]);
    }

    public function parseScript(Request $request): JsonResponse
    {
        $v = Validator::make($request->all(), [
            'text' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'visual_style' => ['sometimes', 'nullable', 'string', 'max:40'],
            'narrative' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'characters' => ['sometimes', 'array', 'max:8'],
            'voice_over' => ['sometimes', 'array'],
        ]);
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $text = trim((string) $request->input('text', ''));
        $parsed = $text !== '' ? $this->parser->parseStructured($text) : [];
        $title = trim((string) ($request->input('title') ?: ($parsed['title'] ?? '')));
        $narrative = trim((string) ($request->input('narrative') ?: ($parsed['narrative_raw'] ?? '')));
        if ($narrative === '' && $text !== '' && empty($parsed['has_structure'])) {
            $narrative = $text;
        }
        $style = (string) ($request->input('visual_style') ?: ($parsed['visual_style'] ?? '3d_cartoon'));
        if (! in_array($style, NonuScriptParser::STYLES, true)) {
            $style = '3d_cartoon';
        }
        $rawChars = $request->input('characters');
        if (! is_array($rawChars) || $rawChars === []) {
            $rawChars = $parsed['characters'] ?? [];
        }
        $voiceMap = array_merge($parsed['voice_over'] ?? [], is_array($request->input('voice_over')) ? $request->input('voice_over') : []);
        $chars = [];
        foreach ($rawChars as $c) {
            if (! is_array($c)) {
                continue;
            }
            $name = trim((string) ($c['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $age = isset($c['age']) && is_numeric($c['age']) ? max(1, min(120, (int) $c['age'])) : null;
            $desc = trim((string) ($c['description'] ?? ''));
            $gender = NonuVoiceMapper::detectGender($name, $desc, $c['gender'] ?? null);
            $explicit = $c['voice_profile_id'] ?? ($voiceMap[CharacterVault::normalizeName($name)] ?? null);
            $vm = NonuVoiceMapper::map($age, $gender, $name, $desc, $explicit);
            $saved = $this->vault->findLibraryMatch($request->user(), $name);
            $chars[] = [
                'id' => $c['id'] ?? null,
                'name' => $name, 'age' => $age, 'gender' => $gender, 'description' => $desc ?: null,
                'voice_profile_id' => $vm['voice'], 'voice_pitch' => $vm['pitch'], 'voice_speed' => $vm['speed'],
                'voice_reason' => $vm['reason'],
                'match_saved_id' => $saved?->id, 'is_saved' => (bool) $saved,
            ];
        }
        $scenes = [];
        foreach ($this->parser->splitScenes($narrative) as $chunk) {
            $scenes[] = [
                'narration_text' => $chunk,
                'duration_sec' => $this->parser->estimateDurationSec($chunk),
                'action_emotion' => $this->manager->deriveActionEmotion($chunk),
            ];
        }
        $narrator = NonuVoiceMapper::narratorVoice($request->input('narrator_voice') ?: ($voiceMap['narrator'] ?? null));

        return response()->json([
            'data' => [
                'title' => $title ?: 'Video NONU', 'visual_style' => $style,
                'narrative_raw' => $narrative, 'characters' => $chars, 'scenes' => $scenes,
                'voice_over' => $voiceMap, 'narrator_voice' => $narrator,
                'has_structure' => (bool) ($parsed['has_structure'] ?? false),
                'illustration_files' => $parsed['illustrations'] ?? [],
            ],
        ]);
    }

    public function storeCharacter(Request $request): JsonResponse
    {
        $voiceKeys = array_keys(NonuVoiceMapper::voices());
        $v = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'age' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:20'],
            'style_type' => ['sometimes', 'string', 'in:3d_cartoon,2d_cartoon,human_realistic'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'voice_profile_id' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', $voiceKeys)],
            'shirt_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'references' => ['sometimes', 'array', 'max:12'],
            'references.*' => ['uuid', 'distinct'],
            'profile' => ['sometimes', 'array:personality,relations,outfit,movement,role,body,face_shape,expression,speech,accessories'],
            'appearance' => ['sometimes', 'array:height,hair,hair_color,skin,pants,face,pitch,speed'],
            'appearance.height' => 'nullable|integer|between:90,205',
            'appearance.hair' => 'nullable|in:pendek,jambul,kuncir,sanggul,cepak,hijab',
            'appearance.face' => 'nullable|in:kacamata,kumis,polos',
            'appearance.hair_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'appearance.skin' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'appearance.pants' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'appearance.pitch' => 'nullable|numeric|between:0.85,1.15',
            'appearance.speed' => 'nullable|numeric|between:0.85,1.20',
            'profile.*' => ['nullable', 'string', 'max:300'],
            'save' => ['sometimes', 'boolean'],
        ]);
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $style = (string) $request->input('style_type', '3d_cartoon');
        $save = $request->has('save') ? $request->boolean('save') : true;
        $refs = collect($request->input('references', []))->map(fn (string $id) => StudioTask::imageFor($request->user(), $id));
        $c = $this->vault->createDraft($request->user(), $request->only(['name', 'age', 'gender', 'description', 'voice_profile_id']), $style, $save, $refs->isNotEmpty());
        if ($primary = $refs->first()) {
            $app = $c->appearance;
            $app['reference_ids'] = $refs->pluck('id')->all();
            $app['profile'] = $request->input('profile', []);
            $app['locked'] = true;
            $app['readiness'] = 'reference';
            $shirt = ltrim((string) ($primary->result['vision']['shirt'] ?? ''), '#');
            if (preg_match('/^[0-9a-f]{6}$/i', $shirt)) {
                $app['shirt'] = strtoupper($shirt);
            }
            $outfit = mb_strtolower(($app['profile']['outfit'] ?? '').' '.$primary->input['prompt']);
            foreach (['kuning' => 'F4C23B', 'merah' => 'CD3C3C', 'biru' => '2F72B8', 'hijau' => '358556', 'hitam' => '202126', 'putih' => 'F2EFE9', 'ungu' => '8F5FB7', 'cokelat' => '915E3E'] as $color => $hex) {
                if (preg_match('/(?:kaus|kaos|blus|baju|kemeja|jaket|gaun)\s+(?:warna\s+)?'.$color.'\b/u', $outfit)) {
                    $app['shirt'] = $hex;
                    break;
                }
            }
            if ($request->filled('shirt_color')) {
                $app['shirt'] = strtoupper(substr($request->input('shirt_color'), 1));
            }
            $visual = mb_strtolower(($primary->result['vision']['description'] ?? '').' '.$primary->input['prompt']);
            foreach (['sanggul' => 'sanggul', 'hair bun' => 'sanggul', 'ponytail' => 'kuncir', 'hijab' => 'hijab', 'kuncir' => 'kuncir', 'cepak' => 'cepak'] as $term => $hair) {
                if (str_contains($visual, $term)) {
                    $app['hair'] = $hair;
                    break;
                }
            }
            foreach ($request->input('appearance', []) as $key => $value) {
                if (filled($value)) {
                    $app[$key] = match ($key) {
                        'skin','pants','hair_color' => strtoupper(substr($value, 1)),
                        'height' => (int) $value,
                        'pitch','speed' => (float) $value,
                        default => $value === 'polos' ? '' : $value,
                    };
                }
            }
            $identity = sprintf('%s, %s. Kulit %s, rambut %s %s, baju %s, bawahan %s. Suara %s, pitch %.2f, laju %.2f.',
                $c->name, $c->description, $app['skin'], $app['hair'], $app['hair_color'], $app['shirt'], $app['pants'],
                $c->voice_profile_id, $app['pitch'], $app['speed']);
            $c->update(['appearance' => $app, 'asset_path' => $primary->path, 'prompt_dna' => $identity]);
        }

        return response()->json(['data' => $this->vault->payload($c, $request->user())], 201);
    }

    public function saveCharacter(Request $request, string $character): JsonResponse
    {
        $c = Character::query()->findOrFail($character);
        $c = $this->vault->promote($c, $request->user());

        return response()->json(['data' => $this->vault->payload($c, $request->user())]);
    }

    public function characterAsset(Request $request, string $character): BinaryFileResponse
    {
        $c = Character::query()->findOrFail($character);
        $user = $request->user();
        $can = $c->is_saved && ($c->user_id === null || (int) $c->user_id === (int) $user->id);
        $can = $can || ((int) $c->user_id === (int) $user->id);
        abort_unless($can, 403);
        if (! $c->asset_path || ! is_file(NonuStorage::abs($c->asset_path))) {
            $this->vault->writeSheet($c);
            $c->refresh();
        }
        $abs = NonuStorage::abs((string) $c->asset_path);
        abort_unless(is_file($abs), 404);

        return response()->file($abs, ['Content-Type' => str_ends_with($abs, '.svg') ? 'image/svg+xml' : mime_content_type($abs), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=600']);
    }

    public function storeProject(Request $request): JsonResponse
    {
        $data = $this->decodeFields($request, ['characters', 'scenes', 'voice_over', 'options', 'scenes_json', 'characters_json']);
        $v = Validator::make($data, [
            'title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'narrative_raw' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'paste_text' => ['sometimes', 'nullable', 'string', 'max:12000'],
            'visual_style' => ['sometimes', 'string', 'in:3d_cartoon,2d_cartoon,human_realistic'],
            'characters' => ['sometimes', 'array', 'max:8'],
            'scenes' => ['sometimes', 'array', 'max:12'],
            'voice_over' => ['sometimes', 'array'],
            'narrator_voice' => ['sometimes', 'nullable', 'string', 'max:20'],
            'intro_text' => ['sometimes', 'nullable', 'string', 'max:240'],
            'outro_text' => ['sometimes', 'nullable', 'string', 'max:240'],
            'bgm' => ['sometimes', 'nullable'],
            'title_mode' => ['sometimes', 'string', 'in:hook,none'],
            'title_text' => ['sometimes', 'nullable', 'string', 'max:120'],
            'production_mode' => ['sometimes', 'string', 'in:full_automatic,semi_automatic,manual_director'],
            'resolution' => 'sometimes|in:hd,fullhd',
            'music_mode' => 'sometimes|in:komedi,soft,misteri', 'sfx' => 'sometimes|boolean',
            'recordings' => 'sometimes|array|max:10',
            'recordings.*' => 'file|mimetypes:audio/wav,audio/x-wav,audio/mpeg,audio/mp4,audio/ogg,audio/webm,video/webm,video/mp4|max:8192',
            'global_asset_id' => 'nullable|uuid',
            'scenes.*.asset_id' => 'nullable|uuid', 'scenes.*.source_scene_id' => 'nullable|uuid',
            'scenes.*.camera' => 'nullable|in:lebar,dekat,dua_tokoh,gerak_mendekat,reaksi',
            'scenes.*.location' => 'nullable|in:gang,kelas,lapangan,halaman,dapur,kebun',
            'scenes.*.action_emotion' => 'nullable|string|max:600',
            'scenes.*.illustration' => 'nullable|string|max:600',
            'ratio' => 'sometimes|in:9:16,16:9,1:1',
            'caption' => 'sometimes|in:burned_and_srt,srt_only,none',
            'parent_id' => 'nullable|uuid',
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        if ($v->fails()) {
            throw new ValidationException($v);
        }
        $hasContent = trim((string) ($data['narrative_raw'] ?? '')) !== ''
            || trim((string) ($data['paste_text'] ?? '')) !== ''
            || ! empty($data['characters']) || ! empty($data['scenes']);
        if (! $hasContent) {
            throw ValidationException::withMessages(['narrative_raw' => 'Isi narasi, tempel naskah terstruktur, atau tambahkan karakter terlebih dahulu.']);
        }
        $sceneFiles = [];
        $rawSceneFiles = $request->file('scene_images');
        if (is_array($rawSceneFiles)) {
            foreach ($rawSceneFiles as $k => $f) {
                if ($f instanceof UploadedFile) {
                    $sceneFiles[(int) $k] = $f;
                }
            }
        } elseif ($rawSceneFiles instanceof UploadedFile) {
            $sceneFiles[0] = $rawSceneFiles;
        }
        for ($i = 0; $i < 12; $i++) {
            $f = $request->file('scene_image_'.$i);
            if ($f instanceof UploadedFile) {
                $sceneFiles[$i] = $f;
            }
        }
        $globalFiles = [];
        $rawGlobal = $request->file('illustrations');
        if (is_array($rawGlobal)) {
            foreach ($rawGlobal as $f) {
                if ($f instanceof UploadedFile) {
                    $globalFiles[] = $f;
                }
            }
        } elseif ($rawGlobal instanceof UploadedFile) {
            $globalFiles[] = $rawGlobal;
        }
        foreach (array_merge(array_values($sceneFiles), $globalFiles) as $file) {
            if (! $file->isValid()) {
                throw ValidationException::withMessages(['illustrations' => 'Berkas ilustrasi gagal diunggah.']);
            }
            $mime = strtolower((string) $file->getMimeType());
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw ValidationException::withMessages(['illustrations' => 'Ilustrasi harus JPG, PNG, atau WEBP.']);
            }
            if ($file->getSize() > 8 * 1024 * 1024) {
                throw ValidationException::withMessages(['illustrations' => 'Ukuran ilustrasi maksimal 8 MB.']);
            }
        }
        // dukung field JSON scenes_json / characters_json (multipart)
        if (empty($data['scenes']) && ! empty($data['scenes_json'])) {
            $data['scenes'] = $data['scenes_json'];
        }
        if (empty($data['characters']) && ! empty($data['characters_json'])) {
            $data['characters'] = $data['characters_json'];
        }
        $idem = $request->header('Idempotency-Key') ?: ($data['idempotency_key'] ?? null);
        $project = $this->manager->createProject($request->user(), $data, $sceneFiles, $globalFiles, $idem ?: null);
        $created = $project->wasRecentlyCreated;

        return response()->json(['data' => $this->manager->payload($project->fresh(), true)], $created ? 201 : 200);
    }

    /** Decode field JSON string dari multipart/form-data. */
    private function decodeFields(Request $request, array $jsonFields): array
    {
        $all = $request->except(array_merge(['scene_images', 'illustrations'], array_map(fn ($i) => 'scene_image_'.$i, range(0, 11))));
        foreach ($jsonFields as $f) {
            if (isset($all[$f]) && is_string($all[$f])) {
                $decoded = json_decode($all[$f], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $all[$f] = $decoded;
                }
            }
        }

        return $all;
    }

    public function listProjects(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->projectsPayload($request)]);
    }

    public function showProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);

        return response()->json(['data' => $this->manager->payload($p, true)]);
    }

    public function renderProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        $overrides = [];
        foreach (['bgm', 'intro_text', 'outro_text'] as $k) {
            if ($request->has($k)) {
                $overrides[$k] = $k === 'bgm' ? $request->boolean($k) : mb_substr(trim((string) $request->input($k)), 0, 240);
            }
        }
        if ($request->filled('title_mode') && in_array($request->input('title_mode'), ['hook', 'none'], true)) {
            $overrides['title_mode'] = $request->input('title_mode');
        }
        if ($request->filled('narrator_voice') && NonuVoiceMapper::isVoice($request->input('narrator_voice'))) {
            $overrides['narrator_voice'] = $request->input('narrator_voice');
        }
        if (isset($p->options['artwork'])) {
            $overrides = [];
        }
        $p = $this->manager->render($p, $overrides);

        return response()->json(['data' => $this->manager->payload($p, true)], 202);
    }

    public function cancelProject(Request $request, string $project): JsonResponse
    {
        $p = $this->owned($request, $project);
        $p = $this->manager->cancel($p);

        return response()->json(['data' => $this->manager->payload($p, true)]);
    }

    public function sceneIllustration(Request $request, string $project, string $scene): BinaryFileResponse
    {
        $p = $this->owned($request, $project);
        $s = $p->scenes()->findOrFail($scene);
        abort_unless($s->illustration_image_path, 404);
        $abs = NonuStorage::abs($s->illustration_image_path);
        abort_unless(is_file($abs), 404);
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg',
        };

        return response()->file($abs, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=600']);
    }

    public function exportFile(Request $request, string $project, string $kind): BinaryFileResponse
    {
        $p = $this->owned($request, $project);
        $map = [
            'clean' => ['clean.mp4', 'video/mp4', 'mp4', false],
            'no_music' => ['no_music.mp4', 'video/mp4', 'mp4', false],
            'mp4' => ['video.mp4', 'video/mp4', 'mp4', true],
            'poster' => ['poster.png', 'image/png', 'png', true],
            'srt' => ['teks.srt', 'application/x-subrip', 'srt', false],
            'ass' => ['subs.ass', 'text/plain; charset=utf-8', 'ass', false],
            'warung' => ['warung.zip', 'application/zip', 'zip', false],
            'warung_bgm' => ['assets/gerobak.wav', 'audio/wav', 'wav', false],
            'warung_ambience' => ['assets/warung.wav', 'audio/wav', 'wav', false],
            'warung_sfx' => ['assets/denting.wav', 'audio/wav', 'wav', false],
            'bundle' => ['bundle.zip', 'application/zip', 'zip', false],
            'plan' => ['plan.json', 'application/json', 'json', false],
            'qa_status' => ['qa_status.json', 'application/json', 'json', false],
            'mix_report' => ['mix_report.json', 'application/json', 'json', false],
            'provenance' => ['provenance.json', 'application/json', 'json', false],
            'render_report' => ['render_report.json', 'application/json', 'json', false],
            'dialog_stem' => ['dialog_stem.wav', 'audio/wav', 'wav', false],
            'music_stem' => ['music_stem.wav', 'audio/wav', 'wav', false],
            'voice' => ['voice.json', 'application/json', 'json', false],
            'visual_qc' => ['visual_qc.json', 'application/json', 'json', false],
            'hyperframes' => ['hyperframes.zip', 'application/zip', 'zip', false],
        ];
        abort_unless(isset($map[$kind]), 404);
        [$file, $mime, $ext, $inlineDefault] = $map[$kind];
        $abs = NonuStorage::workAbs($p->id).'/'.$file;
        abort_unless(is_file($abs), 404, 'Berkas belum tersedia.');
        $suffix = match ($kind) {
            'warung' => '-audio-warung', 'warung_bgm' => '-bgm-komedi', 'warung_ambience' => '-ambience-warung',
            'warung_sfx' => '-sfx-denting', default => '',
        };
        $name = (string) (Str::slug((string) ($p->title ?: 'nonu-video')) ?: 'nonu-video').$suffix.'.'.$ext;
        $inline = $inlineDefault && ! $request->boolean('download');
        $headers = ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=0, no-store'];

        return response()->download($abs, $name, $headers, $inline ? 'inline' : 'attachment');
    }

    private function owned(Request $request, string $project): VideoProject
    {
        return VideoProject::query()->where('user_id', $request->user()->id)->findOrFail($project);
    }
}
