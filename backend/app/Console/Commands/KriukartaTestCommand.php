<?php

namespace App\Console\Commands;

use App\Services\Kriukarta\FixtureRenderService;
use Illuminate\Console\Command;

class KriukartaTestCommand extends Command
{
    protected $signature = 'kriukarta:test {--fixture : Jalankan fixture lokal Jasa Antre tanpa Qwen/ElevenLabs}';
    protected $description = 'Uji render lokal memakai fixture Jasa Antre (tanpa kredit & tanpa akun)';

    public function handle(FixtureRenderService $fixture): int
    {
        if (! $this->option('fixture')) {
            $this->warn('Gunakan --fixture untuk pengujian lokal tanpa kredit. Untuk episode baru gunakan UI/endpoint dan konfigurasi produksi.');
            return self::FAILURE;
        }
        $this->info('Merender fixture Jasa Antre (40 dtk, 960 frame) dari aset lokal...');
        try {
            $result = $fixture->renderJasaAntre(function (int $pct, string $stage) {
                if ($pct % 10 === 0) {
                    $this->line("  progress {$pct}% ({$stage})");
                }
            });
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->table(['Ukuran', 'Nilai'], [
            ['Output', $result['output_dir']],
            ['Durasi', $result['duration_sec'].' dtk / '.$result['frames'].' frame'],
            ['Waktu total', $result['elapsed_ms'].' ms'],
            ['Waktu renderer', ($result['renderer_ms'] ?? '-').' ms'],
            ['Loudness', ($result['audio']['output_i'] ?? '-').' LUFS'],
            ['File', implode(', ', array_slice($result['files'] ?? [], 0, 12))],
        ]);
        $this->info('Fixture Jasa Antre selesai dan lolos QC.');

        return self::SUCCESS;
    }
}
