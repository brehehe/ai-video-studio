<?php

namespace App\Console\Commands;

use App\Models\KkArtifact;
use App\Models\KkRevision;
use App\Services\Kriukarta\KriukartaPaths;
use Illuminate\Console\Command;

class KriukartaVerifyCommand extends Command
{
    protected $signature = 'kriukarta:verify {revision : UUID revisi}';
    protected $description = 'Verifikasi artefak, checksum, dan laporan QC revisi';

    public function handle(): int
    {
        $revision = KkRevision::query()->find($this->argument('revision'));
        if (! $revision) {
            $this->error('Revisi tidak ditemukan.');

            return self::FAILURE;
        }
        $ok = $revision->status === 'ready';
        $this->line('Revisi: '.$revision->title.' • status='.$revision->status);
        foreach (KkArtifact::query()->where('revision_id', $revision->id)->orderBy('kind')->get() as $art) {
            $path = KriukartaPaths::absolutePrivate($art->private_path);
            $exists = is_file($path);
            $checksumOk = $exists && hash_file('sha256', $path) === $art->checksum;
            $pass = $exists && $checksumOk;
            $ok = $ok && $pass;
            $this->line(sprintf('[%s] %-12s %s (%d bytes)', $pass ? 'OK' : 'GAGAL', $art->kind, $art->private_path, $art->bytes));
        }
        $qcArt = KkArtifact::query()->where('revision_id', $revision->id)->where('kind', 'qc')->first();
        if ($qcArt && is_file(KriukartaPaths::absolutePrivate($qcArt->private_path))) {
            $qc = json_decode((string) file_get_contents(KriukartaPaths::absolutePrivate($qcArt->private_path)), true);
            $this->line('QC: '.((($qc['ok'] ?? false)) ? 'LOLOS' : 'GAGAL').' • frames='.($qc['frames'] ?? '?').' • durasi='.($qc['duration_sec'] ?? '?').' dtk');
            $ok = $ok && (bool) ($qc['ok'] ?? false);
        } else {
            $ok = false;
            $this->warn('qc.json belum tersedia.');
        }
        $this->info($ok ? 'Verifikasi LOLOS.' : 'Verifikasi GAGAL.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
