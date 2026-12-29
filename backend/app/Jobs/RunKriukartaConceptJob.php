<?php

namespace App\Jobs;

use App\Models\KriukartaEpisode;
use App\Models\User;
use App\Models\VideoProject;
use App\Services\Nonu\KriukartaConcept;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunKriukartaConceptJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public int $tries = 1;

    /**
     * @param  array<string,mixed>  $input
     */
    public function __construct(public string $projectId, public int $userId, public array $input) {}

    public function handle(KriukartaConcept $concept): void
    {
        $project = VideoProject::query()->find($this->projectId);
        $user = User::query()->find($this->userId);
        if (! $project || ! $user) {
            return;
        }
        $project->update(['message' => 'Menulis naskah & merangkai adegan dengan AI…']);
        try {
            $concept->materialize($user, $this->input, $project->id);
        } catch (\Throwable $e) {
            $fresh = $project->fresh();
            if ($fresh && $fresh->status === 'processing' && $fresh->stage === 'storyboard') {
                $fresh->update([
                    'status' => 'failed', 'stage' => 'failed',
                    'message' => 'Gagal menyiapkan episode: '.mb_substr($e->getMessage(), 0, 240),
                ]);
            }
            if (! empty($this->input['kriukarta_episode_id'])) {
                KriukartaEpisode::query()->whereKey($this->input['kriukarta_episode_id'])->update([
                    'status' => 'failed', 'error' => 'Gagal menyiapkan episode: '.mb_substr($e->getMessage(), 0, 200),
                ]);
            }
            throw $e;
        }
    }

    public function failed(?\Throwable $error): void
    {
        $project = VideoProject::query()->find($this->projectId);
        if ($project && $project->status === 'processing' && $project->stage === 'storyboard') {
            $project->update([
                'status' => 'failed', 'stage' => 'failed',
                'message' => 'Gagal menyiapkan episode: '.mb_substr((string) $error?->getMessage(), 0, 240),
            ]);
        }
        if (! empty($this->input['kriukarta_episode_id'])) {
            KriukartaEpisode::query()->whereKey($this->input['kriukarta_episode_id'])->update([
                'status' => 'failed', 'error' => 'Gagal menyiapkan episode: '.mb_substr((string) $error?->getMessage(), 0, 200),
            ]);
        }
    }
}
