<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KkVoice;
use App\Services\Kriukarta\CastingException;
use App\Services\Kriukarta\CastingService;
use App\Services\Kriukarta\KeyManager;
use App\Services\Kriukarta\KriukartaSettings;
use App\Support\KriukartaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class VoiceController extends Controller
{
    public function __construct(
        private readonly CastingService $casting,
        private readonly KeyManager $keys,
        private readonly KriukartaSettings $settings,
    ) {}

    private function admin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(Request $request): Response
    {
        $this->admin($request);
        $teamId = KriukartaContext::teamId();
        $roles = $this->casting->rolesView($teamId);
        $samples = json_decode((string) file_get_contents(resource_path('kriukarta/sampel.json')), true) ?: [];
        $voicesCount = KkVoice::query()->where('team_id', $teamId)->count();
        $live = (bool) config('kriukarta.tts.live') && $this->settings->ttsLiveRequested();

        return Inertia::render('Kriukarta/Admin/Voices', [
            'roles' => $roles,
            'samples' => $samples,
            'voicesCount' => $voicesCount,
            'castVersion' => $this->casting->currentCastVersion($teamId),
            'liveEnabled' => $live,
            'summary' => $this->casting->checkCasting($teamId),
        ]);
    }

    public function sync(Request $request): JsonResponse
    {
        $this->admin($request);
        $results = $this->keys->syncTeamVoices(KriukartaContext::teamId());

        return response()->json(['ok' => true, 'results' => $results, 'summary' => $this->casting->checkCasting(KriukartaContext::teamId())]);
    }

    public function cast(Request $request, string $role): JsonResponse
    {
        $this->admin($request);
        $data = Validator::make($request->all(), [
            'voice_row_id' => ['required', 'uuid'],
            'settings' => ['sometimes', 'array'],
            'settings.stability' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'settings.similarity_boost' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'settings.style' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'settings.speed' => ['sometimes', 'numeric', 'min:0.7', 'max:1.2'],
        ])->validate();
        try {
            $cast = $this->casting->lockRole(KriukartaContext::teamId(), $role, $data['voice_row_id'], $data['settings'] ?? null);
        } catch (CastingException $e) {
            return response()->json(['ok' => false, 'error' => $e->errorCode], 422);
        }

        return response()->json([
            'ok' => true,
            'cast' => [
                'id' => $cast->id, 'role' => $cast->role_slug, 'version' => $cast->version,
                'voice_row_id' => $cast->voice_row_id, 'model_id' => $cast->model_id,
                'settings' => $cast->settings, 'locked_at' => $cast->locked_at?->toIso8601String(),
            ],
            'cast_version' => $this->casting->currentCastVersion(KriukartaContext::teamId()),
        ]);
    }

    public function auditions(Request $request, string $voice): JsonResponse
    {
        $this->admin($request);
        $voiceRow = KkVoice::query()->where('team_id', KriukartaContext::teamId())->findOrFail($voice);
        $live = (bool) config('kriukarta.tts.live') && $this->settings->ttsLiveRequested();
        if (! $live) {
            return response()->json(['ok' => false, 'error' => 'AUDITION_LIVE_DISABLED', 'message' => 'Audisi berbayar hanya tersedia saat mode ElevenLabs live diaktifkan admin.'], 422);
        }
        if (! $request->boolean('confirm_cost')) {
            return response()->json(['ok' => false, 'error' => 'AUDITION_CONFIRM_REQUIRED', 'message' => 'Audisi berbayar memerlukan konfirmasi biaya eksplisit.'], 422);
        }
        if ((float) config('kriukarta.episode_credit_ceiling', 0) <= 0) {
            return response()->json(['ok' => false, 'error' => 'BUDGET_POLICY', 'message' => 'Plafon kredit masih 0; audisi ditahan.'], 422);
        }

        // Paid auditions are intentionally gated behind live permission; execution uses the same
        // reservation path as production when enabled by an administrator with quota.
        return response()->json([
            'ok' => false,
            'error' => 'AUDITION_EXECUTION_DISABLED',
            'message' => 'Jalur audisi live belum diaktifkan pada pemasangan ini untuk mencegah pemakaian kredit tanpa pengawasan. Gunakan engine TTS produksi.',
            'voice' => ['id' => $voiceRow->id, 'voice_id' => $voiceRow->voice_id, 'name' => $voiceRow->name],
        ], 422);
    }
}
