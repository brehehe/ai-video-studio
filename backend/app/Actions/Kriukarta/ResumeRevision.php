<?php

namespace App\Actions\Kriukarta;

use App\Jobs\PlanRevisionJob;
use App\Jobs\RenderRevisionJob;
use App\Jobs\SynthesizeRevisionJob;
use App\Models\KkRevision;
use App\Services\Kriukarta\KriukartaAudit;
use App\Services\Kriukarta\KriukartaPaths;
use Illuminate\Support\Facades\DB;

class ResumeRevision
{
    public function handle(KkRevision $revision): KkRevision
    {
        if (! in_array($revision->status, ['waiting_setup', 'waiting_planner', 'waiting_voice', 'waiting_quota', 'waiting_capacity', 'waiting_reconciliation', 'retry_scheduled', 'failed'], true)) {
            if ($revision->status === 'ready') {
                return $revision;
            }
            if (in_array($revision->status, ['queued', 'validating', 'planning', 'casting', 'budgeting', 'synthesizing', 'timing', 'animating', 'mixing', 'encoding', 'verifying'], true)) {
                return $revision;
            }
            return $revision;
        }
        $shots = $revision->shots()->count();
        $segments = $revision->segments()->get();
        $allAudio = $segments->isNotEmpty() && $segments->every(function ($s) {
            if (! $s->audio_path) {
                return false;
            }
            try {
                return is_file(KriukartaPaths::absolutePrivate($s->audio_path));
            } catch (\Throwable) {
                return false;
            }
        });
        $timelineExists = is_file(KriukartaPaths::workDir($revision->team_id, $revision->project_id, $revision->id).'/timeline.json');
        DB::transaction(function () use ($revision) {
            $revision->forceFill([
                'status' => 'queued', 'progress' => max(2, min($revision->progress ?? 2, 70)),
                'error_code' => null, 'error_message' => null, 'finished_at' => null,
                'stage_message' => 'Melanjutkan pekerjaan',
            ])->save();
            KriukartaAudit::event($revision->id, 'resume', $revision->progress, ['message' => 'Dilanjutkan oleh pengguna']);
        });
        if ($shots === 0) {
            PlanRevisionJob::dispatch($revision->id)->onConnection('kk-heavy')->onQueue('kk-heavy')->afterCommit();
        } elseif ($allAudio && $timelineExists) {
            RenderRevisionJob::dispatch($revision->id)->onConnection('kk-heavy')->onQueue('kk-heavy')->afterCommit();
        } elseif ($allAudio) {
            SynthesizeRevisionJob::dispatch($revision->id)->onConnection('kk-control')->onQueue('kk-tts')->afterCommit();
        } else {
            SynthesizeRevisionJob::dispatch($revision->id)->onConnection('kk-control')->onQueue('kk-tts')->afterCommit();
        }

        return $revision->fresh();
    }
}
