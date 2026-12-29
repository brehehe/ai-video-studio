<?php

namespace App\Services\Nonu;

use App\Models\RenderJob;
use App\Models\VideoProject;
use Illuminate\Support\Facades\File;
use RuntimeException;

/** Orkestrasi Full Motion untuk GPU worker eksternal (HuggingFace Space / Google Colab) via pull queue. */
class ExternalMotion
{
    public const MODEL = 'Lightricks/LTX-Video';
    public const REVISION = '8984fa25007f376c1a299016d0957a37a2f797bb';

    public function __construct(private GpuProviderManager $providers) {}

    private function lockText(array $art): string
    {
        $lock = is_array($art['position_lock'] ?? null) ? $art['position_lock'] : [];
        $parts = [];
        foreach ($lock as $who => $side) {
            $label = match ($side) {
                'left' => 'always on the LEFT side of the frame',
                'right' => 'always on the RIGHT side of the frame',
                'center', 'center_back' => 'always in the CENTER behind the cart',
                default => null,
            };
            if ($label) {
                $parts[] = $who.' '.$label;
            }
        }

        return $parts === [] ? '' : 'LOCKED SCREEN POSITIONS for the entire shot: '.implode('; ', $parts).'. Never swap left and right sides, never mirror the layout, never cross over. ';
    }

    public function advance(VideoProject $project): bool
    {
        $base = NonuStorage::projectAbs($project->id).'/external';
        NonuStorage::ensureDir($base);
        $statePath = $base.'/state.json';
        $state = is_file($statePath) ? (json_decode((string) file_get_contents($statePath), true) ?: []) : [];
        $phase = $state['phase'] ?? 'new';
        if ($phase === 'ready') {
            return true;
        }
        $art = $project->options['artwork'] ?? [];
        $kaggleDir = NonuStorage::projectAbs($project->id).'/kaggle';
        $save = function (array $next) use (&$state, $statePath): void {
            $state = $next;
            File::replace($statePath, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        };

        if ($phase === 'new') {
            $opt = strtolower((string) ($art['gpu_provider'] ?? 'auto'));
            if (in_array($opt, ['hf_space', 'colab'], true)) {
                $provider = $opt;
            } else {
                $provider = $this->providers->externalProvider();
            }
            $reused = app(KaggleMotion::class)->reuse($project, $kaggleDir);
            $total = $project->scenes->count();
            if (count($reused) === $total) {
                $save(['phase' => 'ready', 'provider' => $provider, 'reused' => $reused]);

                return true;
            }
            $lockText = $this->lockText($art);
            $jobIds = [];
            $scenes = $project->scenes->sortBy('scene_order')->values();
            foreach ($scenes as $i => $scene) {
                if (isset($reused[$i])) {
                    continue;
                }
                $duration = (float) $scene->duration_sec;
                $frames = 8 * max(4, min(20, (int) round($duration * 1.5))) + 1;
                $take = $art['motion_takes'][$i] ?? [];
                if (is_array($take) && isset($take['frames'])) {
                    $frames = (int) $take['frames'];
                }
                $seed = is_array($take) && isset($take['seed']) ? (int) $take['seed'] : 63100 + $i + 1;
                $prompt = $lockText.($art['motion_prompts'][$i] ?? '');
                $cont = is_string($art['motion_prompt_continues'][$i] ?? null) ? trim((string) $art['motion_prompt_continues'][$i]) : '';
                if ($cont !== '') {
                    $cont = $lockText.mb_substr($cont, 0, 1200);
                }
                $payload = [
                    'project_id' => $project->id, 'scene_id' => $scene->id, 'scene_order' => $i + 1,
                    'duration_sec' => $duration, 'expected_frames' => $frames, 'seed' => $seed,
                    'steps' => max(20, min(44, (int) ($art['motion_steps'] ?? 36))),
                    'resolution' => $art['motion_resolution'] ?? 'high',
                    'aspect_ratio' => $project->options['ratio'] ?? '9:16',
                    'model' => self::MODEL, 'revision' => self::REVISION, 'engine' => 'ltx',
                    'prompt' => mb_substr($prompt, 0, 1400),
                    'prompt_continue' => $cont !== '' ? $cont : null,
                    'output_filename' => 'motion_'.($i + 1).'.mp4',
                    'image_path' => '/api/worker/scenes/'.$scene->id.'/image',
                ];
                $job = RenderJob::where('project_id', $project->id)->where('scene_id', $scene->id)->where('stage', 'motion_generation')->first();
                if ($job && $job->status === 'completed' && $job->result_path && is_file($job->result_path)) {
                    $jobIds[$i] = $job->id;
                    continue;
                }
                if (! $job) {
                    $job = RenderJob::create(['project_id' => $project->id, 'scene_id' => $scene->id,
                        'scene_order' => $i + 1, 'stage' => 'motion_generation', 'target_worker' => $provider,
                        'status' => 'queued', 'payload' => $payload, 'max_attempts' => 3]);
                } else {
                    $job->update(['target_worker' => $provider, 'status' => 'queued', 'payload' => $payload,
                        'worker_id' => null, 'lease_until' => null, 'error_message' => null]);
                }
                $jobIds[$i] = $job->id;
            }
            $save(['phase' => 'jobs', 'provider' => $provider, 'job_ids' => $jobIds, 'reused' => $reused, 'created' => time()]);
            $project->update(['message' => 'Mengantrekan '.(count($jobIds) - count(array_intersect_key($jobIds, $reused))).' adegan ke worker '.$provider.'; menunggu worker mengambil job…']);

            return false;
        }

        if ($phase === 'jobs') {
            $provider = (string) ($state['provider'] ?? 'colab');
            $jobIds = (array) ($state['job_ids'] ?? []);
            $jobs = RenderJob::whereIn('id', array_values($jobIds))->get()->keyBy('id');
            $total = count($jobIds);
            $done = 0;
            foreach ($jobs as $job) {
                if ($job->status === 'completed') {
                    $done++;
                } elseif ($job->status === 'failed') {
                    throw new RuntimeException('Worker '.$provider.' gagal pada adegan '.$job->scene_order.': '.($job->error_message ?: 'tanpa keterangan'));
                }
            }
            if ($total > 0 && $done === $total) {
                $clips = [];
                foreach ($project->scenes->sortBy('scene_order')->values() as $i => $scene) {
                    if (isset($state['reused'][$i])) {
                        $clips[$i] = $state['reused'][$i] + ['reused' => true];
                        continue;
                    }
                    $jid = $jobIds[$i] ?? null;
                    $job = $jid ? ($jobs[$jid] ?? null) : null;
                    if (! $job || ! $job->result_path || ! is_file($job->result_path)) {
                        throw new RuntimeException('Klip hasil worker belum lengkap untuk adegan '.($i + 1).'.');
                    }
                    $res = $job->result ?? [];
                    $clips[$i] = ['name' => 'motion_'.($i + 1).'.mp4', 'frames' => (int) ($job->payload['expected_frames'] ?? 0),
                        'seed' => $job->payload['seed'] ?? null, 'width' => $res['width'] ?? null, 'height' => $res['height'] ?? null,
                        'fallback' => false, 'provider' => $provider];
                }
                ksort($clips);
                $primary = ($art['motion_resolution'] ?? 'high') === 'standard' ? [384, 672] : [512, 896];
                $meta = ['gpu' => 'external:'.$provider, 'model' => self::MODEL, 'revision' => self::REVISION,
                    'requested_resolution' => $art['motion_resolution'] ?? 'high', 'primary' => $primary,
                    'steps' => max(20, min(44, (int) ($art['motion_steps'] ?? 36))),
                    'clips' => array_values($clips), 'seconds' => 0];
                NonuStorage::ensureDir($kaggleDir.'/clips');
                File::replace($kaggleDir.'/clips/motion_result.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                $save(['phase' => 'ready', 'provider' => $provider, 'job_ids' => $jobIds, 'reused' => $state['reused'] ?? []]);

                return true;
            }
            $elapsed = time() - (int) ($state['created'] ?? time());
            $maxWait = (int) config('services.worker.max_wait_seconds', 7200);
            if ($elapsed > $maxWait) {
                throw new RuntimeException('Batas tunggu worker '.$provider.' terlewati ('.round($elapsed / 60).' menit).');
            }
            $project->update(['message' => 'Menunggu worker '.$provider.' mengambil/menyelesaikan adegan (' . $done.'/'.$total.' selesai) · '.floor($elapsed / 60).' menit']);

            return false;
        }

        throw new RuntimeException('State worker eksternal tidak dikenal.');
    }
}
