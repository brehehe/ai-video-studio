<?php

namespace App\Console\Commands;

use App\Models\KkKey;
use App\Services\Kriukarta\ElevenLabsException;
use App\Services\Kriukarta\KeyManager;
use Illuminate\Console\Command;

class KriukartaSyncKeysCommand extends Command
{
    protected $signature = 'kriukarta:sync-keys {--read-only : Hanya panggilan GET baca-saja tanpa sintesis}';
    protected $description = 'Sinkronkan metadata key/pool ElevenLabs secara baca-saja (tanpa kredit)';

    public function handle(KeyManager $keys): int
    {
        if (! $this->option('read-only')) {
            $this->warn('Hanya mode --read-only yang didukung; menjalankan baca-saja.');
        }
        $rows = [];
        $ok = true;
        foreach (KkKey::query()->whereNull('deleted_at')->orderBy('team_id')->orderBy('priority')->get() as $key) {
            try {
                $fresh = $keys->syncKey($key);
                $rows[] = [$key->label, '••••'.$key->masked_suffix, $fresh->status, $fresh->pool?->provider_workspace_id ?? '-', $fresh->problem ?? '-'];
            } catch (ElevenLabsException $e) {
                $ok = false;
                $rows[] = [$key->label, '••••'.$key->masked_suffix, 'GAGAL', '-', $e->errorCode];
            }
        }
        $this->table(['Label', 'Suffix', 'Status', 'Workspace', 'Masalah'], $rows);
        $this->info('Selesai. Tidak ada sintesis berbayar yang dilakukan.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
