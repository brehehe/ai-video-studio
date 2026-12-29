<?php

namespace App\Services\Nonu;

use App\Models\VideoProject;
use App\Services\Animation\AnimationStorage;
use App\Services\Animation\KaggleQuota;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

class KaggleMotion
{
    public function __construct(private KaggleQuota $quota) {}

    public function availability(): array
    {
        $cfg = config('animation.kaggle');
        $state = $this->quota->state();
        $seconds = min(4800, $cfg['max_seconds_per_run'], $state['remaining_seconds'] - $state['reserve_seconds']);
        $reason = match (true) {
            ! $state['enabled'] => 'Kaggle dimatikan di konfigurasi studio.',
            ! $cfg['username'] || ! $cfg['key'] || ! is_executable($cfg['cli']) => 'Periksa kredensial dan CLI Kaggle di server.',
            $state['in_cooldown'] || $seconds < 120 => 'Sisa kuota GPU studio belum cukup.',
            default => null,
        };

        return ['available' => $reason === null, 'reason' => $reason, 'seconds' => max(0, $seconds)];
    }

    /** One step per queue job. Never send raw process output to a browser or log. */
    protected function cli(string $dir, array $args): string
    {
        $cfg = config('animation.kaggle');
        $token = str_starts_with($cfg['key'], 'KGAT_');
        $process = new Process([$cfg['cli'], ...$args], $dir, [
            'HOME' => $dir, 'KAGGLE_CONFIG_DIR' => $dir.'/.kaggle',
            'KAGGLE_USERNAME' => $cfg['username'], 'KAGGLE_API_TOKEN' => $token ? $cfg['key'] : false,
            'KAGGLE_KEY' => $token ? false : $cfg['key'],
        ]);
        $process->setTimeout(420);
        try {
            $process->run();
        } catch (\Throwable) {
            throw new RuntimeException('Koneksi ke Kaggle terputus. Silakan render ulang.');
        }
        $result = $process->getOutput().$process->getErrorOutput();
        if (! $process->isSuccessful() || preg_match('/(?:creation error|failed to create|error creating|kernel push error)/i', $result)) {
            $cause = match (true) {
                (bool) preg_match('/quota|resource exhausted|too many requests/i', $result) => 'Periksa kuota GPU dan batas permintaan.',
                (bool) preg_match('/401|403|forbidden|unauthorized/i', $result) => 'Periksa izin akun dan token.',
                default => 'Periksa koneksi dan status akun Kaggle.',
            };
            throw new RuntimeException('Kaggle gagal saat '.$args[0].' '.$args[1].'. '.$cause);
        }

        return trim($result);
    }

    /** Reuse verified clips from the nearest completed ancestor per scene. */
    public function reuse(VideoProject $project, string $dir): array
    {
        $cursor = $project->options['parent_id'] ?? null;
        $candidates = [];
        $seen = [];
        while ($cursor && ! isset($seen[$cursor]) && count($seen) < 12) {
            $seen[$cursor] = true;
            $ancestor = VideoProject::with('scenes')->where('user_id', $project->user_id)->find($cursor);
            if (! $ancestor) {
                break;
            }
            if ($ancestor->status === 'completed' && ! empty($ancestor->options['artwork']['full_motion'])
                && ($ancestor->options['ratio'] ?? null) === ($project->options['ratio'] ?? null)
                && ($ancestor->options['artwork']['motion_resolution'] ?? 'standard') === ($project->options['artwork']['motion_resolution'] ?? 'high')) {
                $source = NonuStorage::projectAbs($ancestor->id).'/kaggle/clips';
                if (is_file($source.'/motion_result.json')) {
                    $candidates[] = [$ancestor, $source, File::json($source.'/motion_result.json')];
                }
            }
            $cursor = $ancestor->options['parent_id'] ?? null;
        }
        if ($candidates === []) {
            return [];
        }
        $clips = [];
        $metaBase = null;
        foreach ($project->scenes as $i => $scene) {
            $file = 'motion_'.($i + 1).'.mp4';
            $sceneOrder = (int) ($scene->scene_order ?: $i + 1);
            foreach ($candidates as [$ancestor, $source, $info]) {
                $previous = $ancestor->scenes->firstWhere('scene_order', $sceneOrder) ?? ($ancestor->scenes[$i] ?? null);
                $clip = collect($info['clips'] ?? [])->firstWhere('name', $file);
                if (! $previous || ! is_array($clip)) {
                    continue;
                }
                $prevIndex = max(0, $sceneOrder - 1);
                if ((float) $scene->duration_sec !== (float) $previous->duration_sec
                    || $scene->illustration_image_path !== $previous->illustration_image_path
                    || ($project->options['artwork']['motion_takes'][$i] ?? null) != ($ancestor->options['artwork']['motion_takes'][$prevIndex] ?? null)
                    || ($project->options['artwork']['motion_prompts'][$i] ?? null) !== ($ancestor->options['artwork']['motion_prompts'][$prevIndex] ?? null)
                    || ! is_file($source.'/'.$file)) {
                    continue;
                }
                File::ensureDirectoryExists($dir.'/clips', 0700);
                if (File::copy($source.'/'.$file, $dir.'/clips/'.$file)) {
                    $clips[$i] = $clip + ['reused' => true];
                    if ($metaBase === null) {
                        $metaBase = $info;
                    }
                }
                break;
            }
        }
        if (count($clips) === $project->scenes->count() && is_array($metaBase)) {
            ksort($clips);
            $metaBase['clips'] = array_values($clips);
            $metaBase['seconds'] = 0;
            File::replace($dir.'/clips/motion_result.json', json_encode($metaBase, JSON_THROW_ON_ERROR));
        }

        return $clips;
    }

    private function stage(VideoProject $project, string $dir, string $slug, array $reused): void
    {
        $owner = config('animation.kaggle.username');
        $dataset = "$owner/nonu-motion-$slug";
        File::deleteDirectory($dir.'/input');
        File::ensureDirectoryExists($dir.'/input', 0700);
        File::ensureDirectoryExists($dir.'/kernel', 0700);
        $items = [];
        $lock = is_array($project->options['artwork']['position_lock'] ?? null) ? $project->options['artwork']['position_lock'] : [];
        $lockText = '';
        if ($lock !== []) {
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
            if ($parts !== []) {
                $lockText = 'LOCKED SCREEN POSITIONS for the entire shot: '.implode('; ', $parts).'. Never swap left and right sides, never mirror the layout, never cross over. ';
            }
        }
        foreach ($project->scenes as $i => $scene) {
            if (isset($reused[$i])) {
                continue;
            }
            $file = 'scene_'.($i + 1).'.png';
            $source = NonuStorage::abs((string) $scene->illustration_image_path);
            if (! is_file($source) || ! ($image = imagecreatefromstring(File::get($source)))) {
                throw new RuntimeException('Ilustrasi adegan '.($i + 1).' tidak dapat dibuka.');
            }
            // Re-encode pixels only, excluding EXIF and other private metadata.
            imagepng($image, $dir.'/input/'.$file);
            unset($image);
            $prompt = $lockText.($project->options['artwork']['motion_prompts'][$i] ?? '');
            $continuePrompt = $project->options['artwork']['motion_prompt_continues'][$i] ?? null;
            if (is_string($continuePrompt) && trim($continuePrompt) !== '') {
                $continuePrompt = $lockText.mb_substr(trim($continuePrompt), 0, 1200);
            } else {
                $continuePrompt = null;
            }
            $item = ['number' => $i + 1, 'file' => $file, 'duration' => $scene->duration_sec,
                'prompt' => mb_substr($prompt, 0, 1400), 'prompt_continue' => $continuePrompt]
                + ($project->options['artwork']['motion_takes'][$i] ?? []);
            $items[] = $item;
        }
        File::replace($dir.'/input/motion.json', json_encode([
            'job_id' => (string) \Illuminate\Support\Str::uuid(),
            'project_id' => $project->id,
            'enforce_full_motion' => true,
            'forbid_still_frames_on_dialogue' => true,
            'blocking_contract' => $lock,
            'ratio' => $project->options['ratio'],
            'resolution' => $project->options['artwork']['motion_resolution'] ?? 'high',
            'steps' => max(20, min(44, (int) ($project->options['artwork']['motion_steps'] ?? 36))),
            'scenes' => $items,
        ], JSON_THROW_ON_ERROR));
        File::replace($dir.'/input/dataset-metadata.json', json_encode(['id' => $dataset, 'title' => "Nonu Motion $slug", 'licenses' => [['name' => 'other']]]));
        $sources = [$dataset];
        $cacheDataset = trim((string) (config('animation.kaggle.cache_dataset') ?? ''));
        if ($cacheDataset !== '') {
            $sources[] = $cacheDataset;
        }
        File::replace($dir.'/kernel/kernel-metadata.json', json_encode([
            'id' => "$owner/nonu-gpu-$slug", 'title' => "Nonu GPU $slug", 'code_file' => 'motion.py',
            'language' => 'python', 'kernel_type' => 'script', 'is_private' => true, 'enable_gpu' => true,
            'enable_internet' => true, 'dataset_sources' => $sources,
        ]));
    }

    public function advance(VideoProject $project): bool
    {
        $dir = NonuStorage::projectAbs($project->id).'/kaggle';
        $path = $dir.'/state.json';
        $cfg = config('animation.kaggle');
        $state = is_file($path) ? File::json($path) : [];
        $phase = $state['phase'] ?? 'new';
        if ($phase === 'ready') {
            return true;
        }
        $slug = $state['slug'] ?? bin2hex(random_bytes(6));
        $kernel = $cfg['username'].'/nonu-gpu-'.$slug;
        $dataset = $cfg['username'].'/nonu-motion-'.$slug;
        $save = function (string $next) use (&$state, $path, $slug): void {
            $state['phase'] = $next;
            $state['slug'] = $slug;
            File::replace($path, json_encode($state, JSON_THROW_ON_ERROR));
        };
        if (in_array($phase, ['new', 'dataset', 'failed'], true)) {
            $limit = $this->availability();
            if (! $limit['available']) {
                throw new RuntimeException($limit['reason']);
            }
        }
        if ($phase === 'new') {
            $state['reused'] = $this->reuse($project, $dir);
            $totalScenes = $project->scenes->count();
            if (count($state['reused']) === $totalScenes) {
                $save('ready');

                return true;
            }
            if (count($state['reused']) > 0) {
                $project->update(['message' => 'Memakai ulang '.count($state['reused']).'/'.$totalScenes
                    .' adegan dari cache; '.( $totalScenes - count($state['reused']) ).' adegan dikirim ke GPU Kaggle…']);
            }
            $this->stage($project, $dir, $slug, $state['reused']);
            $this->cli($dir, ['datasets', 'create', '-p', $dir.'/input', '-q']);
            $state['created'] = time();
            $save('dataset');
            File::deleteDirectory($dir.'/input');

            return false;
        }
        if ($phase === 'dataset' || $phase === 'failed') {
            $result = $this->cli($dir, ['datasets', 'status', $dataset]);
            if (strtolower($result) !== 'ready') {
                if (time() - $state['created'] > 600 || preg_match('/fail|error/i', $result)) {
                    throw new RuntimeException('Dataset privat belum siap. Periksa status di Kaggle.');
                }

                return false;
            }
            File::copy(AnimationStorage::toolsDir().'/ltx_kernel.py', $dir.'/kernel/motion.py');
            $result = $this->cli($dir, ['kernels', 'push', '-p', $dir.'/kernel', '--accelerator', 'NvidiaTeslaT4', '-t', (string) $limit['seconds']]);
            if (! str_contains($result, 'successfully pushed')) {
                throw new RuntimeException('Pengiriman notebook GPU belum dikonfirmasi Kaggle.');
            }
            $state['submitted'] = time();
            unset($state['running']);
            $save('kernel');

            return false;
        }
        try {
            $result = $this->cli($dir, ['kernels', 'status', $kernel]);
        } catch (RuntimeException $error) {
            // Keep the existing submission during a transient API failure.
            $state['poll_errors'] = ($state['poll_errors'] ?? 0) + 1;
            $save('kernel');
            if ($state['poll_errors'] >= 5) {
                throw $error;
            }

            return false;
        }
        if (! empty($state['poll_errors'])) {
            unset($state['poll_errors']);
            $save('kernel');
        }
        if (preg_match('/\.(ERROR|FAILED|CANCELLED|CANCELED|CANCEL_ACKNOWLEDGED|CANCEL_REQUESTED)\b/i', $result)) {
            $save('failed');
            if (isset($state['running'])) {
                $this->quota->recordUsage(time() - $state['running']);
            }
            throw new RuntimeException("Full Motion AI gagal di Kaggle. Periksa log Nonu GPU $slug lalu render ulang.");
        }
        if (! preg_match('/\.COMPLETE(D)?\b/i', $result)) {
            $running = str_contains($result, '.RUNNING');
            if ($running && empty($state['running'])) {
                // Record when the GPU session actually starts, before checking
                // the queue-wait timeout. A long queue must not fail a kernel
                // that has just begun running.
                $state['running'] = time();
                $save('kernel');
            }
            $elapsed = time() - ($state['running'] ?? $state['submitted']);
            $timeout = isset($state['running']) ? $cfg['max_seconds_per_run'] + 300 : $cfg['max_wait_seconds'];
            if ($elapsed > $timeout) {
                throw new RuntimeException("Batas tunggu terlewati. Periksa Nonu GPU $slug di Kaggle.");
            }
            if ($project->fresh()?->status === 'rendering_kaggle') {
                $minutes = (int) floor($elapsed / 60);
                $duration = $minutes > 0 ? ' · '.$minutes.' menit' : '';
                $project->update(['progress' => $running ? 12 : 5, 'message' => ($running ? 'Kaggle GPU sedang membuat gerakan tiap adegan' : 'Menunggu giliran GPU Kaggle').$duration]);
            }

            return false;
        }
        File::ensureDirectoryExists($dir.'/clips', 0700);
        $this->cli($dir, ['kernels', 'output', $kernel, '-p', $dir.'/clips', '-q', '-o', '--file-pattern', '^motion_(?:[0-9]+\.mp4|result\.json)$']);
        if (! is_file($dir.'/clips/motion_result.json')) {
            throw new RuntimeException('Kaggle belum mengirim laporan klip. Coba render ulang untuk mengunduhnya.');
        }
        $info = File::json($dir.'/clips/motion_result.json');
        $reused = $state['reused'] ?? [];
        if (empty($info['gpu']) || count($info['clips'] ?? []) + count($reused) !== $project->scenes->count()) {
            throw new RuntimeException('Hasil GPU tidak lengkap.');
        }
        $generated = $info['clips'];
        $orderedClips = [];
        foreach ($project->scenes as $i => $scene) {
            $clip = $reused[$i] ?? array_shift($generated);
            $file = 'motion_'.($i + 1).'.mp4';
            $orderedClips[$i] = $clip;
            if (($clip['name'] ?? null) !== $file || ! is_file($dir.'/clips/'.$file)) {
                throw new RuntimeException('Klip GPU belum tersedia.');
            }
        }
        ksort($orderedClips);
        $info['clips'] = array_values($orderedClips);
        if (count($reused) > 0) {
            $info['reused_scene_count'] = count($reused);
        }
        File::replace($dir.'/clips/motion_result.json', json_encode($info, JSON_THROW_ON_ERROR));
        $save('ready');
        $this->quota->recordUsage(max(1, min((int) $info['seconds'], $cfg['max_seconds_per_run'])));

        return true;
    }
}
