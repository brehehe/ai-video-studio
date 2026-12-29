<?php

namespace App\Services\Animation;

use App\Jobs\RunAnimationJob;
use App\Models\AnimationEvent;
use App\Models\AnimationExport;
use App\Models\AnimationJob;
use App\Models\AnimationProject;
use App\Models\AnimationRevision;
use App\Models\AnimationSegment;
use App\Models\AnimationShot;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use ZipArchive;

class AnimationPipeline
{
    private AnimationJob $job;

    private AnimationProject $project;

    private float $stageStart = 0.0;

    private float $procStart = 0.0;

    public function handle(string $jobId): void
    {
        $job = AnimationJob::query()->find($jobId);
        if (! $job) {
            return;
        }
        if (in_array($job->status, ['ready', 'failed', 'needs_asset', 'needs_review', 'cancelled'], true)) {
            return;
        }
        $project = AnimationProject::withTrashed()->find($job->project_id);
        if (! $project || $project->status === 'cancelled') {
            if ($project && $project->status === 'cancelled' && $job->status !== 'cancelled') {
                $job->update(['status' => 'cancelled', 'finished_at' => now(), 'message' => 'Dibatalkan pengguna.']);
            }

            return;
        }
        if (! HeavySlot::tryAcquire($job->id)) {
            $job->increment('attempts');
            $job->refresh();
            if ((int) $job->attempts >= 150) {
                $job->update(['status' => 'paused_capacity', 'message' => 'Mesin sibuk — dijeda sementara. Klik Lanjutkan.', 'finished_at' => now()]);
                $project->update(['status' => 'paused_capacity', 'message' => 'Mesin sibuk — dijeda sementara. Klik Lanjutkan.']);

                return;
            }
            $job->update(['status' => 'queued', 'stage' => 'queued', 'message' => 'Menunggu antrean mesin (1 pekerjaan berat sekaligus)…']);
            $project->update(['status' => 'queued', 'message' => 'Menunggu antrean mesin (1 pekerjaan berat sekaligus)…']);
            RunAnimationJob::dispatch($job->id)->onQueue((string) config('animation.queue', 'animation'))->delay(now()->addSeconds(8));

            return;
        }
        $this->job = $job;
        $this->project = $project;
        $this->stageStart = microtime(true);
        $this->procStart = microtime(true);
        $work = AnimationStorage::jobAbs($project->id, $job->id);
        AnimationStorage::ensureDir($work);
        $options = array_merge($project->options ?? [], $job->options ?? []);
        $timings = $job->timings ?? [];
        try {
            $disk = disk_free_space($work);
            $reserve = (int) config('animation.min_free_mib') + (int) ($options['duration_seconds'] ?? 30) * 36;
            $memInfo = @file_get_contents('/proc/meminfo') ?: '';
            $lowMemory = preg_match('/MemAvailable:\s+(\d+)/', $memInfo, $match) && (int) $match[1] < (int) config('animation.min_memory_mib') * 1024;
            if ($lowMemory || ($disk !== false && $disk < $reserve * 1048576)) {
                $reason = $lowMemory ? 'Memori server terbatas.' : 'Ruang disk sementara terbatas.';
                $this->finalize('paused_capacity', $reason.' Klik Lanjutkan setelah kapasitas tersedia.');

                return;
            }
            // ------------------------------------------------------------ PLANNING
            $rev = $job->revision_id ? AnimationRevision::query()->find($job->revision_id) : null;
            if (! $rev) {
                $job->update(['started_at' => $job->started_at ?? now(), 'runner' => 'local', 'attempts' => 0]);
                $this->setStage('planning', 'Menyusun cerita dari idemu…', 0, ['status' => 'planning']);
                $payload = [
                    'prompt' => $project->prompt,
                    'options' => array_merge($options, [
                        'director' => config('animation.local_director') ? 'local' : 'legacy',
                        'llm' => array_merge((array) config('animation.llm'), ['enabled' => true])]),
                ];
                $this->writeJson($work.'/input_plan.json', $payload);
                $res = $this->runStage(['plan', $work, $work.'/input_plan.json'], 1200, 'planning', function (array $event): void {
                    if (isset($event['step'])) {
                        $message = 'Qwen lokal · '.match ($event['step']) {
                            'B1' => 'menyusun alur',
                            'B1.objek' => 'merancang ilustrasi benda',
                            'B1.dialog' => 'menulis percakapan',
                            default => 'menyusun adegan '.(int) substr($event['step'], 3),
                        };
                        if (($event['retry'] ?? 0) > 0) {
                            $message .= ' · koreksi '.$event['retry'].'/2';
                        }
                        $this->project->update(['message' => $message]);
                        $this->job->update(['message' => $message]);
                    }
                });
                $this->markTiming($timings, 'planning');
                if (($res['status'] ?? '') === 'needs_asset') {
                    $project->settings = array_merge($project->settings ?? [], [
                        'missing_assets' => $res['missing'] ?? [],
                        'premise' => $res['premise'] ?? '',
                        'suggested_title' => $res['title'] ?? '',
                        'required_assets_missing' => $res['missing'] ?? [],
                    ]);
                    $project->save();
                    $this->finalize('needs_asset', 'Aset belum tersedia: '.implode(', ', $res['missing'] ?? []), ['timings' => $timings]);

                    return;
                }
                if (($res['ok'] ?? false) !== true || empty($res['plan'])) {
                    throw new \RuntimeException('Perencana gagal: '.($res['error'] ?? 'tidak diketahui'));
                }
                $plan = $res['plan'];
                if (! empty($plan['planner']['repaired_lines'])) {
                    $this->addWarnings(['Studio menyesuaikan dialog otomatis di adegan '.implode(', ', $plan['planner']['repaired_lines']).'.']);
                }
                if (! empty($plan['planner']['review_dialogue'])) {
                    $this->addWarnings(['Periksa naskah AI dan penuturnya di storyboard. Edit kalimat yang kurang tepat sebelum mengunggah video.']);
                }
                $rev = $this->saveRevisionFromPlan($plan, null, $res['meta'] ?? []);
                $job->update(['revision_id' => $rev->id]);
                $project->update(['title' => $plan['title'] ?: $project->title]);
                $project->settings = array_merge($project->settings ?? [], [
                    'planner' => $res['meta']['planner'] ?? ['mode' => 'pattern', 'model' => 'pattern-v1'],
                    'premise' => $plan['premise'] ?? '',
                    'genre' => $plan['genre'] ?? '',
                ]);
                $project->save();
                $this->event('info', 'Cerita: "'.($plan['title'] ?? '').'" — '.count($plan['shots'] ?? []).' shot, perencana '.(($res['meta']['planner']['mode'] ?? '?')).'.');
            } elseif (! is_file($work.'/plan.json')) {
                $locked = $rev->plan;
                $locked['title_mode'] = $options['title_mode'] ?? $locked['title_mode'] ?? 'hook';
                $this->writeJson($work.'/plan.json', $locked);
            }

            // ------------------------------------------------------------ VALIDATING
            $this->setStage('validating', 'Rencana tervalidasi. Menyiapkan suara…', 0, ['status' => 'validating']);

            // ------------------------------------------------------------ VOICING
            $regenerate = ! $this->voiceComplete($work);
            if ($regenerate) {
                // Sinkronisasi bibir dan pratinjau bergantung pada durasi suara yang baru.
                foreach (glob($work.'/frames/[0-9]*.png') ?: [] as $cachedFrame) {
                    unlink($cachedFrame);
                }
                if (is_file($work.'/previews/index.json')) {
                    unlink($work.'/previews/index.json');
                }
                $this->setStage('voicing', 'Menyuarakan dialog (Supertonic 3)…', 0, ['status' => 'voicing']);
                $vres = $this->runStage(['voice', $work], 1800, 'voicing');
                if (! empty($vres['warnings'])) {
                    $this->addWarnings((array) $vres['warnings']);
                }
                $this->markTiming($timings, 'voicing');
                $plan = $this->readJson($work.'/plan.json');
                $voice = $this->readJson($work.'/voice.json');
                $sources = $plan['voice']['sources'] ?? [];
                $rev->update(['plan' => $plan, 'meta' => array_merge($rev->meta ?? [], [
                    'voice' => ['sources' => $sources, 'lines' => count($voice['lines'] ?? [])],
                ])]);
                $this->syncShots($rev, $plan);
                if (! empty($sources)) {
                    $this->event('info', 'Suara: '.implode(', ', $sources).' ('.count($voice['lines'] ?? []).' baris).');
                }
            }

            // ------------------------------------------------------------ TIMING
            $this->setStage('timing', 'Menghitung waktu & subtitle SRT…', 0, ['status' => 'timing']);
            $plan = $this->readJson($work.'/plan.json');
            if (! is_file($work.'/teks.srt')) {
                throw new \RuntimeException('Berkas SRT tidak terbentuk.');
            }
            $this->markTiming($timings, 'timing');
            $this->checkCancel();

            // ------------------------------------------------------------ PREVIEWING
            $previewsOk = false;
            if (is_file($work.'/previews/index.json')) {
                $idx = $this->readJson($work.'/previews/index.json', []);
                $previewsOk = is_array($idx) && count($idx) >= count($plan['shots']);
            }
            if (! $previewsOk) {
                $this->setStage('previewing', 'Membuat pratinjau tiap shot…', 0, ['status' => 'previewing', 'frames_total' => count($plan['shots'])]);
                $this->runStage(['preview', $work], 1500, 'previewing', function (array $ev): void {
                    if (($ev['stage'] ?? '') === 'previewing' && isset($ev['done'], $ev['total'])) {
                        $d = (int) $ev['done'];
                        $t = (int) $ev['total'];
                        $this->job->update(['progress' => $d, 'frames_total' => $t, 'message' => 'Pratinjau shot '.$d.'/'.$t]);
                        $this->project->update(['message' => 'Pratinjau shot '.$d.'/'.$t]);
                    }
                });
                $this->markTiming($timings, 'previewing');
                $prev = $this->readJson($work.'/previews/index.json', []);
                $rev->update(['meta' => array_merge($rev->meta ?? [], ['previews' => $prev])]);
                if (($options['mode'] ?? 'auto') === 'review' && empty($options['approved'])) {
                    $this->project->settings = array_merge($this->project->settings ?? [], ['awaiting_review' => true, 'previews' => $prev]);
                    $this->project->save();
                    $this->finalize('needs_review', 'Pratinjau cerita siap ditinjau. Periksa tiap shot lalu klik Lanjutkan Render.', ['timings' => $timings]);

                    return;
                }
            }
            $this->checkCancel();

            // ------------------------------------------------------------ RENDERING
            $height = $this->heightFor($options);
            $burn = ! array_key_exists('subtitle_burn', $options) || (bool) $options['subtitle_burn'];
            $bounds = self::frameBounds($plan);
            $total = (int) end($bounds);
            $this->setStage('rendering', 'Merender animasi…', 0, ['status' => 'rendering', 'frames_total' => $total, 'progress' => 0]);
            $reuse = $this->buildReuse($plan, $height);
            $reusePath = null;
            if ($reuse) {
                $this->writeJson($work.'/reuse.json', $reuse);
                $reusePath = $work.'/reuse.json';
            }
            $rendered = false;
            $kaggle = app(KaggleService::class);
            if (! config('animation.local_director') && $kaggle->canRun()) {
                try {
                    $r = $kaggle->offloadRender($this->job, $work, $total, function (string $lvl, string $msg): void {
                        $this->event($lvl, $msg);
                        $this->project->update(['message' => mb_substr($msg, 0, 240)]);
                    });
                    if ($r !== null) {
                        $rendered = true;
                        $this->job->update(['runner' => 'kaggle', 'progress' => $total, 'message' => 'Frame dari Kaggle lengkap ('.$r['frames'].').']);
                        $this->markTiming($timings, 'rendering');
                    }
                } catch (KaggleLimitException $e) {
                    $this->event('warning', 'Limit/kuota Kaggle terdeteksi: '.mb_substr($e->getMessage(), 0, 180).'. Otomatis lanjut render lokal; Kaggle dihindari sampai kuota pulih.');
                } catch (\Throwable $e) {
                    $this->event('warning', 'Kaggle gagal: '.mb_substr($e->getMessage(), 0, 180).'. Lanjut render lokal.');
                }
            }
            if (! $rendered) {
                $this->job->update(['runner' => 'local']);
                $args = ['final', $work, '--height='.$height];
                if ($reusePath) {
                    $args[] = '--reuse='.$reusePath;
                }
                $this->runStage($args, 5100, 'rendering', function (array $ev): void {
                    if (($ev['stage'] ?? '') === 'rendering' && isset($ev['done'])) {
                        $done = (int) $ev['done'];
                        $tot = (int) ($ev['total'] ?? $this->job->frames_total);
                        $this->job->update(['progress' => $done, 'frames_total' => $tot, 'message' => 'Merender frame '.$done.'/'.$tot]);
                        $this->project->update(['message' => 'Merender frame '.$done.'/'.$tot]);
                    }
                }, 1);
                $this->markTiming($timings, 'rendering');
            }
            $this->checkCancel();

            // ------------------------------------------------------------ MIXING
            $this->setStage('mixing', 'Menggabungkan audio, subtitle & video (FFmpeg)…', $total, ['status' => 'mixing']);
            $this->runStage(['mix', $work, '--height='.$height, '--burn='.($burn ? '1' : '0')], 1800, 'mixing');
            $this->markTiming($timings, 'mixing');
            $this->checkCancel();

            // ------------------------------------------------------------ CHECKING
            $this->setStage('checking', 'Memeriksa hasil dengan FFprobe…', $total, ['status' => 'checking']);
            $verified = $this->readJson($work.'/verified.json', []);
            if (empty($verified['ok'])) {
                throw new \RuntimeException('Verifikasi FFprobe gagal.');
            }
            $qa = $this->readJson($work.'/qa_status.json', []);
            if (! in_array($qa['status'] ?? null, ['LOLOS_TEKNIS', 'TINJAU'], true)) {
                throw new NeedsReviewException('Pemeriksaan akhir gagal. Periksa dialog, judul dan subtitle sebelum ekspor.');
            }
            $verified['qa_status'] = $qa['status'];
            if ($qa['status'] === 'TINJAU') {
                $this->addWarnings(['Periksa jeda suara dan panjang subtitle sebelum mengunggah.']);
            }
            $this->storeSegments($plan, $rev, $work, $height);
            DB::transaction(fn () => $this->registerExports($plan, $rev, $work, $verified, $burn));
            AnimationStorage::removeTree($work.'/frames');
            foreach (['studio.bin', 'reuse.json', 'kaggle_input.zip', 'kaggle_output.zip'] as $tmp) {
                @unlink($work.'/'.$tmp);
            }
            $timings['total'] = round(microtime(true) - $this->procStart, 1);
            $project->settings = array_merge($project->settings ?? [], [
                'needs_render' => false,
                'awaiting_review' => false,
                'verified' => $verified,
                'previews' => $rev->fresh()->meta['previews'] ?? [],
            ]);
            $project->save();
            $rev->update(['status' => 'rendered']);
            $this->finalize('ready', $qa['status'] === 'TINJAU' ? 'Video tersedia untuk ditinjau.' : 'Video siap!', ['verified' => $verified, 'timings' => $timings]);
            $this->event('info', sprintf('Selesai: %d frame, %dx%d, %.1f dtk, %.1f MB.', $verified['frames'] ?? $total, $verified['width'] ?? 0, $verified['height'] ?? 0, ($verified['duration_ms'] ?? 0) / 1000, ($verified['bytes'] ?? 0) / 1048576));
        } catch (CancelledException) {
            $this->safeFinalize('cancelled', 'Dibatalkan pengguna.', $timings);
        } catch (NeedsReviewException $e) {
            $this->safeFinalize('needs_review', $e->getMessage(), $timings);
            $this->event('warning', $e->getMessage());
        } catch (\Throwable $e) {
            $this->safeFinalize('failed', 'Gagal: '.mb_substr($e->getMessage(), 0, 300), $timings);
            $this->event('error', mb_substr($e->getMessage(), 0, 420));
        } finally {
            HeavySlot::release($job->id);
        }
    }

    // ------------------------------------------------------------------ inti proses
    private function runStage(array $args, int $timeout, string $stage, ?callable $onEvent = null, int $retries = 0): array
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            $group = function_exists('posix_kill') && is_executable('/usr/bin/setsid');
            $cmd = PythonBridge::cmd($args);
            $process = new Process($group ? ['/usr/bin/setsid', ...$cmd] : $cmd, AnimationStorage::toolsDir());
            $process->setTimeout($timeout);
            $process->start();
            $pid = $process->getPid();
            $buffer = '';
            $last = null;
            $exitStage = false;
            $beat = 0.0;
            $errTail = '';
            $consume = function (string $line) use (&$last, $onEvent): void {
                $line = trim($line);
                if ($line === '' || $line[0] !== '{') {
                    return;
                }
                $ev = json_decode($line, true);
                if (is_array($ev)) {
                    $last = $ev;
                    if ($onEvent) {
                        $onEvent($ev);
                    }
                }
            };
            try {
                while (true) {
                    $process->checkTimeout();
                    $out = $process->getIncrementalOutput();
                    if ($out !== '') {
                        $buffer .= $out;
                    }
                    $errTail = substr($errTail.$process->getIncrementalErrorOutput(), -2000);
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $consume(substr($buffer, 0, $pos));
                        $buffer = substr($buffer, $pos + 1);
                    }
                    if (! $process->isRunning()) {
                        $exitStage = true;
                        $buffer .= $process->getIncrementalOutput();
                        while (($pos = strpos($buffer, "\n")) !== false) {
                            $consume(substr($buffer, 0, $pos));
                            $buffer = substr($buffer, $pos + 1);
                        }
                        if (trim($buffer) !== '') {
                            $consume($buffer);
                            $buffer = '';
                        }
                        break;
                    }
                    if (microtime(true) - $beat > 0.45) {
                        $this->checkCancel();
                        HeavySlot::refresh($this->job->id);
                        $this->job->update(['heartbeat_at' => now()]);
                        $beat = microtime(true);
                    }
                    usleep(60000);
                }
            } finally {
                if ($process->isRunning() || ! $exitStage) {
                    if ($group && $pid > 1) {
                        @posix_kill(-$pid, 15);
                    }
                    $process->stop(2);
                }
            }
            $exit = $process->getExitCode();
            $failedMsg = null;
            if (is_array($last) && ($last['status'] ?? '') === 'failed') {
                $failedMsg = (string) ($last['error'] ?? 'tahap gagal');
            } elseif ($exit !== 0) {
                $failedMsg = 'tahap '.$stage.' keluar dengan kode '.$exit.' '.mb_substr(trim($errTail), 0, 240);
            }
            if ($failedMsg === null) {
                return $last ?? [];
            }
            if ($stage === 'voicing' && preg_match('/Dialog terlalu panjang/i', $failedMsg)) {
                throw new NeedsReviewException('Dialog terlalu panjang untuk durasi shot — persingkat kalimat atau edit adegan lalu render ulang.');
            }
            if ($retries > 0 && $attempt <= $retries) {
                $this->event('warning', 'Tahap '.$stage.' gagal sesaat ('.$failedMsg.'). Mencoba ulang dari bagian valid terakhir…');

                continue;
            }
            throw new \RuntimeException($failedMsg);
        }
    }

    private function checkCancel(): void
    {
        $j = AnimationJob::query()->find($this->job->id);
        $p = AnimationProject::withTrashed()->find($this->project->id);
        if (($j && $j->status === 'cancelled') || ($p && $p->status === 'cancelled')) {
            throw new CancelledException('dibatalkan');
        }
    }

    private function setStage(string $stage, string $message, ?int $progress = null, array $extra = []): void
    {
        $this->stageStart = microtime(true);
        $payload = array_merge([
            'status' => $stage, 'stage' => $stage, 'message' => $message, 'heartbeat_at' => now(),
        ], $extra);
        if ($progress !== null) {
            $payload['progress'] = $progress;
        }
        $this->job->update($payload);
        $this->project->update(['status' => $stage, 'message' => $message]);
    }

    private function finalize(string $status, string $message, array $extra = []): void
    {
        $data = ['status' => $status, 'message' => mb_substr($message, 0, 480), 'finished_at' => now(), 'heartbeat_at' => now()];
        if (in_array($status, ['failed', 'needs_review', 'needs_asset'], true)) {
            $data['error'] = mb_substr($message, 0, 480);
        } else {
            $data['error'] = null;
        }
        if (isset($extra['timings'])) {
            $data['timings'] = $extra['timings'];
        }
        if (isset($extra['verified']['frames'])) {
            $data['progress'] = (int) $extra['verified']['frames'];
            $data['frames_total'] = (int) $extra['verified']['frames'];
        }
        $this->job->update($data);
        $this->project->update(['status' => $status, 'message' => mb_substr($message, 0, 480)]);
    }

    private function safeFinalize(string $status, string $message, array $timings = []): void
    {
        $freshJob = AnimationJob::query()->find($this->job->id);
        $freshProject = AnimationProject::query()->find($this->project->id);
        if ($freshJob && $freshJob->status === 'cancelled' && $status !== 'cancelled') {
            return;
        }
        if ($freshJob) {
            $freshJob->update(['status' => $status, 'message' => mb_substr($message, 0, 480), 'finished_at' => now(),
                'error' => in_array($status, ['failed', 'needs_review'], true) ? mb_substr($message, 0, 480) : null,
                'timings' => $timings ?: $freshJob->timings]);
            $this->job = $freshJob;
        }
        if ($freshProject) {
            $freshProject->update(['status' => $status, 'message' => mb_substr($message, 0, 480)]);
            $this->project = $freshProject;
        }
    }

    private function markTiming(array &$timings, string $name): void
    {
        $timings[$name] = round(($timings[$name] ?? 0) + (microtime(true) - $this->stageStart), 2);
        $this->job->update(['timings' => $timings]);
        $this->stageStart = microtime(true);
    }

    private function event(string $level, string $message, array $data = []): void
    {
        AnimationEvent::query()->create([
            'project_id' => $this->project->id, 'job_id' => $this->job->id, 'stage' => $this->job->fresh()->stage,
            'level' => $level, 'message' => mb_substr($message, 0, 500), 'data' => $data ?: null, 'created_at' => now(),
        ]);
    }

    private function addWarnings(array $warnings): void
    {
        $cur = $this->job->warnings ?? [];
        $this->job->update(['warnings' => array_values(array_unique(array_merge($cur, $warnings)))]);
    }

    // ------------------------------------------------------------------ revisi & shot
    private function saveRevisionFromPlan(array $plan, ?string $parentId, array $meta): AnimationRevision
    {
        $version = (int) AnimationRevision::query()->where('project_id', $this->project->id)->max('version') + 1;
        $rev = AnimationRevision::query()->create([
            'project_id' => $this->project->id,
            'parent_id' => $parentId,
            'version' => $version,
            'kind' => 'plan',
            'plan' => $plan,
            'meta' => array_merge(['planner' => $meta['planner'] ?? null, 'previews' => []], $meta),
            'sha256' => hash('sha256', json_encode($plan['shots'] ?? [], JSON_UNESCAPED_UNICODE)),
            'status' => 'validated',
        ]);
        foreach (($plan['shots'] ?? []) as $i => $shot) {
            AnimationShot::query()->create([
                'project_id' => $this->project->id,
                'revision_id' => $rev->id,
                'shot_key' => $shot['id'],
                'position' => $i,
                'data' => $shot,
                'duration_ms' => (int) $shot['ms'],
                'dirty' => false,
            ]);
        }
        $this->project->update(['active_revision_id' => $rev->id]);

        return $rev;
    }

    private function syncShots(AnimationRevision $rev, array $plan): void
    {
        foreach (($plan['shots'] ?? []) as $i => $shot) {
            AnimationShot::query()->where('revision_id', $rev->id)->where('shot_key', $shot['id'])
                ->update(['data' => json_encode($shot, JSON_UNESCAPED_UNICODE), 'duration_ms' => (int) $shot['ms'], 'position' => $i]);
        }
    }

    // ------------------------------------------------------------------ util berkas
    public static function frameBounds(array $plan): array
    {
        $fps = (int) ($plan['fps'] ?? 24);
        $bounds = [0];
        $cum = 0;
        foreach ($plan['shots'] as $shot) {
            $cum += (int) $shot['ms'];
            $b = (int) round($cum * $fps / 1000.0);
            if ($b <= end($bounds)) {
                $b = end($bounds) + 1;
            }
            $bounds[] = $b;
        }

        return $bounds;
    }

    private function heightFor(array $options): int
    {
        return ($options['quality'] ?? 'final') === 'pratinjau'
            ? (int) config('animation.preview_height', 640)
            : (int) config('animation.final_height', 1280);
    }

    private function shotCacheKey(array $plan, array $shot, int $height): string
    {
        return substr(hash('sha256', json_encode([
            'shot' => $shot, 'ratio' => $plan['ratio'] ?? '9:16', 'height' => $height, 'engine' => $plan['options']['visual_engine'] ?? 'blender3d',
            'composition' => ($plan['options']['visual_engine'] ?? '') === 'canvas2d' ? ['canvas.2', $plan['shots'], $plan['illustration'] ?? null] : 'v62.local.1',
            'project' => $this->project->id, 'fps' => $plan['fps'] ?? 24, 'seed' => $plan['seed'] ?? 0,
            'timeline' => $plan['duration_ms'] ?? null,
            'cast' => collect($plan['cast'] ?? [])->whereIn('id', $shot['cast'] ?? [])->values()->all(),
        ], JSON_UNESCAPED_UNICODE)), 0, 40);
    }

    private function buildReuse(array $plan, int $height): ?array
    {
        if (empty($plan['shots'])) {
            return null;
        }
        $bounds = self::frameBounds($plan);
        $rows = [];
        $any = false;
        foreach ($plan['shots'] as $i => $shot) {
            $key = $this->shotCacheKey($plan, $shot, $height);
            $seg = AnimationSegment::query()->where('project_id', $this->project->id)->where('kind', 'final')->where('cache_key', $key)->where('shot_key', $shot['id'])->where('status', 'ready')->first();
            if (! $seg || ! is_dir((string) $seg->path)) {
                continue;
            }
            $a = $bounds[$i];
            $b = $bounds[$i + 1];
            $ok = true;
            for ($f = $a; $f < $b; $f++) {
                if (! is_file($seg->path.'/'.sprintf('%05d.png', $f))) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $rows[] = ['shot' => $shot['id'], 'start' => $a, 'end' => $b, 'dir' => $seg->path];
                $any = true;
            }
        }

        return $any ? $rows : null;
    }

    private function storeSegments(array $plan, AnimationRevision $rev, string $work, int $height): void
    {
        if (! is_dir($work.'/frames')) {
            return;
        }
        $bounds = self::frameBounds($plan);
        $cacheRoot = AnimationStorage::cacheAbs($this->project->id);
        foreach ($plan['shots'] as $i => $shot) {
            $key = $this->shotCacheKey($plan, $shot, $height);
            $a = $bounds[$i];
            $b = $bounds[$i + 1];
            $dir = $cacheRoot.'/'.$key.'/'.$shot['id'];
            AnimationStorage::ensureDir($dir);
            $ok = true;
            for ($f = $a; $f < $b; $f++) {
                $src = $work.'/frames/'.sprintf('%05d.png', $f);
                $dst = $dir.'/'.sprintf('%05d.png', $f);
                if (! is_file($src)) {
                    $ok = false;
                    break;
                }
                if (! is_file($dst)) {
                    if (! @link($src, $dst)) {
                        @copy($src, $dst);
                    }
                }
            }
            if ($ok) {
                AnimationSegment::query()->updateOrCreate(
                    ['kind' => 'final', 'cache_key' => $key, 'shot_key' => $shot['id']],
                    ['project_id' => $this->project->id, 'revision_id' => $rev->id, 'path' => $dir, 'frames' => $b - $a,
                        'duration_ms' => (int) $shot['ms'], 'status' => 'ready', 'meta' => ['height' => $height]]
                );
            }
        }
    }

    private function registerExports(array $plan, AnimationRevision $rev, string $work, array $verified, bool $burn): void
    {
        AnimationExport::query()->where('project_id', $this->project->id)->where('revision_id', $rev->id)->delete();
        $relBase = 'animation/'.$this->project->id.'/'.$this->job->id;
        $mk = function (string $kind, string $file, string $mime, array $meta = []) use ($work, $relBase, $rev) {
            $abs = $work.'/'.$file;
            if (! is_file($abs)) {
                return;
            }
            AnimationExport::query()->create([
                'project_id' => $this->project->id, 'revision_id' => $rev->id, 'job_id' => $this->job->id,
                'kind' => $kind, 'path' => $relBase.'/'.$file, 'disk' => AnimationStorage::disk(),
                'mime' => $mime, 'bytes' => filesize($abs), 'sha256' => hash_file('sha256', $abs), 'meta' => $meta ?: null,
            ]);
        };
        $mk('mp4', 'video.mp4', 'video/mp4', [
            'frames' => $verified['frames'] ?? null, 'width' => $verified['width'] ?? null, 'height' => $verified['height'] ?? null,
            'fps' => $verified['fps'] ?? null,
            'duration_ms' => $verified['duration_ms'] ?? null, 'subtitle_burn' => $verified['subtitle_burn'] ?? false,
            'subtitle_track' => $verified['subtitle_track'] ?? false,
            'lufs' => $verified['loudness']['integrated_lufs'] ?? null,
            'true_peak_dbtp' => $verified['loudness']['true_peak_dbtp'] ?? null,
        ]);
        $mk('poster', 'poster.png', 'image/png');
        $mk('cover', 'cover.png', 'image/png', ['renderer' => ($this->project->options['visual_engine'] ?? '') === 'canvas2d' ? 'Canvas CPU' : 'Cycles CPU']);
        $mk('srt', 'teks.srt', 'application/x-subrip');
        $mk('ass', 'subs.ass', 'text/plain');
        $mk('plan', 'plan.json', 'application/json');
        $mk('mix_report', 'mix_report.json', 'application/json');
        $mk('render_report', 'render_report.json', 'application/json');
        $mk('provenance', 'provenance.json', 'application/json');
        $mk('qa_status', 'qa_status.json', 'application/json');
        $mk('dialog_stem', 'dialog_stem.wav', 'audio/wav');
        $bundle = $work.'/bundle.zip';
        $zip = new ZipArchive;
        if ($zip->open($bundle, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            foreach (['plan.json', 'voice.json', 'teks.srt', 'title.ass', 'subs.ass', 'callouts.ass', 'verified.json', 'poster.png', 'cover.png',
                'mix_report.json', 'render_report.json', 'provenance.json', 'qa_status.json',
                'dialog_stem.wav', 'narrator_stem.wav', 'actor_stem.wav', 'sfx_stem.wav', 'ambience_stem.wav'] as $f) {
                if (is_file($work.'/'.$f)) {
                    $zip->addFile($work.'/'.$f, $f);
                }
            }
            foreach (glob($work.'/dialogue/*.wav') ?: [] as $w) {
                $zip->addFile($w, 'dialogue/'.basename($w));
            }
            foreach (glob($work.'/previews/*.jpg') ?: [] as $p) {
                $zip->addFile($p, 'previews/'.basename($p));
            }
            $zip->close();
            $mk('bundle', 'bundle.zip', 'application/zip');
        }
    }

    private function voiceComplete(string $work): bool
    {
        $voice = $this->readJson($work.'/voice.json', []);
        if (! isset($voice['lines']) || ! is_array($voice['lines'])) {
            return false;
        }
        $plan = $this->readJson($work.'/plan.json', []);
        $speech = collect($plan['shots'] ?? [])->flatMap(fn ($shot) => $shot['speech'] ?? [])->keyBy('id');
        if ($speech->count() !== count($voice['lines'])) {
            return false;
        }
        foreach ($voice['lines'] as $ln) {
            $entry = $speech->get($ln['id'] ?? '');
            if (! $entry || ($entry['source'] ?? '') !== ($ln['source'] ?? '') || ($entry['hash'] ?? '') !== ($ln['hash'] ?? '')) {
                return false;
            }
            if (! preg_match('/^[MF][1-5]$/D', $ln['voice_id'] ?? '') || ($ln['source'] ?? '') !== 'Supertonic 3 '.$ln['voice_id'] || empty($ln['hash'])) {
                return false;
            }
            $file = $work.'/'.($ln['file'] ?? ('dialogue/'.$ln['id'].'.wav'));
            if (! is_file($file) || (! empty($ln['hash']) && ! hash_equals($ln['hash'], hash_file('sha256', $file)))) {
                return false;
            }
        }

        return true;
    }

    private function readJson(string $path, mixed $default = null): mixed
    {
        if (! is_file($path)) {
            return $default;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return $data ?? $default;
    }

    private function writeJson(string $path, mixed $data): void
    {
        AnimationStorage::ensureDir(dirname($path));
        file_put_contents($path, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
