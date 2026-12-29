<?php

namespace App\Services\Animation;

use App\Models\AnimationJob;
use App\Models\AnimationKaggleRun;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Klien Kaggle (API v1) untuk mengalihkan render ke notebook saat KAGGLE_ENABLED=true.
 * Semua kegagalan/limit → dicatat, otomatis kembali ke render lokal (tanpa merusak hasil valid).
 * Kuota mingguan dilacak KaggleQuota sehingga pemakaian berikutnya otomatis menghindari limit
 * dan otomatis memakai Kaggle lagi setelah kuota pulih.
 */
class KaggleService
{
    public function __construct(private KaggleQuota $quota)
    {
    }

    public function quota(): KaggleQuota
    {
        return $this->quota;
    }

    public function canRun(): bool
    {
        return $this->quota->eligibility()['eligible'];
    }

    private function cfg(): array
    {
        return (array) config('animation.kaggle', []);
    }

    private function http()
    {
        $c = $this->cfg();

        return Http::withBasicAuth((string) $c['username'], (string) $c['key'])
            ->baseUrl(rtrim((string) ($c['api_base'] ?? 'https://www.kaggle.com/api/v1'), '/'))
            ->timeout(90)
            ->acceptJson();
    }

    public function isLimitResponse(int $status, string $body): bool
    {
        return in_array($status, [403, 429], true)
            || (bool) preg_match('/quota|limit|exceed|maximum|too many|batas/i', $body);
    }

    private function nextWeek(): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::now('UTC')->startOfWeek(\Carbon\CarbonImmutable::MONDAY)->addWeek();
    }

    /** Zip berkas masukan (plan.json, voice.json, dialogue) untuk dijalankan di notebook Kaggle. */
    private function zipInput(string $workDir): string
    {
        $zipPath = $workDir . '/kaggle_input.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('gagal membuat zip masukan Kaggle');
        }
        foreach (['plan.json', 'voice.json', 'teks.srt'] as $name) {
            if (is_file($workDir . '/' . $name)) {
                $zip->addFile($workDir . '/' . $name, $name);
            }
        }
        foreach (glob($workDir . '/dialogue/*.wav') ?: [] as $wav) {
            $zip->addFile($wav, 'dialogue/' . basename($wav));
        }
        $zip->close();

        return $zipPath;
    }

    /**
     * Coba render frame di Kaggle. Mengembalikan ['frames'=>int] jika sukses,
     * null jika harus fallback lokal (tidak tersedia / gagal non-limit).
     * @throws KaggleLimitException saat kuota/limit terdeteksi (kuota ditandai, pemanggil fallback lokal)
     */
    public function offloadRender(AnimationJob $job, string $workDir, int $expectedFrames, callable $event): ?array
    {
        $state = $this->quota->state();
        if (! $state['available']) {
            $event('info', 'Kaggle dilewati: ' . $state['reason']);

            return null;
        }
        $c = $this->cfg();
        $owner = (string) $c['username'];
        $dataset = (string) $c['dataset'];
        $kernel = (string) $c['notebook'];
        $poll = max(1, (int) ($c['poll_seconds'] ?? 15));
        $maxWait = max(30, (int) ($c['max_wait_seconds'] ?? 3600));
        $run = AnimationKaggleRun::query()->create([
            'project_id' => $job->project_id, 'job_id' => $job->id, 'status' => 'uploading', 'kernel' => $kernel,
            'started_at' => now(), 'meta' => ['expected_frames' => $expectedFrames],
        ]);
        $startedAt = time();
        $usedRecorded = false;
        try {
            $event('progress', 'Kaggle: mengunggah berkas masukan...');
            $zipPath = $this->zipInput($workDir);
            $resp = $this->http()->attach('file', fopen($zipPath, 'r'), 'kaggle_input.zip')
                ->post('/datasets/create/zip/' . $owner . '/' . $dataset);
            if ($this->isLimitResponse($resp->status(), $resp->body())) {
                throw new KaggleLimitException('Kaggle dataset API: HTTP ' . $resp->status() . ' ' . mb_substr($resp->body(), 0, 160));
            }
            if (! $resp->successful()) {
                throw new \RuntimeException('unggah dataset gagal HTTP ' . $resp->status());
            }
            $run->update(['status' => 'running']);

            $notebook = json_encode(self::notebook($dataset, $owner), JSON_UNESCAPED_SLASHES);
            $push = $this->http()->post('/kernels/push', [
                'slug' => $kernel,
                'newTitle' => 'V61 Render ' . $job->id,
                'text' => $notebook,
                'language' => 'python',
                'kernelType' => 'script',
                'isPrivate' => true,
                'enableGpu' => false,
                'enableInternet' => false,
                'datasetDataSources' => [$owner . '/' . $dataset],
            ]);
            if ($this->isLimitResponse($push->status(), $push->body())) {
                throw new KaggleLimitException('Kaggle kernels API: HTTP ' . $push->status() . ' ' . mb_substr($push->body(), 0, 160));
            }
            if (! $push->successful()) {
                throw new \RuntimeException('push kernel gagal HTTP ' . $push->status());
            }
            $event('progress', 'Kaggle: notebook dijalankan...');
            $deadline = time() + $maxWait;
            $status = '';
            while (time() < $deadline) {
                $st = $this->http()->get('/kernels/status/' . $owner . '/' . $kernel);
                if ($this->isLimitResponse($st->status(), $st->body())) {
                    throw new KaggleLimitException('Kaggle status API: HTTP ' . $st->status() . ' ' . mb_substr($st->body(), 0, 160));
                }
                $status = strtolower((string) ($st->json('status') ?? ''));
                if (in_array($status, ['complete', 'completed'], true)) {
                    break;
                }
                if (in_array($status, ['error', 'failed', 'cancelacknowledged', 'cancelled'], true)) {
                    throw new \RuntimeException('kernel Kaggle berstatus ' . $status);
                }
                $event('progress', 'Kaggle menjalankan render...' . ($status !== '' ? ' (' . $status . ')' : ''));
                sleep($poll);
            }
            if (! in_array($status, ['complete', 'completed'], true)) {
                throw new \RuntimeException('waktu tunggu Kaggle habis');
            }
            $event('progress', 'Kaggle: mengunduh hasil render...');
            $out = $this->http()->get('/kernels/output/' . $owner . '/' . $kernel);
            if ($this->isLimitResponse($out->status(), $out->body())) {
                throw new KaggleLimitException('Kaggle output API: HTTP ' . $out->status());
            }
            if (! $out->successful()) {
                throw new \RuntimeException('unduh output gagal HTTP ' . $out->status());
            }
            $zipOut = $workDir . '/kaggle_output.zip';
            File::put($zipOut, $out->body());
            $frames = $this->extractFrames($zipOut, $workDir . '/frames');
            if ($frames < $expectedFrames) {
                throw new \RuntimeException('output Kaggle tidak lengkap (' . $frames . '/' . $expectedFrames . ' frame)');
            }
            $run->update(['status' => 'success', 'finished_at' => now()]);
            $event('info', 'Kaggle selesai: ' . $frames . ' frame diterima.');

            return ['frames' => $frames];
        } catch (KaggleLimitException $e) {
            $this->quota->markLimited($e->getMessage(), $this->nextWeek());
            $run->update(['status' => 'quota_exceeded', 'error' => $e->getMessage(), 'finished_at' => now()]);
            throw $e;
        } catch (\Throwable $e) {
            $this->quota->recordFailure($e->getMessage());
            $run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 480), 'finished_at' => now()]);
            $event('warning', 'Kaggle gagal: ' . mb_substr($e->getMessage(), 0, 180) . ' — beralih ke render lokal.');

            return null;
        } finally {
            $elapsed = max(1, time() - $startedAt);
            $this->quota->recordUsage($elapsed);
            $run->update(['seconds_used' => $elapsed]);
        }
    }

    private function extractFrames(string $zipPath, string $framesDir): int
    {
        AnimationStorage::ensureDir($framesDir);
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('zip output Kaggle tidak bisa dibuka');
        }
        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#(?:^|/)frames/(\d{5})\.png$#', $name, $m)) {
                file_put_contents($framesDir . '/' . $m[1] . '.png', $zip->getFromIndex($i));
                $count++;
            }
        }
        $zip->close();

        return $count;
    }

    /** Template notebook Kaggle (script) yang menjalankan render V6.1 dari dataset masukan. */
    public static function notebook(string $dataset, string $owner): array
    {
        $src = <<<'PY'
import json, os, shutil, subprocess, zipfile
from pathlib import Path
IN = Path('/kaggle/input') / '__DATASET__'
OUT = Path('/kaggle/working/output')
WORK = Path('/kaggle/working/work')
WORK.mkdir(parents=True, exist_ok=True)
for f in ('plan.json', 'voice.json', 'teks.srt'):
    if (IN / f).is_file(): shutil.copyfile(IN / f, WORK / f)
if (IN / 'dialogue').is_dir(): shutil.copytree(IN / 'dialogue', WORK / 'dialogue', dirs_exist_ok=True)
# Mesin V6.1 (build_scene.py dkk) disediakan oleh image/kernel Kaggle yang telah disiapkan operator.
engine = Path(os.environ.get('V61_TOOLS', '/kaggle/input/v61-tools'))
plan = json.loads((WORK / 'plan.json').read_text())
res = subprocess.run(['python3', str(engine / 'run.py'), 'final', str(WORK), '--height=1280'], check=True)
frames = sorted((WORK / 'frames').glob('*.png'))
(OUT / 'frames').mkdir(parents=True, exist_ok=True)
for p in frames: shutil.copyfile(p, OUT / 'frames' / p.name)
print('FRAMES', len(frames))
PY;
        $code = str_replace('__DATASET__', $dataset, $src);

        return [
            'cells' => [
                ['cell_type' => 'code', 'metadata' => [], 'source' => [$code], 'outputs' => [], 'execution_count' => null],
            ],
            'metadata' => ['kernelspec' => ['display_name' => 'Python 3', 'language' => 'python', 'name' => 'python3'], 'language_info' => ['name' => 'python']],
            'nbformat' => 4, 'nbformat_minor' => 5,
        ];
    }
}
