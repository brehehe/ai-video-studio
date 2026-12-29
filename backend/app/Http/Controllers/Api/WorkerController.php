<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RunNonuProjectJob;
use App\Models\ProjectScene;
use App\Models\RenderJob;
use App\Services\Nonu\GpuProviderManager;
use App\Services\Nonu\NonuStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class WorkerController extends Controller
{
    private const PROVIDERS = ['kaggle', 'hf_space', 'colab'];

    public function providers(GpuProviderManager $providers): JsonResponse
    {
        return response()->json(['data' => $providers->statuses()]);
    }

    public function heartbeat(Request $request, GpuProviderManager $providers): JsonResponse
    {
        $data = $request->validate([
            'provider' => 'required|in:'.implode(',', self::PROVIDERS),
            'worker' => 'nullable|string|max:120',
            'gpu' => 'nullable|string|max:120', 'note' => 'nullable|string|max:300',
            'quota_remaining_sec' => 'nullable|integer|min:0',
        ]);
        $entry = ['provider' => $data['provider'], 'worker' => $data['worker'] ?? 'default',
            'gpu' => $data['gpu'] ?? null, 'note' => $data['note'] ?? null,
            'quota_remaining' => $data['quota_remaining_sec'] ?? null, 'at' => time()];
        $provider = $data['provider'];
        Cache::put("worker:heartbeat:{$provider}:".$entry['worker'], $entry, 700);
        Cache::put("worker:heartbeat:latest:{$provider}", $entry, 700);

        return response()->json(['ok' => true, 'server_time' => time(), 'worker' => $entry,
            'providers' => $providers->statuses()]);
    }

    public function nextJob(Request $request): JsonResponse
    {
        $provider = $request->query('provider') ?: $request->header('X-Worker-Provider');
        $worker = trim((string) ($request->query('worker') ?: $request->header('X-Worker-Id', ''))) ?: null;
        if ($provider !== null && ! in_array($provider, self::PROVIDERS, true)) {
            return response()->json(['message' => 'Provider tidak dikenal.'], 422);
        }
        // Kembalikan job yang lease-nya kedaluwarsa ke antrean.
        RenderJob::where('status', 'running')->whereNotNull('lease_until')->where('lease_until', '<', now())->get()
            ->each(function (RenderJob $job): void {
                if ($job->attempts >= $job->max_attempts) {
                    $job->update(['status' => 'failed', 'lease_until' => null, 'error_message' => 'Lease habis setelah '.$job->attempts.' percobaan.']);
                } else {
                    $job->update(['status' => 'queued', 'lease_until' => null, 'worker_id' => null, 'error_message' => 'Lease kedaluwarsa; dikembalikan ke antrean.']);
                }
            });

        $lease = max(60, (int) config('services.worker.lease_seconds', 1800));
        $job = DB::transaction(function () use ($provider, $worker, $lease) {
            $q = RenderJob::query()->where('status', 'queued')->where('stage', 'motion_generation');
            if ($provider) {
                $q->where('target_worker', $provider);
            }
            $job = $q->orderBy('created_at')->lockForUpdate()->first();
            if (! $job) {
                return null;
            }
            $job->update([
                'status' => 'running', 'worker_id' => $worker ?: ($provider ?: $job->target_worker).'-worker-'.substr(bin2hex(random_bytes(3)), 0, 6),
                'attempts' => $job->attempts + 1, 'started_at' => $job->started_at ?: now(),
                'lease_until' => now()->addSeconds($lease), 'error_message' => null,
            ]);

            return $job->fresh();
        });
        if (! $job) {
            return response()->json(null, 204);
        }
        $root = rtrim((string) (config('services.worker.public_url') ?: $request->root()), '/');
        $payload = is_array($job->payload) ? $job->payload : [];
        $payload['job_id'] = $job->id;
        $payload['target_worker'] = $job->target_worker;
        $payload['attempt'] = $job->attempts;
        $payload['max_attempts'] = $job->max_attempts;
        $payload['image_url'] = $root.'/api/worker/scenes/'.$job->scene_id.'/image';
        $payload['upload_url'] = $root.'/api/worker/upload-scene';
        $payload['heartbeat_url'] = $root.'/api/worker/heartbeat';
        $payload['fail_url'] = $root.'/api/worker/jobs/'.$job->id.'/fail';

        return response()->json($payload);
    }

    public function sceneImage(string $scene)
    {
        $sceneModel = ProjectScene::findOrFail($scene);
        abort_unless($sceneModel->illustration_image_path, 404);
        $abs = NonuStorage::abs($sceneModel->illustration_image_path);
        abort_unless(is_file($abs), 404);
        $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png', 'webp' => 'image/webp', default => 'image/jpeg',
        };

        return response()->file($abs, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=60']);
    }

    public function uploadScene(Request $request): JsonResponse
    {
        $data = $request->validate([
            'job_id' => 'required|uuid',
            'project_id' => 'nullable|uuid', 'scene_id' => 'nullable|uuid',
            'video' => 'required|file|max:524288|mimes:mp4',
        ]);
        $job = RenderJob::find($data['job_id']);
        if (! $job) {
            return response()->json(['message' => 'Job tidak ditemukan.'], 404);
        }
        if (! empty($data['project_id']) && $data['project_id'] !== $job->project_id) {
            return response()->json(['message' => 'project_id tidak sesuai job.'], 422);
        }
        if (! empty($data['scene_id']) && $data['scene_id'] !== $job->scene_id) {
            return response()->json(['message' => 'scene_id tidak sesuai job.'], 422);
        }
        $file = $request->file('video');
        $probe = new Process(['ffprobe', '-v', 'error', '-count_frames', '-select_streams', 'v:0',
            '-show_entries', 'stream=codec_name,width,height,nb_read_frames', '-of', 'json', $file->getRealPath()]);
        $probe->setTimeout(120);
        $probe->run();
        $info = json_decode($probe->getOutput(), true)['streams'][0] ?? null;
        $payload = is_array($job->payload) ? $job->payload : [];
        $expected = (int) ($payload['expected_frames'] ?? 0);
        $frames = (int) ($info['nb_read_frames'] ?? 0);
        $err = null;
        if (! $probe->isSuccessful() || ! $info) {
            $err = 'Video tidak dapat dibaca FFprobe.';
        } elseif (($info['codec_name'] ?? '') !== 'h264') {
            $err = 'Codec harus H.264.';
        } elseif ($expected > 0 && $frames !== $expected) {
            $err = 'Jumlah frame '.$frames.' tidak sesuai target '.$expected.'.';
        } elseif (max((int) ($info['width'] ?? 0), (int) ($info['height'] ?? 0)) > 1024) {
            $err = 'Resolusi clip melebihi batas 1024 px.';
        }
        if ($err !== null) {
            $retry = $job->attempts < $job->max_attempts;
            $job->update(['status' => $retry ? 'queued' : 'failed', 'lease_until' => null, 'worker_id' => null,
                'error_message' => $err]);

            return response()->json(['ok' => false, 'message' => $err, 'requeued' => $retry], 422);
        }
        $name = basename((string) ($payload['output_filename'] ?? ('motion_'.($job->scene_order ?: 1).'.mp4')));
        if (! preg_match('/^motion_[0-9]+\.mp4$/D', $name)) {
            $name = 'motion_'.max(1, (int) ($job->scene_order ?: 1)).'.mp4';
        }
        $dir = NonuStorage::projectAbs($job->project_id).'/kaggle/clips';
        File::ensureDirectoryExists($dir, 0700);
        $file->move($dir, $name);
        @chmod($dir.'/'.$name, 0640);
        $result = ['frames' => $frames, 'width' => (int) $info['width'], 'height' => (int) $info['height'],
            'codec' => $info['codec_name'], 'target_worker' => $job->target_worker];
        $job->update(['status' => 'completed', 'result_path' => $dir.'/'.$name, 'result' => $result,
            'finished_at' => now(), 'lease_until' => null, 'error_message' => null]);
        $project = $job->project;
        if ($project && in_array($project->status, ['processing', 'rendering_kaggle'], true)) {
            RunNonuProjectJob::dispatch($project->id)->onQueue((string) config('animation.queue', 'animation'))->delay(now()->addSeconds(2));
        }

        return response()->json(['ok' => true, 'job_id' => $job->id, 'status' => 'completed',
            'frames' => $frames, 'width' => $result['width'], 'height' => $result['height'], 'clip' => $name]);
    }

    public function failJob(Request $request, string $job): JsonResponse
    {
        $data = $request->validate(['error' => 'nullable|string|max:1000']);
        $row = RenderJob::findOrFail($job);
        $retry = $row->attempts < $row->max_attempts;
        $row->update(['status' => $retry ? 'queued' : 'failed', 'lease_until' => null, 'worker_id' => null,
            'error_message' => $data['error'] ?? 'Dilaporkan gagal oleh worker.']);

        return response()->json(['ok' => true, 'requeued' => $retry, 'job_id' => $row->id]);
    }
}
