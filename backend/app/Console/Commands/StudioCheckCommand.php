<?php

namespace App\Console\Commands;

use App\Services\Animation\AnimationStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Process\Process;

class StudioCheckCommand extends Command
{
    protected $signature = 'studio:check';

    protected $description = 'Periksa kesiapan Studio lokal tanpa inferensi, render atau penulisan proyek';

    public function handle(): int
    {
        $dir = AnimationStorage::toolsDir();
        $p = new Process([config('animation.python'), '-B', $dir.'/health.py'], $dir);
        $p->setInput(json_encode([
            'storage' => config('filesystems.disks.'.AnimationStorage::disk().'.root'),
            'memory' => config('animation.min_memory_mib'),
            'disk' => config('animation.min_free_mib') + 36 * config('animation.default_duration'),
            'llm' => config('animation.llm'), 'blender' => config('animation.blender'),
            'ffmpeg' => config('animation.ffmpeg'), 'ffprobe' => config('animation.ffprobe'),
        ], JSON_THROW_ON_ERROR));
        $p->setTimeout(50);
        $p->run();
        $report = json_decode($p->getOutput(), true);
        if (! is_array($report)) {
            $this->error('Pemeriksaan Python tidak menghasilkan laporan.');

            return self::FAILURE;
        }
        $report['laravel'] = app()->version();
        $report['local_director'] = config('animation.local_director');
        $report['retry_after'] = config('queue.connections.redis.retry_after');
        $report['queued'] = Queue::connection('redis')->size(config('animation.queue'));
        $report['ok'] = $report['ok'] && $report['local_director'] && $report['retry_after'] > config('animation.job_timeout');
        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
