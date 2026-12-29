<?php

namespace App\Console\Commands;

use App\Services\Nonu\KriukartaStudio;
use Illuminate\Console\Command;

class KriukartaSetupCommand extends Command
{
    protected $signature = 'kriukarta:setup';

    protected $description = 'Pasang 15 tokoh, suara, dan latar 2D Kriukarta ke NONU Studio';

    public function handle(KriukartaStudio $studio): int
    {
        try {
            $result = $studio->install();
            foreach ($studio->catalog() as $row) {
                $this->line(sprintf('%s · %s · %s', $row['code'], $row['name'], $row['voice']['type'] === 'sfx' ? 'SFX' : ($row['voice']['voice_name'] ?? 'TTS')));
            }
            $this->info(sprintf('Kriukarta siap: %d tokoh, %d latar 2D.', $result['characters'], $result['backgrounds']));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
