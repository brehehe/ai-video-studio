<?php

namespace App\Jobs;

use App\Models\VideoProject;
use App\Services\Nonu\NonuPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RunNonuProjectJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 7200;

    public bool $failOnTimeout = true;

    public function __construct(public string $projectId)
    {
    }

    public function handle(NonuPipeline $pipeline): void
    {
        $pipeline->handle($this->projectId);
    }

    public function failed(\Throwable $e): void
    {
        $p = VideoProject::query()->find($this->projectId);
        if ($p && in_array($p->status, ['processing', 'rendering_kaggle'], true)) {
            $p->update(['status' => 'failed', 'stage' => 'failed', 'message' => 'Gagal: ' . mb_substr($e->getMessage(), 0, 280)]);
        }
    }
}
