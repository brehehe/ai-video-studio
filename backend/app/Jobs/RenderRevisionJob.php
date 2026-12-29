<?php

namespace App\Jobs;

use App\Models\KkArtifact;
use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Models\KkShot;
use App\Services\Kriukarta\KriukartaAudit;
use App\Services\Kriukarta\KriukartaPaths;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class RenderRevisionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public readonly string $revisionId) {}

    public function handle(): void
    {
        $revision = KkRevision::query()->with('project')->find($this->revisionId);
        if (! $revision || in_array($revision->status, ['ready', 'cancelled'], true)) {
            return;
        }
        $lock = null;
        try {
            // Capacity gate
            $minMem = (int) config('kriukarta.min_free_memory_mb', 1024);
            $minDisk = (int) config('kriukarta.min_free_disk_mb', 2048);
            $mem = $this->availableMemoryMb();
            $disk = (int) floor(disk_free_space(KriukartaPaths::privateRoot()) / 1048576);
            if ($mem < $minMem || $disk < $minDisk) {
                KriukartaAudit::setStatus($revision, 'waiting_capacity', $revision->progress, "Sumber daya belum cukup (RAM bebas {$mem} MB, disk {$disk} MB).", 'CAPACITY_LOW');
                return;
            }
            $lock = Cache::lock('kriukarta:render:'.$revision->team_id, 1800);
            try {
                $lock->block(2);
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
                KriukartaAudit::setStatus($revision, 'waiting_capacity', $revision->progress, 'Slot render sedang dipakai pekerjaan lain. Coba lanjutkan sebentar lagi.', 'RENDER_SLOT_BUSY');
                return;
            }

            $work = KriukartaPaths::workDir((string) $revision->team_id, (string) $revision->project_id, (string) $revision->id);
            $timelinePath = $work.'/timeline.json';
            if (! is_file($timelinePath)) {
                KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'Timeline belum tersedia; lanjutkan untuk menyusun ulang.', 'TIMELINE_MISSING');
                return;
            }
            $timeline = json_decode((string) file_get_contents($timelinePath), true);
            if (! is_array($timeline)) {
                KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'Berkas timeline rusak.', 'TIMELINE_CORRUPT');
                return;
            }
            $outDir = KriukartaPaths::artifactDir((string) $revision->team_id, (string) $revision->project_id, (string) $revision->id);
            foreach (glob($outDir.'/*') ?: [] as $old) {
                if (is_file($old)) {
                    @unlink($old);
                }
            }
            if ($revision->artifacts()->exists()) {
                $revision->artifacts()->delete();
            }
            $jobPath = $work.'/render-job.json';
            $ffmpegVersion = $this->ffmpegVersion();
            $jobData = [
                'revision_id' => $revision->id,
                'project_id' => $revision->project_id,
                'asset_root' => KriukartaPaths::assetRoot(),
                'private_root' => KriukartaPaths::privateRoot(),
                'output_dir' => $outDir,
                'timeline' => $timeline,
                'ffmpeg' => config('kriukarta.ffmpeg'),
                'ffprobe' => config('kriukarta.ffprobe'),
                'ffmpeg_version' => $ffmpegVersion,
            ];
            file_put_contents($jobPath, json_encode($jobData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $revision->forceFill(['status' => 'animating', 'progress' => 79, 'stage_message' => 'Merender animasi 2D'])->save();
            KriukartaAudit::event($revision->id, 'render_started', 79, ['frames' => $timeline['frames'] ?? null]);

            $env = array_filter([
                'PATH' => '/opt/node22/bin:/usr/local/bin:/usr/bin:/bin',
                'HOME' => '/var/www',
                'LANG' => 'C.UTF-8',
                'TMPDIR' => sys_get_temp_dir(),
                'FONTCONFIG_PATH' => '/etc/fonts',
            ], fn ($v) => $v !== null);
            $process = new Process([
                (string) config('kriukarta.node_bin', '/opt/node22/bin/node'),
                base_path('worker/render.cjs'),
                $jobPath,
            ], base_path(), $env);
            $process->setTimeout(1700);
            $stderrTail = '';
            $cancelled = false;
            $lastPct = -1;
            $lastStage = null;
            $process->run(function (string $type, string $buffer) use (&$stderrTail, &$cancelled, &$lastPct, &$lastStage, $revision, &$process) {
                if ($type === Process::ERR) {
                    $stderrTail .= $buffer;
                    if (strlen($stderrTail) > 12000) {
                        $stderrTail = substr($stderrTail, -6000);
                    }
                    foreach (explode("\n", $buffer) as $line) {
                        if (preg_match('/^PROGRESS (\d+) ([a-z]+)/', trim($line), $m)) {
                            $nodePct = (int) $m[1];
                            $stage = $m[2];
                            $overall = min(98, 78 + (int) round($nodePct * 0.20));
                            $status = match (true) {
                                $stage === 'mixing' => 'mixing',
                                $stage === 'encoding' && $nodePct < 80 => 'animating',
                                $stage === 'encoding' => 'encoding',
                                $stage === 'verifying' => 'verifying',
                                default => 'animating',
                            };
                            $msg = match ($status) {
                                'mixing' => 'Mencampur audio & normalisasi loudness',
                                'animating' => 'Merender animasi 2D '.$nodePct.'%',
                                'encoding' => 'Mengodekan MP4 & takarir',
                                'verifying' => 'Memeriksa kualitas video',
                                default => 'Merender',
                            };
                            if ($overall !== $lastPct || $status !== $lastStage) {
                                $lastPct = $overall;
                                $lastStage = $status;
                                try {
                                    KkRevision::query()->where('id', $revision->id)->update([
                                        'status' => $status, 'progress' => $overall, 'stage_message' => $msg, 'updated_at' => now(),
                                    ]);
                                    if ($status !== 'animating' || $nodePct % 20 < 2) {
                                        KriukartaAudit::event($revision->id, 'render_'.$status, $overall, ['stage' => $stage, 'pct' => $nodePct]);
                                    }
                                    $fresh = KkRevision::query()->find($revision->id);
                                    if ($fresh && $fresh->status === 'cancelled') {
                                        $cancelled = true;
                                        $process->stop(0, SIGKILL);
                                    }
                                } catch (Throwable) {
                                }
                            }
                        }
                    }
                }
            });
            if ($cancelled) {
                return;
            }
            if (! $process->isSuccessful()) {
                $code = 'RENDER_FAILED';
                if (preg_match('/ERROR ([A-Z0-9_]+)/', $stderrTail, $m)) {
                    $code = $m[1];
                } elseif (str_contains(strtolower($process->getErrorOutput()), 'timed out') || ! $process->isSuccessful()) {
                    $code = str_contains($process->getErrorOutput(), 'exceeded') ? 'RENDER_TIMEOUT' : $code;
                }
                Log::warning('Kriukarta render failed', ['revision' => $revision->id, 'code' => $code]);
                KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'Render gagal: '.$code.'. Periksa Operasi lalu lanjutkan.', $code, $code);
                return;
            }
            $stdout = trim($process->getOutput());
            $lines = array_values(array_filter(explode("\n", $stdout)));
            $summary = json_decode((string) end($lines), true);
            $qc = is_file($outDir.'/qc.json') ? json_decode((string) file_get_contents($outDir.'/qc.json'), true) : null;
            if (! is_array($summary) || empty($summary['ok']) || ! is_array($qc) || empty($qc['ok'])) {
                KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'QC render tidak lolos.', 'QC_FAILED', 'QC_FAILED');
                return;
            }

            // technical report
            $report = $this->reportMarkdown($revision, $timeline, $qc, $summary);
            file_put_contents($outDir.'/laporan.md', $report);

            $kinds = [
                'video.mp4' => 'video', 'video-bersih.mp4' => 'video_clean', 'sampul.jpg' => 'poster',
                'takarir.srt' => 'srt', 'takarir.ass' => 'ass', 'narasi.wav' => 'narration',
                'campuran.wav' => 'mix', 'timeline.json' => 'timeline', 'storyboard.jpg' => 'storyboard',
                'qc.json' => 'qc', 'laporan.md' => 'report',
            ];
            $privateRoot = KriukartaPaths::privateRoot();
            foreach (glob($outDir.'/*') ?: [] as $file) {
                if (! is_file($file)) {
                    continue;
                }
                $name = basename($file);
                $kind = $kinds[$name] ?? (preg_match('/^shot-\d+\.jpg$/', $name) ? 'shot' : null);
                if (! $kind) {
                    continue;
                }
                $rel = ltrim(str_replace($privateRoot, '', $file), '/');
                KkArtifact::query()->updateOrCreate(
                    ['revision_id' => $revision->id, 'private_path' => $rel],
                    [
                        'team_id' => $revision->team_id,
                        'kind' => $kind,
                        'checksum' => hash_file('sha256', $file) ?: '',
                        'bytes' => filesize($file) ?: 0,
                        'metadata' => ['name' => $name, 'mime' => $this->mime($name)],
                    ],
                );
            }
            $profile = $revision->profile ?? [];
            $profile['render'] = [
                'duration_sec' => $timeline['duration_sec'] ?? null, 'frames' => $timeline['frames'] ?? null,
                'elapsed_ms' => $summary['elapsed_ms'] ?? null, 'qc_ok' => true,
                'audio' => $summary['audio'] ?? null,
            ];
            $revision->forceFill(['profile' => $profile])->save();
            KkSegment::query()->where('revision_id', $revision->id)->update(['status' => 'done']);
            KkShot::query()->where('revision_id', $revision->id)->update(['status' => 'rendered']);
            KriukartaAudit::setStatus($revision, 'ready', 100, 'Video selesai & lolos QC');
            KriukartaAudit::event($revision->id, 'ready', 100, [
                'frames' => $timeline['frames'] ?? null, 'duration_sec' => $timeline['duration_sec'] ?? null,
                'elapsed_ms' => $summary['elapsed_ms'] ?? null,
            ]);
        } catch (Throwable $e) {
            $code = preg_match('/^[A-Z0-9_]{3,80}$/', $e->getMessage()) ? $e->getMessage() : 'RENDER_FAILED';
            KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'Render tertahan. Dapat dilanjutkan.', $code, 'Lihat log server untuk kode '.$code);
            Log::warning('Kriukarta render exception', ['revision' => $revision->id, 'code' => $code]);
        } finally {
            if ($lock) {
                try {
                    $lock->release();
                } catch (Throwable) {
                }
            }
        }
    }

    private function availableMemoryMb(): int
    {
        try {
            $mem = @file_get_contents('/proc/meminfo');
            if ($mem && preg_match('/MemAvailable:\s+(\d+)\s+kB/', $mem, $m)) {
                return (int) floor(((int) $m[1]) / 1024);
            }
        } catch (Throwable) {
        }

        return (int) floor(1024 * 1024 * 1024);
    }

    private function ffmpegVersion(): ?string
    {
        try {
            $p = new Process([(string) config('kriukarta.ffmpeg'), '-version']);
            $p->setTimeout(10);
            $p->run();
            $first = strtok($p->getOutput(), "\n");

            return $first ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private function mime(string $name): string
    {
        return match (pathinfo($name, PATHINFO_EXTENSION)) {
            'mp4' => 'video/mp4', 'jpg', 'jpeg' => 'image/jpeg', 'wav' => 'audio/wav',
            'srt' => 'application/x-subrip', 'ass' => 'text/plain', 'json' => 'application/json',
            'md' => 'text/markdown', default => 'application/octet-stream',
        };
    }

    private function reportMarkdown(KkRevision $revision, array $timeline, array $qc, array $summary): string
    {
        $checks = [];
        foreach (($qc['checks'] ?? []) as $name => $check) {
            $checks[] = '| '.$name.' | '.($check['ok'] ? 'LOLOS' : 'GAGAL').' | '.str_replace('|', '/', (string) ($check['detail'] ?? '')).' |';
        }
        $lines = [
            '# Laporan Teknis — '.$revision->title,
            '',
            '- Proyek: `'.$revision->project_id.'`',
            '- Revisi: `'.$revision->id.'` (versi '.$revision->revision_no.')',
            '- Dibuat: '.now()->toIso8601String(),
            '- Durasi: '.($timeline['duration_sec'] ?? '-').' detik • '.($timeline['frames'] ?? '-').' frame @ '.($timeline['fps'] ?? 24).' fps',
            '- Resolusi: '.($timeline['width'] ?? 720).'×'.($timeline['height'] ?? 1280).' (9:16)',
            '- Arsitektur: Laravel + PostgreSQL + Redis + Node @napi-rs/canvas + FFmpeg',
            '- Mode suara: '.($revision->profile['voice_mode'] ?? '-'),
            '- Perencana: '.($revision->profile['planner'] ?? '-'),
            '- Waktu render: '.($summary['elapsed_ms'] ?? '-').' ms',
            '',
            '## QC',
            '',
            '| Pemeriksaan | Status | Detail |',
            '| --- | --- | --- |',
            ...$checks,
            '',
            '## Audio',
            '',
            '- Loudness: '.($summary['audio']['input_i'] ?? '-').' LUFS → '.($summary['audio']['output_i'] ?? '-').' LUFS (target -16 LUFS)',
            '- True peak: '.($summary['audio']['input_tp'] ?? '-').' → '.($summary['audio']['output_tp'] ?? '-').' dBTP',
            '',
            '## Catatan',
            '',
            'Laporan ini dihasilkan otomatis. Pemeriksaan pendengaran manusia tetap diperlukan sebelum publikasi.',
        ];

        return implode("\n", $lines)."\n";
    }
}
