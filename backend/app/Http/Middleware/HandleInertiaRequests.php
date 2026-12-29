<?php

namespace App\Http\Middleware;

use App\Services\Kriukarta\KriukartaSettings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $team = $user?->currentTeam();
        $role = $user?->currentRole();

        return array_merge(parent::share($request), [
            'appName' => config('app.name'),
            'auth' => [
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $role] : null,
                'team' => $team ? ['id' => $team->id, 'name' => $team->name] : null,
                'isAdmin' => $user ? $user->isAdmin() : false,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'kriukarta' => fn () => $this->kriukartaConfig(),
        ]);
    }

    private function kriukartaConfig(): array
    {
        $liveEnv = (bool) config('kriukarta.tts.live');
        $liveRequested = false;
        $localFallback = (bool) config('kriukarta.tts.local_fallback');
        try {
            $settings = app(KriukartaSettings::class);
            $liveRequested = $settings->ttsLiveRequested();
            $localFallback = $settings->localFallbackEnabled();
        } catch (\Throwable) {
        }
        $mode = ($liveEnv && $liveRequested) ? 'elevenlabs_live' : ($localFallback ? 'local_fallback' : 'not_ready');

        return [
            'enabled' => (bool) config('kriukarta.enabled'),
            'width' => (int) config('kriukarta.width'),
            'height' => (int) config('kriukarta.height'),
            'fps' => (int) config('kriukarta.fps'),
            'planner' => config('kriukarta.planner'),
            'tts_mode' => $mode,
            'tts_label' => $mode === 'elevenlabs_live' ? 'ElevenLabs aktif' : ($mode === 'local_fallback' ? 'Suara lokal (mode uji, tanpa kredit)' : 'Belum siap — atur ElevenLabs'),
            'rate_ceiling' => (float) config('kriukarta.rate_ceiling'),
            'cost_margin' => (float) config('kriukarta.cost_margin'),
            'episode_credit_ceiling' => (float) config('kriukarta.episode_credit_ceiling'),
            'timezone' => 'Asia/Jakarta',
        ];
    }
}
