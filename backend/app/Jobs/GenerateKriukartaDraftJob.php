<?php

namespace App\Jobs;

use App\Models\KriukartaDraft;
use App\Services\Nonu\KriukartaDrafts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateKriukartaDraftJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 560;

    public bool $failOnTimeout = true;

    public int $tries = 1;

    public function __construct(public string $draftId) {}

    public function handle(KriukartaDrafts $drafts): void
    {
        $draft = KriukartaDraft::query()->find($this->draftId);
        if (! $draft) {
            return;
        }
        try {
            $drafts->generate($draft);
        } catch (\Throwable $e) {
            $draft->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 240)]);
        }
    }

    public function failed(?\Throwable $error): void
    {
        $draft = KriukartaDraft::query()->find($this->draftId);
        if ($draft && $draft->status === 'generating') {
            $draft->update(['status' => 'failed', 'error' => mb_substr((string) $error?->getMessage(), 0, 240)]);
        }
    }
}
