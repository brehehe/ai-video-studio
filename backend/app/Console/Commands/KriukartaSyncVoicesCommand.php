<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Kriukarta\KeyManager;
use Illuminate\Console\Command;

class KriukartaSyncVoicesCommand extends Command
{
    protected $signature = 'kriukarta:sync-voices {--read-only : Hanya panggilan GET baca-saja}';
    protected $description = 'Sinkronkan katalog suara akun ElevenLabs (baca-saja, tanpa kredit)';

    public function handle(KeyManager $keys): int
    {
        if (! $this->option('read-only')) {
            $this->warn('Hanya mode --read-only yang didukung; menjalankan baca-saja.');
        }
        $all = [];
        foreach (Team::query()->orderBy('created_at')->get() as $team) {
            foreach ($keys->syncTeamVoices($team->id) as $row) {
                $all[] = [$team->name, $row['key_id'] ?? '-', $row['voices'] ?? 0, $row['error'] ?? 'OK'];
            }
        }
        $this->table(['Tim', 'Key', 'Suara', 'Status'], $all);
        $this->info('Selesai. Tidak ada kredit yang digunakan.');

        return self::SUCCESS;
    }
}
