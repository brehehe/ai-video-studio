<?php

namespace App\Services\Animation;

use Symfony\Component\Process\Process;

class PythonBridge
{
    public static function cmd(array $args): array
    {
        return array_merge([
            (string) config('animation.python', '/opt/studio-v6/voice-env/bin/python'),
            '-B',
            AnimationStorage::toolsDir() . '/run.py',
        ], $args);
    }

    /** Jalankan perintah python sinkron; kembalikan objek JSON terakhir dari stdout. */
    public static function runSync(array $args, int $timeout = 60): array
    {
        $p = new Process(self::cmd($args));
        $p->setTimeout($timeout);
        $p->run();
        $out = trim($p->getOutput());
        $last = null;
        foreach (preg_split('/\r?\n/', $out) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] !== '{') {
                continue;
            }
            $j = json_decode($line, true);
            if (is_array($j)) {
                $last = $j;
            }
        }
        if ($last === null) {
            return ['status' => 'failed', 'error' => 'keluaran python tidak terbaca: ' . mb_substr($err = $p->getErrorOutput() ?: $out, 0, 300)];
        }

        return $last;
    }
}
