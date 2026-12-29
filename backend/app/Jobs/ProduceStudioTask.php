<?php

namespace App\Jobs;

use App\Models\StudioTask;
use App\Models\User;
use App\Services\Animation\HeavySlot;
use App\Services\Nonu\NonuProjectManager;
use App\Services\Nonu\NonuStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\Process\Process;

class ProduceStudioTask implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1700;

    public bool $failOnTimeout = true;

    public int $tries = 160;

    public int $maxExceptions = 2;

    public int $backoff = 15;

    public function __construct(public string $taskId) {}

    public function handle(NonuProjectManager $manager): void
    {
        $task = StudioTask::find($this->taskId);
        if (! $task || in_array($task->status, ['ready', 'failed'], true)) {
            return;
        }
        $key = 'creative:'.$task->id;
        if (! HeavySlot::tryAcquire($key)) {
            $this->release(10);

            return;
        }
        try {
            $user = User::findOrFail($task->user_id);
            $data = $task->input;
            $task->update(['status' => 'processing', 'message' => 'Proses AI lokal berjalan…']);
            $rel = $task->path ?: 'nonu/assets/'.$task->user_id.'/'.$task->id.'.png';
            $path = NonuStorage::abs($rel);
            NonuStorage::ensureDir(dirname($path));
            if (! empty($data['reference_id'])) {
                $source = StudioTask::imageFor($user, $data['reference_id']);
                $data['context'] = $source->result['vision']['description'] ?? $source->input['prompt'];
                if ($task->kind !== 'storyboard') {
                    $data['reference'] = NonuStorage::abs($source->path);
                }
            }
            $process = new Process([config('animation.python'), config('animation.tools_dir').'/creative.py', $path]);
            $process->setInput(json_encode($data, JSON_THROW_ON_ERROR));
            $process->setTimeout(1650);
            $process->start();
            $last = time();
            while ($process->isRunning()) {
                $process->checkTimeout();
                if (time() - $last >= 30) {
                    HeavySlot::refresh($key);
                    $last = time();
                }
                usleep(300000);
            }
            if (! $process->isSuccessful()) {
                throw new \RuntimeException('Proses AI lokal gagal. '.mb_substr($process->getErrorOutput(), -420));
            }
            $result = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            if ($task->kind === 'storyboard') {
                $rel = null;
                if ($data['automatic'] ?? false) {
                    $project = $manager->createProject($user, [
                        ...$data, 'narrative_raw' => $data['prompt'], 'scenes' => $result['scenes'],
                        'characters' => $data['characters'] ?: array_map(fn (string $name): array => ['name' => $name], $result['names']),
                        'global_asset_id' => $data['reference_id'] ?? null,
                    ], [], [], 'director-'.$task->id);
                    $result['project_id'] = $project->id;
                }
            } elseif (! is_file($path) || ! getimagesize($path)) {
                throw new \RuntimeException('Berkas gambar tidak valid.');
            }
            $task->update(['status' => 'ready', 'message' => $result['warning'] ?? null, 'result' => $result, 'path' => $rel]);
        } finally {
            HeavySlot::release($key);
        }
    }

    public function failed(?\Throwable $error): void
    {
        StudioTask::whereKey($this->taskId)->where('status', '!=', 'ready')->update(['status' => 'failed',
            'message' => 'AI lokal gagal menyelesaikan tugas. Coba deskripsi lebih ringkas atau ulangi dari pustaka.']);
    }
}
