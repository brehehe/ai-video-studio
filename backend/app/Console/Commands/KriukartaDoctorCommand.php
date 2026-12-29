<?php

namespace App\Console\Commands;

use App\Services\Kriukarta\DoctorService;
use Illuminate\Console\Command;

class KriukartaDoctorCommand extends Command
{
    protected $signature = 'kriukarta:doctor';
    protected $description = 'Periksa kesehatan PostgreSQL, Redis, FFmpeg, Node, Qwen, katalog, storage, worker, dan suara';

    public function handle(DoctorService $doctor): int
    {
        $report = $doctor->report();
        $rows = [];
        foreach ($report['checks'] as $check) {
            $rows[] = [$check['ok'] ? 'OK' : ($check['required'] ? 'GAGAL' : 'PERINGATAN'), $check['label'], $check['detail']];
        }
        $this->table(['Status', 'Komponen', 'Detail'], $rows);
        $this->line('Antrean: '.json_encode($report['queues'] ?? []));
        $this->line('Failed jobs: '.$report['failed_jobs'].' • Proyek tertahan: '.count($report['stuck']));
        $this->info('Status keseluruhan: '.($report['ok'] ? 'LOLOS' : 'PERLU TINDAKAN'));

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
