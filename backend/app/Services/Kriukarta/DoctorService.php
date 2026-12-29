<?php

namespace App\Services\Kriukarta;

use App\Models\KkKey;
use App\Models\KkRevision;
use App\Support\KriukartaContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;
use Throwable;

class DoctorService
{
    public function __construct(
        private readonly AssetCatalog $catalog,
        private readonly OllamaClient $ollama,
    ) {}

    public function report(): array
    {
        $checks = [];
        $add = function (string $key, string $label, bool $ok, string $detail = '', bool $required = true) use (&$checks): void {
            $checks[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'detail' => $detail, 'required' => $required];
        };
        $teamId = null;
        try {
            $teamId = KriukartaContext::teamId();
        } catch (Throwable) {
        }

        // Database
        try {
            $migrations = DB::table('migrations')->count();
            $tables = DB::select("select count(*) as n from information_schema.tables where table_schema='public'");
            $add('database', 'PostgreSQL', true, 'Tersambung • '.$migrations.' migrasi • '.($tables[0]->n ?? '?').' tabel');
        } catch (Throwable $e) {
            $add('database', 'PostgreSQL', false, 'Gagal terhubung');
        }

        // Redis & queues
        try {
            $pong = Redis::connection('default')->ping();
            $sizes = [];
            foreach (['kk-heavy', 'kk-control', 'kk-tts'] as $conn) {
                try {
                    $sizes[$conn] = (int) Queue::connection($conn)->size($conn);
                } catch (Throwable) {
                    $sizes[$conn] = null;
                }
            }
            $detail = 'ping='.(is_object($pong) ? 'ok' : (string) $pong);
            foreach ($sizes as $q => $n) {
                $detail .= ' • '.$q.': '.($n ?? '?');
            }
            $add('redis', 'Redis & antrean', true, $detail);
        } catch (Throwable $e) {
            $add('redis', 'Redis & antrean', false, 'Redis tidak dapat dihubungi');
            $sizes = [];
        }

        // FFmpeg
        try {
            $p = new Process([(string) config('kriukarta.ffmpeg'), '-version']);
            $p->setTimeout(10);
            $p->run();
            $ver = strtok($p->getOutput(), "\n") ?: 'ffmpeg';
            $enc = new Process([(string) config('kriukarta.ffmpeg'), '-hide_banner', '-encoders']);
            $enc->setTimeout(10);
            $enc->run();
            $fil = new Process([(string) config('kriukarta.ffmpeg'), '-hide_banner', '-filters']);
            $fil->setTimeout(10);
            $fil->run();
            $hasX264 = str_contains($enc->getOutput(), 'libx264');
            $hasAac = str_contains($enc->getOutput(), ' aac ');
            $hasAss = str_contains($fil->getOutput(), ' ass ');
            $fp = new Process([(string) config('kriukarta.ffprobe'), '-version']);
            $fp->setTimeout(10);
            $fp->run();
            $add('ffmpeg', 'FFmpeg & ffprobe', $p->isSuccessful() && $hasX264 && $hasAac && $hasAss && $fp->isSuccessful(), $ver.' • libx264='.($hasX264 ? 'ya' : 'tidak').' • aac='.($hasAac ? 'ya' : 'tidak').' • subtitles='.($hasAss ? 'ya' : 'tidak'));
        } catch (Throwable) {
            $add('ffmpeg', 'FFmpeg & ffprobe', false, 'Tidak ditemukan');
        }

        // Node renderer
        try {
            $node = (string) config('kriukarta.node_bin');
            $p = new Process([$node, '--version']);
            $p->setTimeout(10);
            $p->run();
            $canvas = is_dir(base_path('worker/node_modules/@napi-rs/canvas'));
            $script = is_file(base_path('worker/render.cjs'));
            $add('node', 'Node renderer + canvas', $p->isSuccessful() && $canvas && $script, 'Node '.trim($p->getOutput()).' • @napi-rs/canvas 0.1.100='.($canvas ? 'ya' : 'tidak').' • render.cjs='.($script ? 'ya' : 'tidak'));
        } catch (Throwable) {
            $add('node', 'Node renderer + canvas', false, 'Node/renderer tidak siap');
        }

        // Ollama / Qwen
        $ollama = $this->ollama->health();
        $modelNames = array_map(fn ($m) => $m['name'], $ollama['models']);
        $add('qwen', 'Ollama + Qwen lokal', (bool) $ollama['ok'] && (bool) $ollama['model_present'],
            $ollama['ok']
                ? ($ollama['model_present'] ? 'Model '.$this->ollama->model().' tersedia' : 'Model '.$this->ollama->model().' belum ada').' • model: '.implode(', ', array_slice($modelNames, 0, 6)).' • '.$ollama['latency_ms'].' ms'
                : 'Tidak dapat dihubungi ('.($ollama['error'] ?? 'error').')'
        );

        // Assets & catalog
        try {
            $root = KriukartaPaths::assetRoot();
            $manifestHash = hash_file('sha256', $root.'/manifest.json');
            $rigHash = hash_file('sha256', $root.'/10_Studio/rig.js');
            $catalog = $teamId ? $this->catalog->activeCatalog($teamId) : null;
            $cacheKey = 'kriukarta:asset_check:'.$teamId.':'.($catalog?->id ?? 'none');
            $audit = Cache::get($cacheKey);
            if (! is_array($audit)) {
                $audit = $this->catalog->check();
                Cache::put($cacheKey, $audit, now()->addSeconds(120));
            }
            $ok = $manifestHash === config('kriukarta.manifest_hash') && $rigHash === config('kriukarta.rig_hash') && (bool) $audit['ok'] && $catalog !== null;
            $detail = 'root='.basename($root).' • manifest '.substr($manifestHash, 0, 12).' • katalog='.($catalog?->version ?? 'belum diimpor').' • '.number_format((int) $audit['checks']['files_total']['actual'], 0, ',', '.').' file/'.$audit['checks']['missing_files']['actual'].' hilang';
            $add('assets', 'Katalog aset KRIUKARTA', $ok, $detail);
        } catch (Throwable $e) {
            $add('assets', 'Katalog aset KRIUKARTA', false, 'Gagal membaca aset: '.$e->getMessage());
        }

        // Storage & memory
        try {
            $root = KriukartaPaths::privateRoot();
            $free = (int) floor(disk_free_space($root) / 1048576);
            $writable = is_writable($root);
            $minDisk = (int) config('kriukarta.min_free_disk_mb', 2048);
            $memMb = 0;
            $mem = @file_get_contents('/proc/meminfo');
            if ($mem && preg_match('/MemAvailable:\s+(\d+)\s+kB/', $mem, $m)) {
                $memMb = (int) floor(((int) $m[1]) / 1024);
            }
            $minMem = (int) config('kriukarta.min_free_memory_mb', 1024);
            $add('storage', 'Storage & memori', $writable && $free >= $minDisk && $memMb >= $minMem,
                'privat='.($writable ? 'writable' : 'tidak writable').' • disk bebas '.$free.' MB (min '.$minDisk.') • RAM tersedia '.$memMb.' MB (min '.$minMem.')');
        } catch (Throwable) {
            $add('storage', 'Storage & memori', false, 'Tidak dapat diperiksa');
        }

        // Worker heartbeat
        try {
            $hb = Cache::get('kriukarta:worker:heartbeat:'.gethostname());
            $fresh = is_array($hb) && isset($hb['at']) && now()->diffInSeconds(\Illuminate\Support\Carbon::parse($hb['at']), true) < 300;
            $add('worker', 'Heartbeat worker', (bool) $fresh, $fresh ? ('Aktif • '.$hb['at'].' • '.($hb['connection'] ?? '')) : 'Belum ada heartbeat (<5 menit). Pastikan Supervisor kriukarta-heavy & kriukarta-control berjalan.', false);
        } catch (Throwable) {
            $add('worker', 'Heartbeat worker', false, 'Tidak dapat dibaca', false);
        }

        // Implementasi produksi & kunci
        try {
            $team = $teamId;
            $activeKeys = $team ? KkKey::query()->where('team_id', $team)->where('enabled', true)->where('status', 'active')->whereNull('deleted_at')->count() : 0;
            $castSummary = $team ? app(CastingService::class)->checkCasting($team) : ['cast_version' => 0, 'locked' => [], 'required_missing' => ['narator'], 'voices' => 0];
            $liveEnv = (bool) config('kriukarta.tts.live');
            $liveRequested = $team ? app(KriukartaSettings::class)->ttsLiveRequested() : false;
            $local = $team ? app(KriukartaSettings::class)->localFallbackEnabled() : (bool) config('kriukarta.tts.local_fallback');
            $add('tts', 'Kesiapan suara', true,
                'key aktif='.$activeKeys.' • live env='.($liveEnv ? 'true' : 'false').' • live admin='.($liveRequested ? 'true' : 'false').' • fallback lokal='.($local ? 'on' : 'off').' • narrator locked='.(in_array('narator', $castSummary['locked'], true) ? 'ya' : 'tidak').' • cast v'.$castSummary['cast_version']
            );
        } catch (Throwable) {
            $add('tts', 'Kesiapan suara', false, 'Tidak dapat diperiksa');
        }

        $requiredOk = true;
        foreach ($checks as $c) {
            if ($c['required'] && ! $c['ok']) {
                $requiredOk = false;
            }
        }

        // Stuck / recent problematic revisions
        $stuck = [];
        try {
            $stuck = KkRevision::query()->with('project')
                ->where(function ($q) {
                    $q->where(function ($w) {
                        $w->whereIn('status', ['queued', 'validating', 'planning', 'casting', 'budgeting', 'synthesizing', 'timing', 'animating', 'mixing', 'encoding', 'verifying'])
                            ->where('updated_at', '<', now()->subMinutes(10));
                    })->orWhereIn('status', ['failed', 'waiting_setup', 'waiting_planner', 'waiting_voice', 'waiting_quota', 'waiting_capacity', 'waiting_reconciliation', 'retry_scheduled']);
                })
                ->orderByDesc('updated_at')->limit(15)->get()
                ->map(fn (KkRevision $r) => [
                    'id' => $r->id, 'project_id' => $r->project_id, 'title' => $r->project?->title,
                    'revision_no' => $r->revision_no, 'status' => $r->status, 'progress' => $r->progress,
                    'error_code' => $r->error_code, 'updated_at' => $r->updated_at?->toIso8601String(),
                ])->all();
        } catch (Throwable) {
        }

        $failedJobs = 0;
        try {
            $failedJobs = (int) DB::table('failed_jobs')->count();
        } catch (Throwable) {
        }

        return [
            'ok' => $requiredOk,
            'checks' => $checks,
            'stuck' => $stuck,
            'failed_jobs' => $failedJobs,
            'queues' => $sizes ?? [],
            'logs' => $this->sanitizedLogTail(),
            'generated_at' => now()->toIso8601String(),
            'timezone' => 'Asia/Jakarta',
        ];
    }

    /** @return array<int,string> */
    private function sanitizedLogTail(): array
    {
        try {
            $path = storage_path('logs/laravel.log');
            if (! is_file($path)) {
                return [];
            }
            $size = filesize($path);
            $fp = fopen($path, 'rb');
            if (! $fp) {
                return [];
            }
            fseek($fp, max(0, $size - 16000));
            $tail = stream_get_contents($fp) ?: '';
            fclose($fp);
            $lines = array_slice(array_filter(explode("\n", $tail)), -15);
            return array_map(function ($line) {
                $clean = preg_replace('/(sk_[A-Za-z0-9_\-]+|xi-api-key[=:\s]+[^\s]+|Bearer\s+[A-Za-z0-9_\-\.]+)/i', '[REDACTED]', $line) ?? $line;
                $clean = preg_replace('/\b[A-Za-z0-9_\/+\-]{40,}={0,2}\b/', '[REDACTED]', $clean) ?? $clean;

                return mb_substr(trim($clean), 0, 260);
            }, $lines);
        } catch (Throwable) {
            return [];
        }
    }
}
