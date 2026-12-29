<?php

namespace App\Console\Commands;

use App\Models\Team;
use App\Services\Kriukarta\CastingService;
use App\Support\KriukartaContext;
use Illuminate\Console\Command;

class KriukartaCheckCastingCommand extends Command
{
    protected $signature = 'kriukarta:check-casting';
    protected $description = 'Periksa kelengkapan penguncian suara (casting) peran Kriukarta';

    public function handle(CastingService $casting): int
    {
        $teamId = Team::query()->orderBy('created_at')->value('id');
        if (! $teamId) {
            $this->error('Belum ada tim.');

            return self::FAILURE;
        }
        $summary = $casting->checkCasting((string) $teamId);
        $this->line('Versi casting: '.$summary['cast_version'].' • suara tersinkron: '.$summary['voices']);
        $this->line('Peran terkunci: '.($summary['locked'] ? implode(', ', $summary['locked']) : '-'));
        $this->line('Wajib belum terkunci: '.($summary['required_missing'] ? implode(', ', $summary['required_missing']) : '-'));
        $this->info($summary['ok'] ? 'Casting narator siap untuk produksi.' : 'Narator belum dikunci; produksi ElevenLabs akan menunggu penguncian suara.');

        return $summary['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
