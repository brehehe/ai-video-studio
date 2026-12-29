<?php

namespace App\Http\Controllers\Studio;

use App\Actions\Kriukarta\CancelRevision;
use App\Actions\Kriukarta\ResumeRevision;
use App\Actions\Kriukarta\ReviseRevision;
use App\Actions\Kriukarta\StartEpisode;
use App\Http\Controllers\Controller;
use App\Models\KkArtifact;
use App\Models\KkProject;
use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Services\Kriukarta\KriukartaPaths;
use App\Services\Kriukarta\RevisionPayload;
use App\Support\KriukartaContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EpisodeController extends Controller
{
    public function store(Request $request, StartEpisode $action): JsonResponse
    {
        $input = $request->isJson() ? $request->json()->all() : $request->only(['judul', 'narasi']);
        $result = $action->handle($input, $request->header('Idempotency-Key'));
        $rev = $result['revision'];

        return response()->json([
            'project_id' => $result['project']->id,
            'revision_id' => $rev->id,
            'status' => $rev->status,
            'status_url' => '/studio/kriukarta/revisions/'.$rev->id.'/progress',
            'episode_url' => '/studio/kriukarta/episodes/'.$result['project']->id,
            'idempotent_replay' => ! $result['created'],
        ], 202);
    }

    private function ownedProject(Request $request, string $projectId): KkProject
    {
        $project = KkProject::query()->where('id', $projectId)->where('team_id', KriukartaContext::teamId())->firstOrFail();
        abort_unless(Gate::forUser($request->user())->allows('kk-projects', $project), 403);

        return $project;
    }

    private function ownedRevision(Request $request, string $revisionId): KkRevision
    {
        $revision = KkRevision::query()->with('project')->where('id', $revisionId)->where('team_id', KriukartaContext::teamId())->firstOrFail();
        abort_unless(Gate::forUser($request->user())->allows('kk-projects', $revision->project), 403);

        return $revision;
    }

    public function show(Request $request, string $project, RevisionPayload $payload): Response
    {
        $projectModel = $this->ownedProject($request, $project);
        $revisionId = (string) $request->query('revision', (string) $projectModel->latest_revision_id);
        $revision = KkRevision::query()->where('project_id', $projectModel->id)->where('id', $revisionId)->first()
            ?? KkRevision::query()->where('project_id', $projectModel->id)->orderByDesc('revision_no')->firstOrFail();
        $revisions = KkRevision::query()->where('project_id', $projectModel->id)->orderByDesc('revision_no')->get()
            ->map(fn (KkRevision $r) => [
                'id' => $r->id, 'revision_no' => $r->revision_no, 'title' => $r->title,
                'status' => $r->status, 'status_label' => $payload->statusLabel($r->status),
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all();

        return Inertia::render('Kriukarta/Episode', [
            'initial' => $payload->progress($revision),
            'revisions' => $revisions,
            'projectId' => $projectModel->id,
        ]);
    }

    public function progress(Request $request, string $revision, RevisionPayload $payload): JsonResponse
    {
        $revisionModel = $this->ownedRevision($request, $revision);

        return response()->json($payload->progress($revisionModel));
    }

    public function resume(Request $request, string $revision, ResumeRevision $action, RevisionPayload $payload): JsonResponse
    {
        $model = $this->ownedRevision($request, $revision);
        $updated = $action->handle($model);

        return response()->json($payload->progress($updated));
    }

    public function cancel(Request $request, string $revision, CancelRevision $action, RevisionPayload $payload): JsonResponse
    {
        $model = $this->ownedRevision($request, $revision);
        $updated = $action->handle($model);

        return response()->json($payload->progress($updated));
    }

    public function revise(Request $request, string $revision, ReviseRevision $action): JsonResponse
    {
        $model = $this->ownedRevision($request, $revision);
        $input = $request->isJson() ? $request->json()->all() : $request->only(['judul', 'narasi']);
        $new = $action->handle($model, $input, $request->header('Idempotency-Key'));

        return response()->json([
            'project_id' => $new->project_id,
            'revision_id' => $new->id,
            'status' => $new->status,
            'status_url' => '/studio/kriukarta/revisions/'.$new->id.'/progress',
            'episode_url' => '/studio/kriukarta/episodes/'.$new->project_id.'?revision='.$new->id,
        ], 202);
    }

    public function segmentAudio(Request $request, string $segment): BinaryFileResponse
    {
        $seg = KkSegment::query()->findOrFail($segment);
        $rev = KkRevision::query()->with('project')->findOrFail($seg->revision_id);
        abort_unless(Gate::forUser($request->user())->allows('kk-projects', $rev->project), 403);
        abort_unless($seg->audio_path, 404);
        $path = KriukartaPaths::absolutePrivate($seg->audio_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, max-age=0, no-store']);
    }

    public function artifact(Request $request, string $artifact): StreamedResponse|BinaryFileResponse
    {
        $art = KkArtifact::query()->findOrFail($artifact);
        $rev = KkRevision::query()->with('project')->findOrFail($art->revision_id);
        abort_unless(Gate::forUser($request->user())->allows('kk-projects', $rev->project), 403);
        $path = KriukartaPaths::absolutePrivate($art->private_path);
        abort_unless(is_file($path), 404);
        $mime = $art->metadata['mime'] ?? 'application/octet-stream';
        $name = $art->metadata['name'] ?? basename($path);
        $size = filesize($path);
        $headers = [
            'Content-Type' => $mime,
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=0, no-store',
            'Content-Disposition' => (in_array($art->kind, ['video', 'video_clean', 'poster', 'srt', 'narration', 'mix', 'storyboard', 'timeline', 'qc', 'report', 'shot'], true) ? 'inline' : 'attachment').'; filename="'.addslashes($name).'"',
        ];
        $range = $request->header('Range');
        if (is_string($range) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $m)) {
            $start = $m[1] === '' ? null : (int) $m[1];
            $end = $m[2] === '' ? null : (int) $m[2];
            if ($start === null && $end !== null) {
                $start = max(0, $size - $end);
                $end = $size - 1;
            } else {
                $start ??= 0;
                $end = $end === null ? $size - 1 : min($size - 1, $end);
            }
            if ($start > $end || $start >= $size) {
                return response()->stream(fn () => null, 416, ['Content-Range' => "bytes */{$size}"]);
            }
            $length = $end - $start + 1;
            return response()->stream(function () use ($path, $start, $length) {
                $fp = fopen($path, 'rb');
                fseek($fp, $start);
                $remaining = $length;
                while ($remaining > 0 && ! feof($fp)) {
                    $chunk = fread($fp, min(65536, $remaining));
                    if ($chunk === false) {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                    flush();
                }
                fclose($fp);
            }, 206, $headers + ['Content-Range' => "bytes {$start}-{$end}/{$size}", 'Content-Length' => (string) $length]);
        }

        return response()->stream(function () use ($path) {
            $fp = fopen($path, 'rb');
            while (! feof($fp)) {
                echo fread($fp, 65536);
                flush();
            }
            fclose($fp);
        }, 200, $headers + ['Content-Length' => (string) $size]);
    }


    public function extensionFile(Request $request): BinaryFileResponse
    {
        $relative = (string) $request->query('path', '');
        if ($relative === '' || ! str_starts_with($relative, 'extensions/')) {
            abort(404);
        }
        $path = KriukartaPaths::absolutePrivate($relative);
        abort_unless(is_file($path), 404);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png', 'svg' => 'image/svg+xml', 'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };
        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=300']);
    }

    public function assetFile(Request $request): BinaryFileResponse
    {
        $relative = (string) $request->query('path', '');
        if ($relative === '') {
            abort(404);
        }
        $path = KriukartaPaths::assetPath($relative);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'webp' => 'image/webp',
            'wav' => 'audio/wav', 'mp3' => 'audio/mpeg', 'json' => 'application/json', 'mp4' => 'video/mp4',
            default => 'application/octet-stream',
        };

        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'private, max-age=300']);
    }
}
