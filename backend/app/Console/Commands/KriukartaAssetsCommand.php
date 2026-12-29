<?php

namespace App\Console\Commands;

use App\Services\Kriukarta\AssetCatalog;
use Illuminate\Console\Command;

class KriukartaAssetsCommand extends Command
{
    protected $signature = 'kriukarta:assets {--check : Periksa keutuhan katalog aset} {--import : Impor/segarkan indeks katalog}';
    protected $description = 'Periksa atau impor katalog aset KRIUKARTA (6.979 file)';

    public function handle(AssetCatalog $catalog): int
    {
        if ($this->option('import')) {
            $this->info('Mengimpor manifest & aset KRIUKARTA...');
            $start = microtime(true);
            try {
                $result = $catalog->import();
            } catch (\Throwable $e) {
                $this->error('Impor gagal: '.$e->getMessage());
                return self::FAILURE;
            }
            $this->info(sprintf('Katalog %s siap: %d aset, %d karakter (%.2f dtk).', $result['version'], $result['assets'], $result['characters'], microtime(true) - $start));
        }
        if ($this->option('check')) {
            $start = microtime(true);
            $check = $catalog->check();
            foreach ($check['checks'] as $name => $row) {
                $status = $row['ok'] ? 'OK' : 'GAGAL';
                $this->line(sprintf('[%s] %-20s expected=%s actual=%s', $status, $name, (string) $row['expected'], (string) $row['actual']));
            }
            if ($check['errors']) {
                $this->warn('Contoh masalah: '.implode(', ', array_slice($check['errors'], 0, 5)));
            }
            $this->info(sprintf('Pemeriksaan katalog %s dalam %.2f dtk.', $check['ok'] ? 'LOLOS' : 'GAGAL', microtime(true) - $start));
            return $check['ok'] ? self::SUCCESS : self::FAILURE;
        }
        if (! $this->option('import')) {
            $summary = $catalog->summary();
            $this->line(json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $check = $catalog->check();
            $this->info('Status: '.($check['ok'] ? 'LOLOS' : 'GAGAL').' (gunakan --check untuk detail, --import untuk impor)');
            return $check['ok'] ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
