<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Kriukarta\DoctorService;
use App\Services\Kriukarta\KriukartaSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class HealthController extends Controller
{
    private function admin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin(), 403);
    }

    public function index(Request $request, DoctorService $doctor, KriukartaSettings $settings): Response
    {
        $this->admin($request);
        $report = $doctor->report();

        return Inertia::render('Kriukarta/Admin/Health', [
            'report' => $report,
            'settings' => [
                'tts_live_env' => (bool) config('kriukarta.tts.live'),
                'tts_live_requested' => $settings->ttsLiveRequested(),
                'local_fallback' => $settings->localFallbackEnabled(),
                'episode_credit_ceiling' => (float) config('kriukarta.episode_credit_ceiling'),
                'rate_ceiling' => (float) config('kriukarta.rate_ceiling'),
                'planner' => config('kriukarta.planner'),
                'model' => config('kriukarta.ollama.model'),
            ],
        ]);
    }

    public function json(Request $request, DoctorService $doctor): JsonResponse
    {
        $this->admin($request);

        return response()->json($doctor->report());
    }

    public function updateSettings(Request $request, KriukartaSettings $settings): JsonResponse
    {
        $this->admin($request);
        $data = Validator::make($request->all(), [
            'tts_live_enabled' => ['sometimes', 'boolean'],
            'local_fallback_enabled' => ['sometimes', 'boolean'],
        ])->validate();
        if (array_key_exists('tts_live_enabled', $data)) {
            if ($data['tts_live_enabled'] && ! config('kriukarta.tts.live')) {
                return response()->json([
                    'ok' => false,
                    'error' => 'TTS_LIVE_ENV_DISABLED',
                    'message' => 'Izin produksi live masih dikunci oleh KRIUKARTA_TTS_LIVE=false di .env. Ubah setelah kebijakan biaya & key siap.',
                ], 422);
            }
            $settings->set('tts_live_enabled', (bool) $data['tts_live_enabled']);
        }
        if (array_key_exists('local_fallback_enabled', $data)) {
            $settings->set('local_fallback_enabled', (bool) $data['local_fallback_enabled']);
        }

        return response()->json([
            'ok' => true,
            'settings' => [
                'tts_live_requested' => $settings->ttsLiveRequested(),
                'local_fallback' => $settings->localFallbackEnabled(),
            ],
        ]);
    }
}
