<?php

namespace App\Console\Commands;

use App\Services\StudioV7;
use Illuminate\Console\Command;

final class StudioV7Command extends Command
{
    protected $signature = 'studio:v7 {action : demo|submit|status|work} {target? : File JSON atau UUID} {--profile=preview} {--wav=} {--once}';
    protected $description = 'Render 3D CPU tanpa mengubah proyek V6';

    public function handle(StudioV7 $studio): int
    {
        $action = $this->argument('action');
        $target = (string) $this->argument('target');
        if ($action === 'work') {
            if (!extension_loaded('pcntl')) {
                $this->error('PHP CLI memerlukan pcntl untuk batas waktu worker.');
                return self::FAILURE;
            }
            // Same backend as the producer, a longer lease for this worker only.
            $options = $studio->connection();
            $options['retry_after'] = 7500;
            if ($options['driver'] === 'redis') {
                $options['block_for'] = 5;
            }
            config(['queue.connections.studio_v7_worker' => $options]);
            return $this->call('queue:work', [
                'connection'=>'studio_v7_worker', '--queue'=>StudioV7::QUEUE,
                '--tries'=>1, '--sleep'=>3, '--timeout'=>7200,
                '--memory'=>256, '--once'=>(bool) $this->option('once'),
            ]);
        }
        if ($action === 'status') {
            $state = $studio->status($target);
            $this->line(json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            if ($state['status'] === 'completed') {
                $this->line($studio->directory($target).'/result/video.mp4');
            }
            return $state['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
        }
        if ($action === 'demo' || $action === 'submit') {
            $file = $action === 'demo' ? $studio->tool('contoh/nia.json') : $target;
            $wav = $action === 'demo' ? $studio->tool('contoh/nia.wav') : $this->option('wav');
            if (!is_file($file) || filesize($file) > 65536) {
                $this->error('JSON tidak ada atau terlalu besar.');
                return self::FAILURE;
            }
            $id = $studio->submit(file_get_contents($file), (string) $this->option('profile'), $wav);
            $this->info($id);
            return self::SUCCESS;
        }
        $this->error('Gunakan demo, submit, status, atau work.');
        return self::FAILURE;
    }
}
