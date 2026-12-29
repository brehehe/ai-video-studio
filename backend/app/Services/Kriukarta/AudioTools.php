<?php

namespace App\Services\Kriukarta;

use RuntimeException;
use Symfony\Component\Process\Process;

class AudioTools
{
    public static function toWav48k(string $input, string $output): void
    {
        $dir = dirname($output);
        KriukartaPaths::ensureDir($dir);
        $process = new Process([
            (string) config('kriukarta.ffmpeg'), '-hide_banner', '-loglevel', 'error', '-y',
            '-i', $input, '-vn', '-ar', (string) config('kriukarta.sample_rate', 48000), '-ac', '1', '-c:a', 'pcm_s16le', $output,
        ]);
        $process->setTimeout(120);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($output) || filesize($output) < 44) {
            throw new RuntimeException('AUDIO_CONVERT_FAILED');
        }
    }

    public static function probe(string $path): array
    {
        $process = new Process([
            (string) config('kriukarta.ffprobe'), '-v', 'error', '-show_entries',
            'format=duration,size,bit_rate:stream=codec_name,codec_type,width,height,r_frame_rate,sample_rate,channels,nb_frames,duration',
            '-of', 'json', $path,
        ]);
        $process->setTimeout(30);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('FFPROBE_FAILED');
        }
        $data = json_decode($process->getOutput(), true);
        if (! is_array($data)) {
            throw new RuntimeException('FFPROBE_DATA');
        }

        return $data;
    }

    public static function duration(string $path): float
    {
        $data = self::probe($path);
        $duration = (float) ($data['format']['duration'] ?? 0);
        if ($duration <= 0) {
            foreach (($data['streams'] ?? []) as $stream) {
                if (isset($stream['duration'])) {
                    return (float) $stream['duration'];
                }
            }
        }

        return $duration;
    }

    public static function samples48k(string $wavPath): int
    {
        $bytes = filesize($wavPath);
        if ($bytes === false || $bytes <= 44) {
            return 0;
        }

        return (int) floor(($bytes - 44) / 2);
    }
}
