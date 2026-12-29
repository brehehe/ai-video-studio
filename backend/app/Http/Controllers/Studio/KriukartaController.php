<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\KkProject;
use App\Models\KkRevision;
use App\Services\Kriukarta\AssetCatalog;
use App\Services\Kriukarta\CastingService;
use App\Services\Kriukarta\KriukartaSettings;
use App\Services\Kriukarta\RevisionPayload;
use App\Support\KriukartaContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KriukartaController extends Controller
{
    public function __construct(
        private readonly AssetCatalog $catalog,
        private readonly CastingService $casting,
        private readonly KriukartaSettings $settings,
    ) {}

    public function index(Request $request, RevisionPayload $payload): Response
    {
        $teamId = KriukartaContext::teamId();
        $userId = (string) $request->user()->id;
        $projects = KkProject::query()->where('team_id', $teamId)->where('owner_id', $userId)
            ->with('latestRevision')->orderByDesc('updated_at')->limit(12)->get()
            ->map(function (KkProject $p) use ($payload) {
                $rev = $p->latestRevision;
                $poster = $rev?->artifacts()->where('kind', 'poster')->first();
                return [
                    'id' => $p->id,
                    'title' => $p->title,
                    'updated_at' => $p->updated_at?->toIso8601String(),
                    'latest_revision_id' => $p->latest_revision_id,
                    'revision_no' => $rev?->revision_no,
                    'status' => $rev?->status ?? 'draft',
                    'status_label' => $payload->statusLabel($rev?->status ?? 'draft'),
                    'progress' => (int) ($rev?->progress ?? 0),
                    'poster_url' => $poster ? route('kk.artifact', $poster->id) : null,
                ];
            })->all();
        $cast = $this->casting->checkCasting($teamId);
        $live = (bool) config('kriukarta.tts.live') && $this->settings->ttsLiveRequested();
        $local = $this->settings->localFallbackEnabled();
        $summary = $this->catalog->summary($teamId);

        return Inertia::render('Kriukarta/Create', [
            'projects' => $projects,
            'catalog' => $summary,
            'castReady' => ! $cast['required_missing'] && $cast['voices'] > 0,
            'castSummary' => $cast,
            'voiceStatus' => [
                'live' => $live,
                'local_fallback' => $local,
                'mode' => $live ? 'elevenlabs_live' : ($local ? 'local_fallback' : 'not_ready'),
                'label' => $live ? 'ElevenLabs siap (live)' : ($local ? 'Suara lokal (uji, tanpa kredit)' : 'Belum siap — atur admin'),
            ],
            'rateCeiling' => (float) config('kriukarta.rate_ceiling'),
            'costMargin' => (float) config('kriukarta.cost_margin'),
            'episodeCeiling' => (float) config('kriukarta.episode_credit_ceiling'),
            'example' => [
                'judul' => 'Payung Hemat Bu Taktik',
                'narasi' => 'Hujan turun di halte. Bu Taktik membuka payung kecil. Nala bertanya, “Bu, kok bagian tengahnya bolong?” Bu Taktik tertawa, “Biar tahu kapan hujannya berhenti!”',
            ],
        ]);
    }

    public function projects(Request $request, RevisionPayload $payload): Response
    {
        $teamId = KriukartaContext::teamId();
        $userId = (string) $request->user()->id;
        $projects = KkProject::query()->where('team_id', $teamId)->where('owner_id', $userId)
            ->with(['latestRevision', 'revisions' => fn ($q) => $q->orderByDesc('revision_no')->limit(5)])
            ->orderByDesc('updated_at')->paginate(20)->through(function (KkProject $p) use ($payload) {
                $rev = $p->latestRevision;
                $poster = $rev?->artifacts()->where('kind', 'poster')->first();
                return [
                    'id' => $p->id,
                    'title' => $p->title,
                    'updated_at' => $p->updated_at?->toIso8601String(),
                    'latest_revision_id' => $p->latest_revision_id,
                    'revision_no' => $rev?->revision_no,
                    'status' => $rev?->status ?? 'draft',
                    'status_label' => $payload->statusLabel($rev?->status ?? 'draft'),
                    'progress' => (int) ($rev?->progress ?? 0),
                    'poster_url' => $poster ? route('kk.artifact', $poster->id) : null,
                    'revisions' => $p->revisions->map(fn (KkRevision $r) => [
                        'id' => $r->id, 'revision_no' => $r->revision_no, 'status' => $r->status,
                        'status_label' => $payload->statusLabel($r->status), 'title' => $r->title,
                        'created_at' => $r->created_at?->toIso8601String(),
                    ])->all(),
                ];
            });

        return Inertia::render('Kriukarta/Projects', ['projects' => $projects]);
    }
}
