<?php

namespace App\Services\Animation;

use App\Jobs\RunAnimationJob;
use App\Models\AnimationEvent;
use App\Models\AnimationExport;
use App\Models\AnimationJob;
use App\Models\AnimationProject;
use App\Models\AnimationRevision;
use App\Models\AnimationShot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnimationManager
{
    public const BUSY = ['queued', 'planning', 'validating', 'voicing', 'timing', 'previewing', 'rendering', 'mixing', 'checking'];

    public function normalizeOptions(array $in): array
    {
        $durations = (array) config('animation.durations', [15, 30, 45, 60, 90, 120]);
        $ratios = (array) config('animation.ratios', ['9:16', '16:9', '1:1']);
        $dur = (int) ($in['duration_seconds'] ?? config('animation.default_duration', 30));
        if (! in_array($dur, $durations, true)) {
            $dur = max($durations);
            foreach ($durations as $d) {
                if ($d >= ($in['duration_seconds'] ?? 30)) {
                    $dur = $d;
                    break;
                }
            }
            $dur = min($dur, (int) config('animation.max_duration', 120));
        }
        $ratio = in_array($in['ratio'] ?? '', $ratios, true) ? $in['ratio'] : config('animation.default_ratio', '9:16');
        $quality = in_array($in['quality'] ?? '', ['pratinjau', 'final'], true) ? $in['quality'] : 'final';
        $mode = in_array($in['mode'] ?? '', ['auto', 'review'], true) ? $in['mode'] : 'auto';
        $fps = (int) ($in['fps'] ?? config('animation.default_fps', 30));
        if (! in_array($fps, [24, 30], true)) {
            $fps = 30;
        }
        $titleMode = in_array($in['title_mode'] ?? '', ['hook', 'none'], true)
            ? $in['title_mode']
            : (string) config('animation.title_mode', 'hook');
        $out = [
            'duration_seconds' => $dur,
            'ratio' => $ratio,
            'quality' => $quality,
            'mode' => $mode,
            'fps' => $fps,
            'visual_engine' => ($in['visual_engine'] ?? null) === 'canvas2d' ? 'canvas2d' : 'blender3d',
            'title_mode' => $titleMode,
            'callouts' => false,
            'director' => config('animation.local_director') ? 'local' : 'legacy',
            'background' => in_array($in['background'] ?? '', ['auto', 'komedi', 'misteri', 'soft', 'off'], true) ? $in['background'] : 'auto',
            'narration' => in_array($in['narration'] ?? '', ['hybrid', 'dialogue', 'single'], true) ? $in['narration'] : 'hybrid',
            'subtitle_burn' => array_key_exists('subtitle_burn', $in) ? (bool) $in['subtitle_burn'] : true,
        ];
        if (! empty($in['narrator_voice']) && in_array($in['narrator_voice'], array_column(AnimationCatalog::raw()['voices'], 'key'), true)) {
            $out['narrator_voice'] = $in['narrator_voice'];
        }
        $catalog = AnimationCatalog::raw();
        foreach ((array) ($in['actor_voices'] ?? []) as $actor => $key) {
            if (isset($catalog['actors'][$actor]) && in_array($key, array_column($catalog['voices'], 'key'), true)) {
                $out['actor_voices'][$actor] = $key;
            }
        }
        if (isset($in['seed']) && is_numeric($in['seed'])) {
            $out['seed'] = (int) $in['seed'];
        }
        if (! empty($in['approved'])) {
            $out['approved'] = true;
        }

        return $out;
    }

    public function createProject(User $user, string $prompt, array $options, ?string $idempotencyKey = null): array
    {
        $prompt = trim($prompt);
        if ($idempotencyKey && ! preg_match('/^[a-zA-Z0-9_.:-]{1,64}$/D', $idempotencyKey)) {
            throw ValidationException::withMessages(['idempotency_key' => 'Kunci permintaan tidak valid.']);
        }
        if ($idempotencyKey) {
            $existing = AnimationProject::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return ['project' => $existing, 'created' => false];
            }
        }
        if (! isset($options['duration_seconds']) && preg_match('/\b(15|20|30|45|60)\s*(?:detik|dtk)\b/i', $prompt, $seconds)) {
            $options['duration_seconds'] = (int) $seconds[1];
        }
        if (preg_match('/tanpa (?:judul|teks pembuka)/i', $prompt)) {
            $options['title_mode'] = 'none';
        }
        if (preg_match('/\btanpa (?:musik|backsound)/i', $prompt)) {
            $options['background'] = 'off';
        }
        $options['visual_engine'] ??= 'canvas2d';
        $opts = $this->normalizeOptions($options);
        $opts['seed'] ??= random_int(1, 99999999);
        $project = DB::transaction(function () use ($user, $prompt, $opts, $idempotencyKey) {
            $project = AnimationProject::query()->create([
                'user_id' => $user->id,
                'title' => mb_substr($prompt, 0, 60),
                'prompt' => $prompt,
                'options' => $opts,
                'status' => 'queued',
                'message' => 'Dalam antrean…',
                'idempotency_key' => $idempotencyKey,
                'prompt_hash' => hash('sha256', $prompt),
                'settings' => [],
            ]);
            $job = $this->newJob($project, null, $opts, $idempotencyKey);
            $project->update(['active_job_id' => $job->id]);

            return $project;
        });
        RunAnimationJob::dispatch($project->active_job_id)->onQueue((string) config('animation.queue', 'animation'));

        return ['project' => $project->fresh(), 'created' => true];
    }

    public function newJob(AnimationProject $project, ?string $revisionId, array $options, ?string $idempotencyKey = null): AnimationJob
    {
        $job = AnimationJob::query()->create([
            'project_id' => $project->id,
            'revision_id' => $revisionId,
            'user_id' => $project->user_id,
            'status' => 'queued',
            'stage' => 'queued',
            'message' => 'Dalam antrean…',
            'options' => $options,
            'idempotency_key' => $idempotencyKey,
            'timings' => [],
        ]);
        $project->update(['status' => 'queued', 'message' => 'Dalam antrean…', 'active_job_id' => $job->id]);
        $this->event($project->id, $job->id, 'queued', 'info', 'Pekerjaan dibuat dan masuk antrean.');

        return $job;
    }

    public function render(AnimationProject $project, array $overrides = []): AnimationJob
    {
        $active = $project->activeJob;
        if ($active && in_array($active->status, self::BUSY, true)) {
            throw ValidationException::withMessages(['status' => 'Masih ada pekerjaan yang berjalan untuk proyek ini.']);
        }
        unset($overrides['visual_engine']);
        $opts = array_merge($project->options ?? [], $overrides);
        $opts = $this->normalizeOptions($opts);
        $rev = $project->active_revision_id ? AnimationRevision::query()->find($project->active_revision_id) : null;
        $job = $this->newJob($project, $rev?->id, $opts);
        RunAnimationJob::dispatch($job->id)->onQueue((string) config('animation.queue', 'animation'));

        return $job;
    }

    public function cancel(AnimationProject $project): array
    {
        $job = $project->activeJob ?: $project->jobs()->latest('created_at')->first();
        if (! $job || in_array($job->status, ['ready', 'failed', 'needs_asset', 'needs_review', 'cancelled'], true)) {
            return ['ok' => false, 'message' => 'Tidak ada pekerjaan aktif untuk dibatalkan.'];
        }
        $job->update(['status' => 'cancelled', 'message' => 'Dibatalkan pengguna.', 'finished_at' => now()]);
        $project->update(['status' => 'cancelled', 'message' => 'Dibatalkan pengguna.']);
        $this->event($project->id, $job->id, 'cancelled', 'warning', 'Pekerjaan dibatalkan oleh pengguna.');

        return ['ok' => true, 'message' => 'Pekerjaan dibatalkan. Klik Lanjutkan untuk meneruskan dari bagian valid terakhir.'];
    }

    public function resume(AnimationProject $project): array
    {
        $job = $project->activeJob ?: $project->jobs()->latest('created_at')->first();
        if (! $job) {
            return ['ok' => false, 'message' => 'Belum ada pekerjaan untuk dilanjutkan.'];
        }
        $opts = $job->options ?? [];
        $awaitingReview = (bool) ($project->settings['awaiting_review'] ?? false);
        if ($awaitingReview && $job->status === 'needs_review' && ! empty($project->settings['previews'])) {
            $opts['approved'] = true;
            $opts['mode'] = $opts['mode'] ?? 'review';
        } elseif (! in_array($job->status, ['cancelled', 'failed', 'paused_capacity'], true)) {
            return ['ok' => false, 'message' => 'Pekerjaan tidak dalam kondisi bisa dilanjutkan.'];
        }
        $job->update(['status' => 'queued', 'stage' => 'queued', 'error' => null, 'message' => 'Melanjutkan…', 'finished_at' => null, 'attempts' => 0, 'options' => $opts]);
        $project->update(['status' => 'queued', 'message' => 'Melanjutkan…', 'active_job_id' => $job->id]);
        $this->event($project->id, $job->id, 'queued', 'info', 'Pekerjaan dilanjutkan dari bagian valid terakhir.');
        RunAnimationJob::dispatch($job->id)->onQueue((string) config('animation.queue', 'animation'));

        return ['ok' => true, 'message' => 'Melanjutkan pekerjaan…'];
    }

    /** Edit satu shot → revisi baru (duplikasi ringan), dependensi ditandai. */
    public function patchShot(AnimationProject $project, string $shotKey, array $payload): AnimationRevision
    {
        $active = $project->activeJob;
        if ($active && in_array($active->status, self::BUSY, true)) {
            throw ValidationException::withMessages(['status' => 'Tunggu pekerjaan selesai/dibatalkan sebelum mengedit adegan.']);
        }
        $rev = $project->active_revision_id ? AnimationRevision::query()->find($project->active_revision_id) : null;
        if (! $rev) {
            throw ValidationException::withMessages(['shot' => 'Belum ada storyboard untuk diedit. Jalankan video terlebih dahulu.']);
        }
        $shotRow = AnimationShot::query()->where('revision_id', $rev->id)->where('shot_key', $shotKey)->first();
        if (! $shotRow) {
            throw ValidationException::withMessages(['shot' => 'Shot tidak ditemukan: '.$shotKey]);
        }
        $original = $shotRow->data;
        $allowed = ['camera', 'light', 'set', 'cast', 'props', 'actions', 'speech', 'sfx', 'callout'];
        $edited = $original;
        foreach ($allowed as $key) {
            if (array_key_exists($key, $payload)) {
                $edited[$key] = $payload[$key];
            }
        }
        $edited['id'] = $original['id'];
        $edited['ms'] = $original['ms'];
        // validasi ketat lewat validator Python yang sama
        $tmp = tempnam(sys_get_temp_dir(), 'v61shot');
        file_put_contents($tmp, json_encode(['shot' => $edited, 'ms' => $original['ms'], 'cast_ids' => array_column($rev->plan['cast'] ?? [], 'id')], JSON_UNESCAPED_UNICODE));
        $res = PythonBridge::runSync(['validate-shot', sys_get_temp_dir(), $tmp], 60);
        @unlink($tmp);
        if (empty($res['ok'])) {
            throw ValidationException::withMessages(['shot' => $res['errors'] ?? ['Shot tidak valid']]);
        }
        $fixed = $res['shot'];
        $fixed['id'] = $original['id'];
        $fixed['ms'] = $original['ms'];
        // plan baru
        $planNew = $rev->plan;
        foreach ($planNew['shots'] as $i => $s) {
            if ($s['id'] === $shotKey) {
                $planNew['shots'][$i] = $fixed;
            }
        }
        $tmp2 = tempnam(sys_get_temp_dir(), 'v61plan');
        file_put_contents($tmp2, json_encode(['plan' => $planNew], JSON_UNESCAPED_UNICODE));
        $resPlan = PythonBridge::runSync(['validate-plan', sys_get_temp_dir(), $tmp2], 60);
        @unlink($tmp2);
        if (empty($resPlan['ok'])) {
            throw ValidationException::withMessages(['shot' => $resPlan['errors'] ?? ['Rencana tidak valid']]);
        }
        $planNew = $resPlan['plan'];

        return DB::transaction(function () use ($project, $rev, $planNew, $shotKey) {
            $version = (int) AnimationRevision::query()->where('project_id', $project->id)->max('version') + 1;
            $newRev = AnimationRevision::query()->create([
                'project_id' => $project->id,
                'parent_id' => $rev->id,
                'version' => $version,
                'kind' => 'plan',
                'plan' => $planNew,
                'meta' => ['edited_shot' => $shotKey, 'edited_at' => now()->toIso8601String(), 'previews' => []],
                'sha256' => hash('sha256', json_encode($planNew['shots'], JSON_UNESCAPED_UNICODE)),
                'status' => 'draft',
            ]);
            foreach ($planNew['shots'] as $i => $s) {
                AnimationShot::query()->create([
                    'project_id' => $project->id,
                    'revision_id' => $newRev->id,
                    'shot_key' => $s['id'],
                    'position' => $i,
                    'data' => $s,
                    'duration_ms' => (int) $s['ms'],
                    'dirty' => $s['id'] === $shotKey,
                ]);
            }
            $project->update(['active_revision_id' => $newRev->id, 'status' => 'needs_review', 'message' => 'Perubahan tersimpan. Klik Render ulang untuk membuat video baru.']);
            $project->settings = array_merge($project->settings ?? [], ['needs_render' => true, 'last_edited_shot' => $shotKey]);
            $project->save();
            $this->event($project->id, null, 'edited', 'info', 'Shot '.$shotKey.' diperbarui (revisi v'.$version.').');

            return $newRev;
        });
    }

    public function event(string $projectId, ?string $jobId, ?string $stage, string $level, string $message, array $data = []): void
    {
        AnimationEvent::query()->create([
            'project_id' => $projectId, 'job_id' => $jobId, 'stage' => $stage, 'level' => $level,
            'message' => mb_substr($message, 0, 500), 'data' => $data ?: null, 'created_at' => now(),
        ]);
    }

    /** Payload proyek untuk UI/API. */
    public function projectPayload(AnimationProject $project, bool $withEvents = true): array
    {
        $job = $project->activeJob;
        $rev = $project->active_revision_id ? AnimationRevision::query()->find($project->active_revision_id) : null;
        $shots = $rev ? AnimationShot::query()->where('revision_id', $rev->id)->orderBy('position')->get()->map(fn ($s) => [
            'id' => $s->shot_key, 'data' => $s->data, 'duration_ms' => $s->duration_ms, 'dirty' => $s->dirty,
        ])->values() : [];
        $exports = AnimationExport::query()->where('project_id', $project->id)
            ->when($rev, fn ($q) => $q->where('revision_id', $rev->id))
            ->orderBy('created_at')->get()
            ->groupBy('kind')->map(fn ($rows) => $rows->last())
            ->map(fn ($e) => [
                'id' => $e->id, 'kind' => $e->kind, 'bytes' => $e->bytes, 'sha256' => $e->sha256, 'meta' => $e->meta,
                'url' => route('animation.export', ['project' => $project->id, 'export' => $e->id], false),
            ])->values();
        $previews = [];
        if ($rev && ! empty($rev->meta['previews'])) {
            foreach ($rev->meta['previews'] as $p) {
                $previews[] = array_merge($p, ['url' => route('animation.preview', ['project' => $project->id, 'job' => $job?->id, 'name' => basename($p['file'])], false)]);
            }
        }
        $eta = null;
        if ($job && $job->status === 'rendering' && $job->frames_total > 0 && $job->started_at && $job->progress > 0) {
            $elapsed = max(1, now()->timestamp - $job->started_at->timestamp);
            $eta = (int) round($elapsed / $job->progress * ($job->frames_total - $job->progress));
        }

        return [
            'id' => $project->id,
            'title' => $project->title,
            'prompt' => $project->prompt,
            'status' => $project->status,
            'message' => $project->message,
            'options' => $project->options ?? [],
            'settings' => $project->settings ?? [],
            'active_revision_id' => $project->active_revision_id,
            'needs_render' => (bool) ($project->settings['needs_render'] ?? false),
            'revision' => $rev ? ['id' => $rev->id, 'version' => $rev->version, 'parent_id' => $rev->parent_id, 'sha256' => $rev->sha256, 'status' => $rev->status, 'meta' => $rev->meta] : null,
            'plan' => $rev?->plan,
            'shots' => $shots,
            'previews' => $previews,
            'exports' => $exports,
            'job' => $job ? [
                'id' => $job->id, 'status' => $job->status, 'stage' => $job->stage, 'progress' => $job->progress,
                'frames_total' => $job->frames_total, 'message' => $job->message, 'warnings' => $job->warnings ?? [],
                'error' => $job->error, 'runner' => $job->runner, 'timings' => $job->timings ?? [],
                'eta_seconds' => $eta, 'started_at' => $job->started_at?->toIso8601String(),
                'finished_at' => $job->finished_at?->toIso8601String(), 'attempts' => $job->attempts,
                'locked_until' => $job->locked_until?->toIso8601String(),
            ] : null,
            'events' => $withEvents ? AnimationEvent::query()->where('project_id', $project->id)->latest('id')->limit(25)->get()->reverse()->map(fn ($e) => [
                'id' => $e->id, 'stage' => $e->stage, 'level' => $e->level, 'message' => $e->message, 'at' => $e->created_at?->toIso8601String(),
            ])->values() : [],
            'created_at' => $project->created_at?->toIso8601String(),
            'updated_at' => $project->updated_at?->toIso8601String(),
        ];
    }
}
