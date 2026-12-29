<?php

namespace App\Jobs;

use App\Models\AnimationJob;
use App\Services\Animation\AnimationPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunAnimationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 7200;

    public bool $failOnTimeout = true;

    public function __construct(public string $jobId)
    {
    }

    public function handle(AnimationPipeline $pipeline): void
    {
        $pipeline->handle($this->jobId);
    }

    public function failed(\Throwable $e): void
    {
        $job = AnimationJob::query()->find($this->jobId);
        if ($job && ! in_array($job->status, ['ready', 'failed', 'cancelled', 'needs_asset', 'needs_review'], true)) {
            $job->update([
                'status' => 'failed', 'message' => 'Gagal: ' . mb_substr($e->getMessage(), 0, 300),
                'error' => mb_substr($e->getMessage(), 0, 480), 'finished_at' => now(),
            ]);
            $job->project?->update(['status' => 'failed', 'message' => 'Gagal: ' . mb_substr($e->getMessage(), 0, 300)]);
        }
    }
}
