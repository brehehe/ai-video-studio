<?php

namespace App\Services\Kriukarta;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * TTS lokal untuk mode uji tanpa kredit (Piper Indonesia models omar/nina, fallback espeak-ng id).
 * Tidak dipakai sebagai jalur produksi ElevenLabs; hanya aktif bila fallback lokal diizinkan.
 */
class LocalTts
{
    public function synthesize(string $text, string $voiceId, string $outWav): array
    {
        $text = trim($text);
        if ($text === '') {
            throw new RuntimeException('LOCAL_TTS_EMPTY');
        }
        $voiceId = str_starts_with($voiceId, 'local:') ? $voiceId : 'local:omar';
        $modelName = $voiceId === 'local:nina' ? 'nina' : 'omar';
        $model = rtrim((string) config('kriukarta.tts.local_models'), '/').'/'.$modelName.'.onnx';
        $tmp = $outWav.'.raw.wav';
        @unlink($tmp);
        $ok = false;
        $piper = (string) config('kriukarta.tts.local_piper');
        if (is_file($model) && is_executable($piper)) {
            $process = new Process([$piper, '--model', $model, '--output_file', $tmp, '--sentence-silence', '0.15'], null, [
                'PATH' => '/usr/local/bin:/usr/bin:/bin',
                'HOME' => sys_get_temp_dir(),
            ]);
            $process->setInput($text);
            $process->setTimeout(120);
            try {
                $process->run();
                $ok = $process->isSuccessful() && is_file($tmp) && filesize($tmp) > 1000;
            } catch (\Throwable) {
                $ok = false;
            }
        }
        if (! $ok) {
            @unlink($tmp);
            $espeak = trim((string) shell_exec('command -v espeak-ng'));
            if ($espeak !== '') {
                $process = new Process([$espeak, '-v', 'id', '-s', '155', '-w', $tmp, $text], null, ['PATH' => '/usr/local/bin:/usr/bin:/bin']);
                $process->setTimeout(60);
                $process->run();
                $ok = $process->isSuccessful() && is_file($tmp) && filesize($tmp) > 500;
            }
        }
        if (! $ok) {
            @unlink($tmp);
            throw new RuntimeException('LOCAL_TTS_FAILED');
        }
        $dir = dirname($outWav);
        KriukartaPaths::ensureDir($dir);
        AudioTools::toWav48k($tmp, $outWav);
        @unlink($tmp);
        $duration = AudioTools::duration($outWav);
        $samples = AudioTools::samples48k($outWav);

        return [
            'path' => $outWav,
            'duration_sec' => $duration,
            'samples' => $samples,
            'sample_rate' => (int) config('kriukarta.sample_rate', 48000),
            'voice_id' => $voiceId,
            'engine' => $modelName === 'nina' ? 'piper-nina' : 'piper-omar',
            'alignment' => self::estimatedAlignment($text, $duration),
            'alignment_quality' => 'estimated',
        ];
    }

    public static function estimatedAlignment(string $displayText, float $duration): array
    {
        $chars = preg_split('//u', $displayText, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $weights = [];
        $total = 0.0;
        foreach ($chars as $ch) {
            $w = match (true) {
                $ch === ' ' => 0.45,
                (bool) preg_match('/[.,!?;:…]/u', $ch) => 1.8,
                (bool) preg_match('/[\p{L}\p{N}]/u', $ch) => 1.0,
                default => 0.4,
            };
            $weights[] = $w;
            $total += $w;
        }
        $cursor = 0.0;
        $starts = [];
        $ends = [];
        foreach ($weights as $w) {
            $starts[] = round($cursor / max($total, 0.001) * $duration, 4);
            $cursor += $w;
            $ends[] = round(min($duration, $cursor / max($total, 0.001) * $duration), 4);
        }

        return [
            'characters' => $chars,
            'character_start_times_seconds' => $starts,
            'character_end_times_seconds' => $ends,
        ];
    }
}
