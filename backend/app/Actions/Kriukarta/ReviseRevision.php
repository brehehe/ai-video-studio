<?php

namespace App\Actions\Kriukarta;

use App\Jobs\PlanRevisionJob;
use App\Models\KkProject;
use App\Models\KkRevision;
use App\Services\Kriukarta\KriukartaAudit;
use App\Services\Kriukarta\KriukartaSettings;
use App\Services\Kriukarta\ScriptInput;
use App\Support\KriukartaContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReviseRevision
{
    public function __construct(private readonly KriukartaSettings $settings) {}

    public function handle(KkRevision $source, array $input, ?string $idempotencyKey = null): KkRevision
    {
        $teamId = KriukartaContext::teamId();
        $userId = KriukartaContext::userId();
        if (! $userId || $source->team_id !== $teamId) {
            throw ValidationException::withMessages(['revision' => 'Revisi tidak dapat diakses.']);
        }
        $key = trim((string) ($idempotencyKey ?: (string) Str::uuid7()));
        if (strlen($key) > 128 || ! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency-Key tidak valid.']);
        }
        $existing = KkRevision::query()->where('team_id', $teamId)->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }
        $data = ScriptInput::validate($input);
        $project = KkProject::query()->where('team_id', $teamId)->where('id', $source->project_id)->firstOrFail();
        $castVersion = $this->settings->castVersion();
        $words = count(preg_split('/\s+/u', trim($data['narasi']), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $revision = DB::transaction(function () use ($project, $source, $data, $teamId, $userId, $key, $castVersion, $words) {
            $nextNo = ((int) KkRevision::query()->where('project_id', $project->id)->max('revision_no')) + 1;
            $revision = KkRevision::query()->create([
                'team_id' => $teamId,
                'project_id' => $project->id,
                'revision_no' => $nextNo,
                'title' => $data['judul'],
                'narrative' => $data['narasi'],
                'profile' => [
                    'planner' => config('kriukarta.planner'),
                    'voice_mode' => null,
                    'stats' => ['characters' => mb_strlen($data['narasi']), 'words' => $words],
                    'aliases' => [],
                    'revised_from' => $source->id,
                ],
                'cast_version' => $castVersion,
                'catalog_id' => $source->catalog_id,
                'manifest_hash' => $source->manifest_hash,
                'hash_input' => hash('sha256', $data['judul']."\0".$data['narasi']."\0".$source->manifest_hash."\0".$castVersion),
                'status' => 'queued',
                'progress' => 2,
                'stage_message' => 'Masuk antrean perencanaan',
                'idempotency_key' => $key,
            ]);
            $project->forceFill(['title' => $data['judul'], 'latest_revision_id' => $revision->id])->save();
            KriukartaAudit::event($revision->id, 'queued', 2, ['message' => 'Revisi baru masuk antrean'], $userId);

            return $revision;
        });
        PlanRevisionJob::dispatch($revision->id)->onConnection('kk-heavy')->onQueue('kk-heavy')->afterCommit();

        return $revision->fresh();
    }
}
