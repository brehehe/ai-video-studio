<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Kriukarta\BudgetLedger;
use App\Services\Kriukarta\KriukartaSettings;
use App\Support\KriukartaContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UsageController extends Controller
{
    public function index(Request $request, BudgetLedger $ledger, KriukartaSettings $settings): Response
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $teamId = KriukartaContext::teamId();
        $overview = $ledger->overview($teamId);
        $overview['keys'] = array_map(function (array $key) {
            unset($key['availability']['sources']);
            return $key;
        }, $overview['keys']);

        return Inertia::render('Kriukarta/Admin/Usage', [
            'overview' => $overview,
            'policy' => [
                'tts_live_env' => (bool) config('kriukarta.tts.live'),
                'tts_live_requested' => $settings->ttsLiveRequested(),
                'local_fallback' => $settings->localFallbackEnabled(),
                'episode_credit_ceiling' => (float) config('kriukarta.episode_credit_ceiling'),
                'rate_ceiling' => (float) config('kriukarta.rate_ceiling'),
                'cost_margin' => (float) config('kriukarta.cost_margin'),
                'fresh_seconds' => (int) config('kriukarta.quota_fresh_seconds'),
            ],
            'timezone' => 'Asia/Jakarta',
        ]);
    }
}
