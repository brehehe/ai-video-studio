<?php

namespace App\Actions\Kriukarta;

use App\Jobs\PlanRevisionJob;
use App\Models\KkProject;
use App\Models\KkRevision;
use App\Services\Kriukarta\AssetCatalog;
use App\Services\Kriukarta\KriukartaAudit;
use App\Services\Kriukarta\KriukartaSettings;
use App\Services\Kriukarta\ScriptInput;
use App\Support\KriukartaContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StartEpisode
{
    public function __construct(
        private readonly AssetCatalog $catalog,
        private readonly KriukartaSettings $settings,
    ) {}

    /** @return array{project:KkProject,revision:KkRevision,created:bool} */
    public function handle(array $input, ?string $idempotencyKey): array
    {
        $key = trim((string) $idempotencyKey);
        if ($key === '' || strlen($key) > 128 || ! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Header Idempotency-Key wajib diisi (huruf, angka, titik, titik dua, strip, garis bawah).']);
        }
        $teamId = KriukartaContext::teamId();
        $userId = KriukartaContext::userId();
        if (! $userId) {
            throw ValidationException::withMessages(['auth' => 'Pengguna tidak terautentikasi.']);
        }
        $existing = KkRevision::query()->where('team_id', $teamId)->where('idempotency_key', $key)->first();
        if ($existing) {
            return ['project' => $existing->project()->firstOrFail(), 'revision' => $existing, 'created' => false];
        }
        $data = ScriptInput::validate($input);
        $catalog = $this->catalog->activeCatalog($teamId);
        if (! $catalog) {
            $this->catalog->import();
            $catalog = $this->catalog->activeCatalog($teamId);
        }
        $castVersion = $this->settings->castVersion();
        $manifestHash = (string) $catalog->manifest_hash;
        $hashInput = hash('sha256', $data['judul']."\0".$data['narasi']."\0".$manifestHash."\0".$castVersion);
        $words = count(preg_split('/\s+/u', trim($data['narasi']), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        [$project, $revision] = DB::transaction(function () use ($teamId, $userId, $data, $catalog, $castVersion, $manifestHash, $hashInput, $key, $words) {
            $project = KkProject::query()->create([
                'team_id' => $teamId,
                'owner_id' => $userId,
                'title' => $data['judul'],
            ]);
            $revision = KkRevision::query()->create([
                'team_id' => $teamId,
                'project_id' => $project->id,
                'revision_no' => 1,
                'title' => $data['judul'],
                'narrative' => $data['narasi'],
                'profile' => [
                    'planner' => config('kriukarta.planner'),
                    'voice_mode' => null,
                    'stats' => ['characters' => mb_strlen($data['narasi']), 'words' => $words],
                    'aliases' => [],
                ],
                'cast_version' => $castVersion,
                'catalog_id' => $catalog->id,
                'manifest_hash' => $manifestHash,
                'hash_input' => $hashInput,
                'status' => 'queued',
                'progress' => 2,
                'stage_message' => 'Masuk antrean perencanaan',
                'idempotency_key' => $key,
            ]);
            $project->forceFill(['latest_revision_id' => $revision->id])->save();
            KriukartaAudit::event($revision->id, 'queued', 2, ['message' => 'Masuk antrean perencanaan'], $userId);

            return [$project, $revision];
        });

        PlanRevisionJob::dispatch($revision->id)->onConnection('kk-heavy')->onQueue('kk-heavy')->afterCommit();

        return ['project' => $project, 'revision' => $revision->fresh(), 'created' => true];
    }
}
