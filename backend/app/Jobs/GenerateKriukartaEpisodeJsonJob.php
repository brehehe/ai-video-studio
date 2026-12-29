<?php

namespace App\Jobs;

use App\Models\KriukartaEpisode;
use App\Models\User;
use App\Services\Nonu\KriukartaEpisodeEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateKriukartaEpisodeJsonJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 560;

    public bool $failOnTimeout = true;

    public int $tries = 1;

    /** @param array<string,mixed> $input */
    public function __construct(public string $episodeId, public int $userId, public array $input) {}

    public function handle(KriukartaEpisodeEngine $engine): void
    {
        $episode = KriukartaEpisode::query()->find($this->episodeId);
        $user = User::query()->find($this->userId);
        if (! $episode || ! $user) {
            return;
        }
        try {
            $engine->generateFromConcept($user, $episode, $this->input);
        } catch (\Throwable $e) {
            $episode->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 240)]);
        }
    }

    public function failed(?\Throwable $error): void
    {
        $episode = KriukartaEpisode::query()->find($this->episodeId);
        if ($episode && $episode->status === 'generating') {
            $episode->update(['status' => 'failed', 'error' => mb_substr((string) $error?->getMessage(), 0, 240)]);
        }
    }
}
