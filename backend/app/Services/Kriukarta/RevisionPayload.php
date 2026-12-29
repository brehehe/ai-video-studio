<?php

namespace App\Services\Kriukarta;

use App\Models\KkArtifact;
use App\Models\KkExtension;
use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Models\KkShot;
use Illuminate\Support\Str;

class RevisionPayload
{
    public function __construct(private readonly AssetCatalog $catalog) {}

    public function statusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Draf',
            'queued' => 'Dalam antrean',
            'validating' => 'Validasi naskah',
            'planning' => 'Penyutradaraan Qwen',
            'casting' => 'Pemilihan suara',
            'budgeting' => 'Perhitungan biaya',
            'synthesizing' => 'Sintesis suara',
            'timing' => 'Penyusunan waktu',
            'animating' => 'Animasi 2D',
            'mixing' => 'Pencampuran audio',
            'encoding' => 'Encoding video',
            'verifying' => 'Pemeriksaan QC',
            'ready' => 'Siap ditonton',
            'waiting_setup' => 'Menunggu penyiapan admin',
            'waiting_planner' => 'Menunggu Qwen lokal',
            'waiting_voice' => 'Menunggu penguncian suara',
            'waiting_quota' => 'Menunggu kuota',
            'waiting_capacity' => 'Menunggu sumber daya',
            'waiting_reconciliation' => 'Menunggu rekonsiliasi',
            'retry_scheduled' => 'Dijadwalkan ulang',
            'failed' => 'Gagal — dapat dilanjutkan',
            'cancelled' => 'Dibatalkan',
            default => $status,
        };
    }

    public function waitingAction(string $status): ?array
    {
        return match ($status) {
            'waiting_setup' => ['label' => 'Buka Kunci & Kuota', 'href' => '/studio/kriukarta/admin/keys'],
            'waiting_voice' => ['label' => 'Buka Studio Suara', 'href' => '/studio/kriukarta/admin/voices'],
            'waiting_quota' => ['label' => 'Buka Kuota', 'href' => '/studio/kriukarta/admin/usage'],
            'waiting_planner' => ['label' => 'Buka Operasi', 'href' => '/studio/kriukarta/admin/health'],
            'waiting_capacity' => ['label' => 'Buka Operasi', 'href' => '/studio/kriukarta/admin/health'],
            'waiting_reconciliation' => ['label' => 'Buka Operasi', 'href' => '/studio/kriukarta/admin/health'],
            default => null,
        };
    }

    public function progress(KkRevision $revision): array
    {
        $revision = KkRevision::query()->with('project')->findOrFail($revision->id);
        $project = $revision->project;
        $segments = KkSegment::query()->where('revision_id', $revision->id)->orderBy('seq')->get();
        $shots = KkShot::query()->where('revision_id', $revision->id)->orderBy('seq')->get();
        $artifacts = KkArtifact::query()->where('revision_id', $revision->id)->orderBy('id')->get();
        $events = $revision->events()->orderByDesc('created_at')->limit(40)->get()->reverse()->values();
        $actors = collect($this->catalog->actors())->keyBy('id');
        $roles = collect($this->catalog->roles())->keyBy('role');
        $sr = (int) config('kriukarta.sample_rate', 48000);
        $mode = $revision->profile['voice_mode'] ?? null;
        $profile = $revision->profile ?? [];
        $segmentsOut = $segments->map(function (KkSegment $s) use ($actors, $roles, $sr, $mode) {
            $speaker = (int) $s->speaker;
            $voice = (array) ($s->voice_snapshot ?? []);
            $roleSlug = $voice['role_slug'] ?? ($speaker < 0 ? 'narator' : null);
            $actor = $speaker >= 0 ? $actors->get($speaker) : null;
            $role = $roleSlug ? $roles->get($roleSlug) : null;
            $duration = ($s->sample_end && $s->sample_start) ? round(($s->sample_end - $s->sample_start) / $sr, 2) : null;
            return [
                'id' => $s->id,
                'seq' => $s->seq,
                'type' => $s->type,
                'speaker' => $speaker,
                'speaker_name' => $speaker < 0 ? 'Narator' : ($actor['name'] ?? 'Narator'),
                'speaker_role' => $roleSlug,
                'voice_name' => $voice['voice_name'] ?? null,
                'voice_id' => $voice['voice_id'] ?? null,
                'provider' => $voice['provider'] ?? ($mode === 'local' ? 'local' : null),
                'role_name' => $role['name'] ?? ($roleSlug === 'narator' ? 'Narator' : null),
                'display_text' => $s->display_text,
                'raw_text' => $s->raw_text,
                'spoken_text' => $s->spoken_text,
                'preview_url' => null,
                'status' => $s->status,
                'cache_hit' => (bool) $s->cache_hit,
                'cost_estimate' => (float) $s->cost_estimate,
                'cost_actual' => $s->cost_actual !== null ? (float) $s->cost_actual : null,
                'duration_sec' => $duration,
                'sample_start' => $s->sample_start,
                'sample_end' => $s->sample_end,
                'audio_url' => $s->audio_path ? route('kk.segment.audio', $s->id) : null,
                'alignment_quality' => $s->audio_path ? (($s->alignment ?? []) ? 'provider/estimated' : 'estimated') : null,
            ];
        })->all();

        $props = $this->catalog->props();
        $fxMap = [];
        foreach (json_decode((string) file_get_contents(KriukartaPaths::assetPath('06_Efek/daftar.json')), true) ?: [] as $row) {
            $fxMap[$row['nama']] = $row['file'];
        }
        $shotsOut = $shots->map(function (KkShot $s) use ($actors, $props, $fxMap, $revision) {
            $shot = $s->shot ?? [];
            $actorIds = array_map('intval', $shot['pemeran'] ?? []);
            $actorRows = [];
            foreach ($actorIds as $id) {
                $a = $actors->get($id);
                if ($a) {
                    $actorRows[] = ['id' => $id, 'name' => $a['name'], 'slug' => $a['slug'], 'kind' => $a['kind']];
                }
            }
            $background = isset($shot['cahaya'], $shot['lokasi']) ? '04_Latar/'.$shot['cahaya'].'/'.$shot['lokasi'].'.jpg' : null;
            $propKey = (string) ($shot['benda'] ?? '');
            $propFamily = $shot['prop_family'] ?? null;
            $propFile = $propKey === '' ? null : (str_starts_with($propKey, 'ext/') ? null : ($props[$propKey] ?? null));
            $fxName = (string) ($shot['efek'] ?? '');
            $fxFile = $fxName === '' ? null : ($fxMap[$fxName] ?? null);
            $propUrl = null;
            if ($propFamily) {
                $state = $shot['prop_states'][0]['state'] ?? ($propFamily === 'permen' ? 'cluster' : 'open');
                if (($shot['prop_states'] ?? null) && count((array) $shot['prop_states']) > 1) {
                    $lastState = end($shot['prop_states']);
                    $state = (string) ($lastState['state'] ?? $state);
                }
                $extRow = KkExtension::query()->where('team_id', $revision->team_id)->where('family', $propFamily)->where('state', $state)->first();
                if ($extRow) {
                    $propUrl = route('kk.extension.file', ['path' => $extRow->private_path]);
                }
            }
            $propLabel = $propFamily
                ? ($extRow?->meta['label'] ?? $propFamily)
                : $propKey;
            return [
                'id' => $s->id,
                'seq' => $s->seq,
                'status' => $s->status,
                'frame_start' => $s->frame_start,
                'frame_end' => $s->frame_end,
                'nomor' => $shot['nomor'] ?? $s->seq,
                'pemeran' => $actorRows,
                'suara' => (int) ($shot['suara'] ?? -1),
                'lokasi' => $shot['lokasi'] ?? null,
                'cahaya' => $shot['cahaya'] ?? null,
                'gerak' => $shot['gerak'] ?? null,
                'emosi' => $shot['emosi'] ?? null,
                'benda' => $propLabel,
                'benda_key' => $propFamily ? ('ext/'.$propFamily) : $propKey,
                'prop_family' => $propFamily,
                'prop_states' => $shot['prop_states'] ?? null,
                'prop_leaking' => (bool) ($shot['prop_leaking'] ?? false),
                'action_hint' => $shot['action_hint'] ?? null,
                'primary_actor' => $shot['primary_actor'] ?? null,
                'tail_reaction' => $shot['tail_reaction'] ?? null,
                'efek' => $fxName,
                'kamera' => $shot['kamera'] ?? null,
                'teks' => $shot['teks'] ?? null,
                'assets' => [
                    'background' => $background ? route('kk.asset.file', ['path' => $background]) : null,
                    'prop' => $propFamily ? $propUrl : ($propFile ? route('kk.asset.file', ['path' => $propFile.'.png']) : null),
                    'prop_is_extension' => $propFamily !== null || (str_starts_with($propKey, 'ext/') && $propKey !== ''),
                    'fx' => $fxFile ? route('kk.asset.file', ['path' => $fxFile.'.png']) : null,
                ],
            ];
        })->all();

        $artifactsOut = $artifacts->map(fn (KkArtifact $a) => [
            'id' => $a->id,
            'kind' => $a->kind,
            'bytes' => $a->bytes,
            'checksum' => $a->checksum,
            'metadata' => $a->metadata,
            'url' => route('kk.artifact', $a->id),
            'created_at' => $a->created_at?->toIso8601String(),
        ])->all();
        $video = collect($artifactsOut)->firstWhere('kind', 'video');
        $poster = collect($artifactsOut)->firstWhere('kind', 'poster');
        $totalEstimate = $segments->sum(fn ($s) => (float) $s->cost_estimate);
        $totalActual = $segments->where('cost_actual', '!=', null)->sum(fn ($s) => (float) $s->cost_actual);
        $status = $revision->status;
        $waiting = $this->waitingAction($status);

        return [
            'project' => [
                'id' => $project->id,
                'title' => $project->title,
                'latest_revision_id' => $project->latest_revision_id,
                'created_at' => $project->created_at?->toIso8601String(),
                'revisions_count' => $project->revisions()->count(),
            ],
            'revision' => [
                'id' => $revision->id,
                'project_id' => $revision->project_id,
                'revision_no' => $revision->revision_no,
                'title' => $revision->title,
                'narrative' => $revision->narrative,
                'status' => $status,
                'status_label' => $this->statusLabel($status),
                'progress' => (int) $revision->progress,
                'stage_message' => $revision->stage_message,
                'error_code' => $revision->error_code,
                'error_message' => $revision->error_message,
                'created_at' => $revision->created_at?->toIso8601String(),
                'started_at' => $revision->started_at?->toIso8601String(),
                'finished_at' => $revision->finished_at?->toIso8601String(),
                'cast_version' => $revision->cast_version,
                'voice_mode' => $mode,
                'planner' => $profile['planner'] ?? config('kriukarta.planner'),
                'stats' => $profile['script_stats'] ?? [],
                'timeline' => $profile['timeline'] ?? null,
                'render' => $profile['render'] ?? null,
                'cost' => [
                    'estimated' => (float) $totalEstimate,
                    'actual' => (float) $totalActual,
                    'cache_hits' => $segments->where('cache_hit', true)->count(),
                    'segments' => $segments->count(),
                    'billable_segments' => $segments->where('cost_actual', '>', 0)->count(),
                    'currency' => 'credits',
                ],
                'extensions' => $profile['extensions'] ?? ['families' => [], 'states' => []],
                'missing_assets' => $profile['missing_assets'] ?? [],
                'acting_report' => $profile['acting_report'] ?? null,
                'waiting_action' => $waiting,
                'can_cancel' => ! in_array($status, ['ready', 'cancelled'], true),
                'can_resume' => in_array($status, ['waiting_setup', 'waiting_planner', 'waiting_voice', 'waiting_quota', 'waiting_capacity', 'waiting_reconciliation', 'retry_scheduled', 'failed'], true),
                'can_revise' => true,
            ],
            'video_url' => $video['url'] ?? null,
            'poster_url' => $poster['url'] ?? null,
            'segments' => $segmentsOut,
            'shots' => $shotsOut,
            'artifacts' => $artifactsOut,
            'events' => $events->map(fn ($e) => [
                'stage' => $e->stage,
                'progress' => $e->progress,
                'message' => $e->safe_fields['message'] ?? null,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
            'polled_at' => now()->toIso8601String(),
        ];
    }
}
