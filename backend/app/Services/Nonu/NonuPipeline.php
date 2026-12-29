<?php

namespace App\Services\Nonu;

use App\Jobs\RunNonuProjectJob;
use App\Models\VideoProject;
use App\Services\Animation\AnimationStorage;
use App\Services\Animation\CancelledException;
use App\Services\Animation\HeavySlot;
use App\Services\Animation\PythonBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use ZipArchive;

class NonuPipeline
{
    private VideoProject $project;

    private string $work;

    private string $lockKey;

    private array $timings = [];

    private float $startedAt = 0.0;

    public function handle(string $projectId): void
    {
        $project = VideoProject::with('scenes.characters')->find($projectId);
        if (! $project || ! in_array($project->status, ['processing', 'rendering_kaggle'], true)) {
            return;
        }
        $this->project = $project;
        if (! empty($project->options['artwork']['full_motion'])) {
            $gpuLock = Cache::lock('nonu:gpu:'.$project->id, 1000);
            if (! $gpuLock->get()) {
                return;
            }
            try {
                $art = $project->options['artwork'] ?? [];
                $providerOpt = strtolower((string) ($art['gpu_provider'] ?? 'auto'));
                $kPath = NonuStorage::projectAbs($project->id).'/kaggle/state.json';
                $ePath = NonuStorage::projectAbs($project->id).'/external/state.json';
                $useExternal = false;
                if (in_array($providerOpt, ['hf_space', 'colab', 'external'], true)) {
                    $useExternal = true;
                } elseif ($providerOpt === 'kaggle') {
                    $useExternal = false;
                } elseif (is_file($ePath) && ! is_file($kPath)) {
                    $useExternal = true;
                } elseif (is_file($kPath)) {
                    $st = json_decode((string) file_get_contents($kPath), true) ?: [];
                    $useExternal = ($st['phase'] ?? '') === 'failed';
                } else {
                    $useExternal = ! app(KaggleMotion::class)->availability()['available'];
                }
                $providerLabel = $useExternal
                    ? (string) (($providerOpt !== '' && $providerOpt !== 'auto' && $providerOpt !== 'external') ? $providerOpt : 'worker eksternal')
                    : 'Kaggle';
                if ($project->status !== 'rendering_kaggle') {
                    $project->update(['status' => 'rendering_kaggle', 'stage' => $useExternal ? 'external' : 'kaggle', 'progress' => 2,
                        'message' => 'Menyiapkan Full Motion AI di '.$providerLabel.'…']);
                }
                $ready = $useExternal ? app(ExternalMotion::class)->advance($project) : app(KaggleMotion::class)->advance($project);
                $this->assertNotCancelled();
                if (! $ready) {
                    $delay = $useExternal ? 15 : max(10, (int) config('animation.kaggle.poll_seconds'));
                    RunNonuProjectJob::dispatch($project->id)->onQueue((string) config('animation.queue', 'animation'))->delay(now()->addSeconds($delay));

                    return;
                }
            } catch (CancelledException) {
                return;
            } catch (\Throwable $e) {
                if ($project->fresh()?->status === 'rendering_kaggle') {
                    $message = $e::class === \RuntimeException::class ? $e->getMessage() : 'Periksa worker GPU dan koneksi.';
                    $project->update(['status' => 'failed', 'stage' => 'failed', 'message' => 'Full Motion AI: '.$message]);
                }

                return;
            } finally {
                $gpuLock->release();
            }
        }
        $this->lockKey = 'nonu:'.$project->id;
        if (! HeavySlot::tryAcquire($this->lockKey)) {
            $settings = $project->settings ?? [];
            $waits = (int) ($settings['queue_wait'] ?? 0) + 1;
            $settings['queue_wait'] = $waits;
            if ($waits >= 150) {
                $project->update(['status' => 'failed', 'stage' => 'queued', 'message' => 'Mesin sibuk terlalu lama — coba render ulang.']);
                $project->update(['settings' => $settings]);

                return;
            }
            $project->update(['settings' => $settings, 'stage' => 'queued', 'message' => 'Menunggu antrean mesin (1 pekerjaan berat sekaligus)…']);
            RunNonuProjectJob::dispatch($project->id)->onQueue((string) config('animation.queue', 'animation'))->delay(now()->addSeconds(8));

            return;
        }
        $this->startedAt = microtime(true);
        $this->work = NonuStorage::workAbs($project->id);
        try {
            if (is_dir($this->work)) {
                AnimationStorage::removeTree($this->work);
            }
            NonuStorage::ensureDir($this->work);
            NonuStorage::ensureDir($this->work.'/dialogue');
            $project->update([
                'status' => 'processing', 'stage' => 'storyboard', 'progress' => ! empty($project->options['artwork']['full_motion']) ? 12 : 2,
                'message' => 'Menyiapkan karakter, ilustrasi & storyboard…', 'output_mp4_path' => null,
            ]);
            $settings = $project->settings ?? [];
            unset($settings['queue_wait'], $settings['cancel_requested']);
            $project->update(['settings' => $settings]);

            // ---------------------------------------------------------- SIAPKAN INPUT ENGINE
            if (! empty($project->options['artwork']['warung_audio'])) {
                WarungAudio::stage($project->user_id, $this->work);
            }
            $engineInput = $this->buildEngineInput($project);
            file_put_contents($this->work.'/nonu_input.json', json_encode($engineInput, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            // payload Kaggle (spesifikasi Fase 2; dipakai bila offload GPU diaktifkan)
            if (empty($project->options['artwork']['full_motion'])) {
                file_put_contents($this->work.'/kaggle_payload.json', json_encode($this->kagglePayload($project, $engineInput), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            }
            // ---------------------------------------------------------- STORYBOARD + ANALISIS GAMBAR
            $t0 = microtime(true);
            $this->runStage(['nonu-build', $this->work], 1100, 'storyboard', null);
            $this->timings['storyboard'] = round(microtime(true) - $t0, 2);
            $this->assertNotCancelled();
            $plan = $this->readJson($this->work.'/plan.json');
            if (empty($plan['shots'])) {
                throw new \RuntimeException('Storyboard kosong.');
            }
            $provider = $project->options['artwork']['speech_model'] ?? 'local';
            $this->setStage('voicing', 14, 'Menyuarakan dialog dengan '.(match ($provider) {
                'local' => 'Supertonic 3','studio_recording' => 'rekaman studio',default => 'ElevenLabs'
            }).'…');
            if ($provider === 'studio_recording') {
                $recordings = NonuStorage::projectAbs($project->id).'/cache/recordings';
                $list = $this->readJson($recordings.'/lines.json');
                foreach ($list as $line => $meta) {
                    if (! preg_match('/^s[0-9]+_[0-9]+$/D', $line)) {
                        throw new \RuntimeException('Rekaman tidak valid.');
                    }
                    $list[$line]['path'] = $recordings.'/'.$line.'.wav';
                }
                file_put_contents($this->work.'/speech_inputs.json', json_encode($list, JSON_THROW_ON_ERROR));
            }
            if (in_array($provider, ['eleven_v3', 'eleven_multilingual_v2'], true)) {
                app(ElevenSpeech::class)->prepare($project, $plan, $this->work, fn () => $this->assertNotCancelled());
            }

            // ---------------------------------------------------------- VOICE
            $t0 = microtime(true);
            $this->runStage(['voice', $this->work], 1800, 'voicing', null);
            $this->timings['voicing'] = round(microtime(true) - $t0, 2);
            $this->assertNotCancelled();
            $plan = $this->readJson($this->work.'/plan.json');
            $bounds = self::frameBounds($plan);
            $totalFrames = (int) end($bounds);
            $fullMotion = ! empty($project->options['artwork']['full_motion']);
            $this->setStage('rendering', 30, $fullMotion
                ? 'Merakit klip Full Motion AI & menyiapkan lip sync… 0/'.$totalFrames
                : 'Merender video… 0/'.$totalFrames, ['prev' => 0]);

            // ---------------------------------------------------------- RENDER FINAL
            $t0 = microtime(true);
            $height = match ($plan['ratio'] ?? '') {
                '16:9' => 720,'1:1' => 1080,default => 1280
            };
            if (($project->options['resolution'] ?? '') === 'fullhd') {
                $height = $plan['ratio'] === '9:16' ? 1920 : 1080;
            }
            $burn = ($project->options['caption'] ?? 'burned_and_srt') === 'burned_and_srt' ? '1' : '0';
            $hfOpt = $project->options['artwork']['hyperframes'] ?? null;
            $hyperframes = is_array($hfOpt) ? ($hfOpt['enabled'] ?? true) !== false : (bool) $hfOpt;
            $hasLayers = is_array($hfOpt) && ! empty($hfOpt['scenes']) && is_array($hfOpt['scenes']);
            $preferRemotion = $hasLayers && (string) ($project->options['artwork']['renderer'] ?? 'hyperframes') === 'remotion';
            $rendered = false;
            if ($preferRemotion) {
                $remotion = app(RemotionRenderer::class);
                $avail = $remotion->available();
                if ($avail['available']) {
                    $this->setStage('rendering', 35, 'Merender animasi 2D Remotion (React→MP4)… 0%', ['prev' => 0]);
                    try {
                        $remotion->render($project, $this->work, $plan,
                            function (array $ev): void {
                                $this->assertNotCancelled();
                                HeavySlot::refresh($this->lockKey);
                                if (($ev['sub'] ?? '') === 'remotion') {
                                    $pct = 35 + (int) floor(45 * min(1.0, ((float) ($ev['done'] ?? 0)) / max(1.0, (float) ($ev['total'] ?? 100))));
                                    $this->updateProgress('rendering', $pct, (string) ($ev['message'] ?? 'Merender animasi 2D Remotion…'));
                                }
                            });
                        HeavySlot::refresh($this->lockKey);
                        $this->event('info', 'Remotion selesai: artwork.mp4 + remotion_props.json siap.');
                        $rendered = true;
                    } catch (\Throwable $e) {
                        $this->event('warning', 'Remotion gagal, beralih ke HyperFrames: '.mb_substr($e->getMessage(), 0, 200));
                    }
                } else {
                    $this->event('warning', 'Remotion tidak tersedia, beralih ke HyperFrames: '.($avail['reason'] ?? '-'));
                }
            }
            if (! $rendered && $hyperframes) {
                $this->setStage('rendering', 35, 'Merender animasi 2D HyperFrames (HTML→MP4)… 0%', ['prev' => 0]);
                app(HyperFramesRenderer::class)->render($project, $this->work, $plan,
                    function (array $ev): void {
                        $this->assertNotCancelled();
                        HeavySlot::refresh($this->lockKey);
                        if (($ev['sub'] ?? '') === 'hyperframes') {
                            $pct = 35 + (int) floor(45 * min(1.0, ((float) ($ev['done'] ?? 0)) / max(1.0, (float) ($ev['total'] ?? 100))));
                            $this->updateProgress('rendering', $pct, (string) ($ev['message'] ?? 'Merender animasi 2D HyperFrames…'));
                        }
                    });
                HeavySlot::refresh($this->lockKey);
                $this->event('info', 'HyperFrames selesai: artwork.mp4 + hyperframes.zip siap.');
            } elseif (! $rendered) {
                $this->runStage(['final', $this->work, '--height='.$height, '--chunk=36'], 7200, 'rendering',
                    function (array $ev) use ($totalFrames, $fullMotion): void {
                        if (($ev['stage'] ?? '') === 'rendering' && isset($ev['done'])) {
                            $done = (int) $ev['done'];
                            $tot = max(1, (int) ($ev['total'] ?? $totalFrames));
                            $ratio = min(1.0, $done / $tot);
                            if ($fullMotion) {
                                if (($ev['sub'] ?? '') === 'lipsync') {
                                    $pct = 55 + (int) floor(30 * $ratio);
                                    $this->updateProgress('rendering', $pct, 'Sinkronisasi gerak mulut (lip sync) & merender video… '.$done.'/'.$tot);
                                } else {
                                    $pct = 30 + (int) floor(25 * $ratio);
                                    $this->updateProgress('rendering', $pct, 'Merakit klip Full Motion AI… '.$done.'/'.$tot);
                                }
                            } else {
                                $pct = 30 + (int) floor(55 * $ratio);
                                $this->updateProgress('rendering', $pct, 'Merender frame '.$done.'/'.$tot);
                            }
                        }
                    });
            }
            $this->timings['rendering'] = round(microtime(true) - $t0, 2);
            $this->assertNotCancelled();
            $this->setStage('mixing', 87, 'Menggabungkan audio, BGM, subtitle & video (FFmpeg)…');

            // ---------------------------------------------------------- MIX + QA
            $t0 = microtime(true);
            $this->runStage(['mix', $this->work, '--height='.$height, '--burn='.$burn], 1800, 'mixing', null);
            $this->timings['mixing'] = round(microtime(true) - $t0, 2);
            $this->assertNotCancelled();
            $verified = $this->readJson($this->work.'/verified.json', []);
            if (empty($verified['ok'])) {
                throw new \RuntimeException('Verifikasi video gagal (verified.json).');
            }
            $qa = $this->readJson($this->work.'/qa_status.json', []);
            if (($qa['status'] ?? '') === 'GAGAL' && ! empty($project->options['artwork'])) {
                $failed = collect($qa['checks'] ?? [])->where('ok', false)->pluck('id')->implode(', ');
                throw new \RuntimeException('QC gate menahan export: '.($failed ?: 'pemeriksaan visual gagal').' — kirim ulang adegan terdampak.');
            }
            $analysis = $this->readJson($this->work.'/nonu_analysis.json', []);
            $voice = $this->readJson($this->work.'/voice.json', []);

            // ---------------------------------------------------------- SIMPAN ANALISIS KE SCENE
            $this->persistAnalysis($project, $analysis, $plan);

            // ---------------------------------------------------------- BUNDLE + SELESAI
            $this->setStage('packaging', 97, 'Membuat bundle & laporan…');
            $this->buildBundle($project, $this->work);
            $this->cleanupTemps();
            $this->timings['total'] = round(microtime(true) - $this->startedAt, 1);
            $settings = $project->fresh()->settings ?? [];
            $settings['verified'] = $verified;
            $settings['qa'] = $qa;
            $settings['analysis'] = $analysis;
            $settings['voice'] = ['sources' => $plan['voice']['sources'] ?? [], 'lines' => $plan['voice']['lines'] ?? 0];
            $settings['timings'] = $this->timings;
            $settings['exports_ready'] = true;
            $project->update([
                'status' => 'completed', 'stage' => 'completed', 'progress' => 100,
                'message' => 'Video selesai!', 'output_mp4_path' => NonuStorage::workRel($project->id).'/video.mp4',
                'settings' => $settings,
            ]);
            $this->event('completed', sprintf('Selesai: %d frame, %dx%d, %.1f dtk.', $verified['frames'] ?? 0, $verified['width'] ?? 0, $verified['height'] ?? 0, ($verified['duration_ms'] ?? 0) / 1000));
        } catch (CancelledException $e) {
            // status sudah diubah menjadi draft oleh manager cancel
        } catch (\Throwable $e) {
            $fresh = VideoProject::query()->find($project->id);
            if ($fresh && in_array($fresh->status, ['processing', 'rendering_kaggle'], true)) {
                $fresh->update(['status' => 'failed', 'stage' => 'failed', 'message' => 'Gagal: '.mb_substr($e->getMessage(), 0, 280)]);
            }
            $this->logError($project->id, $e);
        } finally {
            HeavySlot::release($this->lockKey);
        }
    }

    /** @return array<string,mixed> */
    private function buildEngineInput(VideoProject $project): array
    {
        $vault = app(CharacterVault::class);
        $scenes = $project->scenes()->with('characters')->get();
        $castSpecs = [];
        $charMap = [];
        foreach ($scenes as $scene) {
            foreach ($scene->characters as $c) {
                if (! isset($charMap[$c->id])) {
                    $spec = $vault->engineSpec($c, $project->visual_style);
                    $charMap[$c->id] = $spec;
                    $castSpecs[] = $spec;
                }
            }
        }
        $settings = $project->settings ?? [];
        $settings['characters'] = array_map(fn ($s) => [
            'character_id' => $s['character_id'], 'engine_id' => $s['id'], 'label' => $s['label'],
            'name' => $s['name'], 'voice' => $s['voice'], 'pitch' => $s['pitch'], 'speed' => $s['speed'],
            'age' => $s['age'], 'gender' => $s['gender'], 'style_type' => $s['style_type'],
            'shirt' => $s['shirt'], 'skin' => $s['skin'] ?? null,
        ], $castSpecs);
        $project->update(['settings' => $settings]);

        $sceneRows = [];
        foreach ($scenes as $scene) {
            $castIds = [];
            $actionEmotion = null;
            foreach ($scene->characters as $c) {
                $castIds[] = $charMap[$c->id]['id'] ?? null;
                $actionEmotion = $actionEmotion ?: ($c->pivot->action_emotion ?? null);
            }
            $castIds = array_values(array_filter($castIds));
            $illAbs = null;
            if ($scene->illustration_image_path) {
                $ill = NonuStorage::abs($scene->illustration_image_path);
                if (is_file($ill)) {
                    $illAbs = $ill;
                }
            }
            $sceneRows[] = [
                'scene_order' => $scene->scene_order,
                'recording' => ! empty($scene->parsed_scene_prompt['recording']) ? NonuStorage::abs($scene->parsed_scene_prompt['recording']) : null,
                'direction' => $scene->parsed_scene_prompt['direction'] ?? [],
                'vision' => $scene->parsed_scene_prompt['vision'] ?? null,
                'narration_text' => $scene->narration_text,
                'duration_sec' => (float) $scene->duration_sec,
                'action_emotion' => $actionEmotion ?: ($scene->parsed_scene_prompt['action_emotion'] ?? 'berbicara dan bereaksi'),
                'character_ids' => $castIds,
                'illustration_path' => $illAbs,
            ];
        }

        return [
            'project' => [
                'id' => $project->id, 'title' => $project->title, 'visual_style' => $project->visual_style,
                'narrative_raw' => $project->narrative_raw, 'options' => $project->options ?? [],
            ],
            'characters' => $castSpecs,
            'scenes' => $sceneRows,
        ];
    }

    /** Spesifikasi payload Laravel → Kaggle (GPU) untuk Fase 2; tidak dikirim bila KAGGLE_ENABLED=false. */
    private function kagglePayload(VideoProject $project, array $engineInput): array
    {
        return [
            'version' => 'nonu-v2.0', 'project_id' => $project->id, 'visual_style' => $project->visual_style,
            'fps' => 30, 'width' => 720, 'height' => 1280, 'renderer' => 'vg61-blender-cpu-or-gpu',
            'storyboard' => $engineInput['scenes'], 'characters' => $engineInput['characters'],
            'options' => $project->options ?? [],
            'illustrations' => array_values(array_filter(array_map(fn ($s) => $s['illustration_path'] ? basename($s['illustration_path']) : null, $engineInput['scenes']))),
            'dataset_assets' => '/kaggle/input/nonu-assets/tools/v61',
            'notebook' => (string) config('animation.kaggle.notebook', 'nonu-render-v2'),
            'notes' => 'Bila KAGGLE_ENABLED=true dan kredensial tersedia, payload ini menjadi kontrak kirim ke notebook; saat ini jalur lokal CPU adalah default.',
        ];
    }

    private function persistAnalysis(VideoProject $project, array $analysis, array $plan): void
    {
        $byOrder = [];
        foreach (($analysis['scenes'] ?? []) as $row) {
            $byOrder[(int) ($row['scene_order'] ?? 0)] = $row;
        }
        foreach ($project->scenes()->get() as $scene) {
            $row = $byOrder[(int) $scene->scene_order] ?? null;
            $parsed = $scene->parsed_scene_prompt ?? [];
            $parsed['illustration'] = ! empty($scene->illustration_image_path);
            if ($row) {
                $parsed['analysis_status'] = 'done';
                $parsed['analysis'] = $row['analysis'] ?? null;
                $parsed['set'] = $row['set'] ?? null;
                $parsed['light'] = $row['light'] ?? null;
                $parsed['camera'] = $row['camera'] ?? null;
                $parsed['speech'] = $row['speech'] ?? [];
                $parsed['palette_override'] = $row['palette_override'] ?? null;
                $parsed['blocking'] = $row['blocking'] ?? null;
                $parsed['action_emotion'] = $row['action_emotion'] ?? ($parsed['action_emotion'] ?? null);
                $parsed['illustration_used'] = ! empty($row['analysis']) && empty($row['analysis']['error']);
                $parsed['fallback_latar'] = empty($row['analysis']);
            } else {
                $parsed['analysis_status'] = 'skipped';
            }
            $updates = ['parsed_scene_prompt' => $parsed];
            $timed = collect($plan['shots'])->firstWhere('scene_order', $scene->scene_order);
            if ($timed) {
                $updates['duration_sec'] = $timed['ms'] / 1000;
                $parsed['speech'] = $timed['speech'] ?? [];
                if ($scene->narration_text === '[Transkripsi otomatis]' && ! empty($parsed['speech'][0]['words'])) {
                    $line = $parsed['speech'][0];
                    $name = collect($plan['cast'])->firstWhere('id', $line['speaker'])['name'] ?? 'Narator';
                    $updates['narration_text'] = $name.': '.$line['words'];
                    $parsed['narration_text'] = $updates['narration_text'];
                }
                $updates['parsed_scene_prompt'] = $parsed;
            }
            $scene->update($updates);
        }
    }

    private function buildBundle(VideoProject $project, string $work): void
    {
        $bundle = $work.'/bundle.zip';
        $zip = new ZipArchive;
        if ($zip->open($bundle, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Paket ekspor tidak dapat dibuka.');
        }
        if (isset($project->options['artwork'])) {
            $zip->addFromString('prompt.txt', $project->options['artwork']['script']);
            foreach ($project->scenes()->with('characters')->get()->pluck('characters')->flatten()->unique('id') as $actor) {
                if (! empty($actor->appearance['reference_ids']) && $actor->user_id === $project->user_id && is_file(NonuStorage::abs($actor->asset_path))) {
                    $zip->addFile(NonuStorage::abs($actor->asset_path), 'characters/'.Str::slug($actor->name).'-'.substr($actor->id, -6).'.'.pathinfo($actor->asset_path, PATHINFO_EXTENSION));
                }
            }
        }
        $history = [];
        $version = $project;
        while ($version && ! isset($history[$version->id])) {
            $history[$version->id] = $version->only(['id', 'title', 'created_at', 'narrative_raw']);
            $parent = $version->options['parent_id'] ?? null;
            $version = $parent ? VideoProject::where('user_id', $project->user_id)->find($parent) : null;
        }
        $scenes = $project->scenes()->orderBy('scene_order')->get();
        $script = $project->title."\n\n".$project->narrative_raw."\n";
        foreach ($scenes as $scene) {
            $script .= "\nAdegan ".$scene->scene_order.' · '.$scene->duration_sec." detik\n";
            $script .= ($scene->parsed_scene_prompt['action_emotion'] ?? '')."\n".$scene->narration_text."\n";
        }
        $zip->addFromString('naskah.txt', $script);
        $zip->addFromString('riwayat.json', json_encode(array_reverse(array_values($history)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $assets = json_decode((string) file_get_contents($work.'/provenance.json'), true)['assets'] ?? [];
        $zip->addFromString('aset.json', json_encode($assets, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $zip->addFromString('storyboard.json', json_encode(['title' => $project->title, 'story' => $project->narrative_raw, 'options' => $project->options, 'characters' => $project->fresh()->settings['characters'], 'scenes' => $project->scenes()->get(['scene_order', 'narration_text', 'parsed_scene_prompt', 'duration_sec'])], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        foreach (glob($work.'/assets/*.wav') ?: [] as $asset) {
            $zip->addFile($asset, 'assets/'.basename($asset));
        }
        foreach (glob($work.'/scene-*.mp4') ?: [] as $clip) {
            $zip->addFile($clip, 'scenes/'.basename($clip));
        }
        $files = ['video.mp4', 'clean.mp4', 'no_music.mp4', 'poster.png', 'teks.srt', 'subs.ass', 'title.ass', 'plan.json', 'voice.json',
            'nonu_analysis.json', 'kaggle_payload.json', 'verified.json', 'mix_report.json', 'render_report.json',
            'provenance.json', 'qa_status.json', 'lipsync.json', 'cuts.json', 'visual_qc.json', 'hyperframes.zip', 'remotion_props.json', 'narrator_stem.wav', 'actor_stem.wav',
            'dialog_stem.wav', 'sfx_stem.wav', 'ambience_stem.wav', 'music_stem.wav'];
        foreach ($files as $f) {
            if (is_file($work.'/'.$f)) {
                $zip->addFile($work.'/'.$f, $f);
            }
        }
        foreach (glob($work.'/character-*.wav') ?: [] as $stem) {
            $zip->addFile($stem, 'voices/'.basename($stem));
        }
        foreach (glob($work.'/dialogue/*.wav') ?: [] as $w) {
            $zip->addFile($w, 'dialogue/'.basename($w));
        }
        foreach ($project->scenes()->get() as $scene) {
            if ($scene->illustration_image_path) {
                $abs = NonuStorage::abs($scene->illustration_image_path);
                if (is_file($abs)) {
                    $zip->addFile($abs, sprintf('illustrations/scene_%02d.%s', $scene->scene_order, pathinfo($abs, PATHINFO_EXTENSION) ?: 'png'));
                }
            }
        }
        if (! $zip->close()) {
            throw new \RuntimeException('Paket ekspor gagal disimpan.');
        }
    }

    private function cleanupTemps(): void
    {
        AnimationStorage::removeTree($this->work.'/frames');
        foreach (['speech_inputs.json', 'motion.json', 'artwork.mp4', 'studio.bin', 'scene.blend', 'build.log', 'audio_norm_src.wav', 'reuse.json'] as $f) {
            @unlink($this->work.'/'.$f);
        }
    }

    private function runStage(array $args, int $timeout, string $stage, ?callable $onEvent = null): array
    {
        $cmd = PythonBridge::cmd($args);
        $process = new Process($cmd, AnimationStorage::toolsDir());
        if ($args[0] === 'final') {
            $process->setEnv(['NONU_FRAME_CACHE' => NonuStorage::abs('nonu/frame-cache/'.$this->project->user_id)]);
        }
        $process->setTimeout($timeout);
        $process->start();
        $buffer = '';
        $last = null;
        $errTail = '';
        $beat = 0.0;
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
                    $buffer .= $process->getIncrementalOutput();
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $consume(substr($buffer, 0, $pos));
                        $buffer = substr($buffer, $pos + 1);
                    }
                    if (trim($buffer) !== '') {
                        $consume($buffer);
                    }
                    break;
                }
                if (microtime(true) - $beat > 0.45) {
                    $this->assertNotCancelled();
                    HeavySlot::refresh($this->lockKey);
                    $beat = microtime(true);
                }
                usleep(60000);
            }
        } finally {
            if ($process->isRunning()) {
                $process->stop(2);
            }
        }
        $exit = $process->getExitCode();
        if (is_array($last) && (($last['status'] ?? '') === 'failed')) {
            throw new \RuntimeException((string) ($last['error'] ?? ('tahap '.$stage.' gagal')));
        }
        if ($exit !== 0) {
            throw new \RuntimeException('tahap '.$stage.' keluar kode '.$exit.': '.mb_substr(trim($errTail), 0, 240));
        }

        return $last ?? [];
    }

    private function assertNotCancelled(): void
    {
        $p = VideoProject::query()->find($this->project->id);
        if (! $p) {
            throw new CancelledException('Proyek dihapus.');
        }
        $cancel = ! empty(($p->settings ?? [])['cancel_requested']) || ! in_array($p->status, ['processing', 'rendering_kaggle'], true);
        if ($cancel) {
            throw new CancelledException('Dibatalkan pengguna.');
        }
        $this->project = $p;
    }

    private function setStage(string $stage, int $progress, string $message, array $extra = []): void
    {
        $this->project->update(array_merge(['stage' => $stage, 'progress' => $progress, 'message' => $message], $extra));
    }

    private function updateProgress(string $stage, int $progress, string $message): void
    {
        VideoProject::query()->whereKey($this->project->id)->update([
            'stage' => $stage, 'progress' => $progress, 'message' => $message, 'updated_at' => now(),
        ]);
    }

    private function event(string $level, string $message): void
    {
        $settings = $this->project->fresh()->settings ?? [];
        $log = $settings['events'] ?? [];
        $log[] = ['at' => now()->toIso8601String(), 'level' => $level, 'message' => mb_substr($message, 0, 300)];
        $settings['events'] = array_slice($log, -30);
        $this->project->update(['settings' => $settings]);
    }

    private function logError(string $projectId, \Throwable $e): void
    {
        try {
            Log::error('NONU pipeline gagal: '.$e->getMessage(), ['project' => $projectId, 'exception' => get_class($e)]);
        } catch (\Throwable) {
        }
    }

    private function readJson(string $path, mixed $default = null): mixed
    {
        if (! is_file($path)) {
            return $default;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return $data ?? $default;
    }

    public static function frameBounds(array $plan): array
    {
        $fps = (int) ($plan['fps'] ?? 30);
        $bounds = [0];
        $cum = 0;
        foreach (($plan['shots'] ?? []) as $shot) {
            $cum += (int) ($shot['ms'] ?? 0);
            $b = (int) round($cum * $fps / 1000.0);
            if ($b <= end($bounds)) {
                $b = end($bounds) + 1;
            }
            $bounds[] = $b;
        }

        return $bounds;
    }
}
