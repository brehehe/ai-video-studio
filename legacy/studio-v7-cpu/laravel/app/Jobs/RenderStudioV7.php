<?php

namespace App\Jobs;

use App\Services\StudioV7;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class RenderStudioV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 1;
    public int $timeout = 7200;
    public bool $failOnTimeout = true;

    public function __construct(public string $renderId, public string $profile) {}

    public function handle(StudioV7 $studio): void
    {
        $studio->run($this->renderId, $this->profile);
    }

    public function failed(?Throwable $error): void
    {
        app(StudioV7::class)->markFailed($this->renderId);
    }
}
