<?php

namespace App\Jobs;

use App\Models\KkPool;
use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Services\Kriukarta\BudgetLedger;
use App\Services\Kriukarta\CastingException;
use App\Services\Kriukarta\CastingService;
use App\Services\Kriukarta\KriukartaAudit;
use App\Services\Kriukarta\KriukartaPaths;
use App\Services\Kriukarta\KriukartaSettings;
use App\Services\Kriukarta\TimelineCompiler;
use App\Services\Kriukarta\TtsException;
use App\Services\Kriukarta\TtsSynthesisService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class SynthesizeRevisionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public readonly string $revisionId) {}

    public function handle(
        TtsSynthesisService $tts,
        TimelineCompiler $compiler,
        CastingService $casting,
        BudgetLedger $ledger,
        KriukartaSettings $settings,
    ): void {
        $revision = KkRevision::with('project')->find($this->revisionId);
        if (! $revision || in_array($revision->status, ['ready', 'cancelled'], true)) {
            return;
        }
        try {
            KriukartaAudit::setStatus($revision, 'synthesizing', 56, 'Menyintesis suara per segmen');
            $segments = $revision->segments()->orderBy('seq')->get();
            if ($segments->isEmpty()) {
                KriukartaAudit::setStatus($revision, 'waiting_planner', $revision->progress, 'Segmen belum tersedia; ulangi perencanaan.', 'SEGMENTS_MISSING');
                return;
            }
            $mode = $revision->profile['voice_mode'] ?? $casting->modeForRevision();
            if (! $mode) {
                KriukartaAudit::setStatus($revision, 'waiting_setup', $revision->progress, 'Suara belum siap.', 'TTS_NOT_LIVE');
                return;
            }
            if ($mode === 'elevenlabs') {
                if (! (config('kriukarta.tts.live') && $settings->ttsLiveRequested())) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', $revision->progress, 'Sintesis ElevenLabs belum diaktifkan admin.', 'TTS_NOT_LIVE');
                    return;
                }
                $ceil = (float) config('kriukarta.episode_credit_ceiling', 0);
                if ($ceil <= 0) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', $revision->progress, 'Plafon kredit per episode masih 0.', 'BUDGET_POLICY');
                    return;
                }
                $firstSnap = (array) ($segments->first()->voice_snapshot ?? []);
                $pool = KkPool::query()->where('team_id', $revision->team_id)->where('provider_workspace_id', $firstSnap['workspace'] ?? '')->first();
                $rate = $pool?->meta['rate'] ?? null;
                if (! $pool || ! is_numeric($rate) || (float) $rate <= 0) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', $revision->progress, 'Tarif model belum diketahui dari sinkronisasi key.', 'RATE_UNKNOWN');
                    return;
                }
                if ((float) $rate > (float) config('kriukarta.rate_ceiling', 1.0)) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', $revision->progress, 'Tarif model melebihi batas atas yang dikonfigurasi.', 'RATE_POLICY');
                    return;
                }
                $totalEstimate = 0.0;
                foreach ($segments as $seg) {
                    $totalEstimate += $ledger->estimate(mb_strlen((string) $seg->spoken_text), (float) $rate);
                }
                if ($totalEstimate > $ceil) {
                    KriukartaAudit::setStatus($revision, 'waiting_quota', $revision->progress, 'Estimasi episode melebihi plafon kredit per episode.', 'EPISODE_CEILING', null);
                    return;
                }
            }
            // Ensure every segment has a voice snapshot even on resume.
            if ($segments->contains(fn (KkSegment $s) => empty($s->voice_snapshot))) {
                try {
                    $resolved = $casting->resolveForRevision((string) $revision->team_id, $revision, $segments->map(fn ($s) => [
                        'seq' => $s->seq, 'speaker' => (int) $s->speaker, 'type' => $s->type,
                        'display_text' => $s->display_text, 'spoken_text' => $s->spoken_text, 'raw_text' => $s->raw_text,
                    ])->all(), $mode);
                    foreach ($segments as $seg) {
                        if (empty($seg->voice_snapshot)) {
                            $seg->forceFill(['voice_snapshot' => $resolved['segments'][$seg->seq] ?? []])->save();
                        }
                    }
                    $segments = $revision->segments()->orderBy('seq')->get();
                } catch (CastingException $e) {
                    KriukartaAudit::setStatus($revision, 'waiting_voice', $revision->progress, 'Penguncian suara belum lengkap: '.implode(', ', $e->missingRoles), $e->errorCode);
                    return;
                }
            }

            $total = $segments->count();
            foreach ($segments as $i => $segment) {
                $current = KkRevision::query()->find($revision->id);
                if (! $current || $current->status === 'cancelled') {
                    return;
                }
                $s = KkSegment::query()->find($segment->id);
                if (! $s) {
                    continue;
                }
                $voice = (array) $s->voice_snapshot;
                if (empty($voice)) {
                    KriukartaAudit::setStatus($revision, 'waiting_voice', $revision->progress, 'Snapshot suara segmen hilang.', 'VOICE_SNAPSHOT_MISSING');
                    return;
                }
                $pct = 56 + (int) floor(15 * $i / max(1, $total));
                $revision->forceFill(['progress' => $pct, 'stage_message' => 'Menyintesis suara '.($i + 1).'/'.$total])->save();
                try {
                    $meta = $tts->synthesize($revision, $s, $voice);
                    $s->forceFill([
                        'cache_key' => $meta['cache_key'] ?? '',
                        'audio_path' => $meta['path'] ?? null,
                        'status' => 'synthesized',
                        'cache_hit' => (bool) ($meta['cache_hit'] ?? false),
                        'alignment' => $meta['alignment'] ?? $meta['normalized_alignment'] ?? null,
                        'cost_estimate' => (float) ($meta['cost_estimate'] ?? 0),
                        'cost_actual' => isset($meta['cost_actual']) ? (float) $meta['cost_actual'] : 0.0,
                    ])->save();
                    KriukartaAudit::event($revision->id, 'segment_synthesized', $pct, [
                        'seq' => $s->seq, 'provider' => $meta['provider'] ?? 'local', 'cache_hit' => (bool) ($meta['cache_hit'] ?? false),
                        'duration_sec' => $meta['duration_sec'] ?? null,
                    ]);
                } catch (TtsException $e) {
                    $s->forceFill(['status' => in_array($e->waitingState, ['waiting_reconciliation'], true) ? 'ambiguous' : 'pending'])->save();
                    $waiting = in_array($e->waitingState, ['waiting_setup', 'waiting_quota', 'waiting_reconciliation', 'failed'], true) ? $e->waitingState : 'failed';
                    $message = match ($e->errorCode) {
                        'TTS_AMBIGUOUS' => 'Sintesis suara ambigu (koneksi terputus setelah kirim). Perlu rekonsiliasi sebelum mengulang.',
                        'QUOTA_INSUFFICIENT' => 'Kuota ElevenLabs tidak mencukupi; tunggu reset atau ubah alokasi.',
                        'SNAPSHOT_STALE' => 'Data kuota kedaluwarsa dan gagal disegarkan.',
                        'TTS_NOT_LIVE' => 'Sintesis ElevenLabs belum diaktifkan.',
                        'KEY_NOT_READY', 'POOL_NOT_READY', 'KEY_NOT_CONFIGURED' => 'API key ElevenLabs belum siap.',
                        default => 'Sintesis suara tertahan: '.$e->errorCode,
                    };
                    KriukartaAudit::setStatus($revision, $waiting, $revision->progress, $message, $e->errorCode, $e->errorCode);
                    return;
                }
            }

            $current = KkRevision::query()->find($revision->id);
            if (! $current || $current->status === 'cancelled') {
                return;
            }
            KriukartaAudit::setStatus($revision, 'timing', 73, 'Menyusun waktu, takarir, dan rencana render');
            $segmentsArr = $revision->segments()->orderBy('seq')->get()->map(fn (KkSegment $s) => $s->toArray())->all();
            $voiceSnapshots = [];
            foreach ($segmentsArr as $seg) {
                $voiceSnapshots[(int) $seg['seq']] = $seg['voice_snapshot'] ?? [];
            }
            $shotsArr = $revision->shots()->orderBy('seq')->get()->map(function ($s) {
                $a = $s->shot;
                $a['seq'] = $s->seq;
                $a['id'] = $s->id;
                return $a;
            })->all();
            $timeline = $compiler->compile($revision, $segmentsArr, $shotsArr, $voiceSnapshots);

            $work = KriukartaPaths::workDir((string) $revision->team_id, (string) $revision->project_id, (string) $revision->id);
            $timelineTmp = $work.'/timeline.json.part';
            file_put_contents($timelineTmp, json_encode($timeline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            rename($timelineTmp, $work.'/timeline.json');

            foreach ($timeline['segments'] as $ts) {
                KkSegment::query()->where('id', $ts['id'])->update([
                    'sample_start' => $ts['sample_start'], 'sample_end' => $ts['sample_end'],
                ]);
            }
            foreach ($timeline['shots'] as $ts) {
                $shotModel = \App\Models\KkShot::query()->where('revision_id', $revision->id)->where('seq', $ts['seq'])->first();
                if ($shotModel) {
                    $shotModel->forceFill(['frame_start' => $ts['start_frame'], 'frame_end' => $ts['end_frame_exclusive'], 'status' => 'timed'])->save();
                }
            }
            $profile = $revision->profile ?? [];
            $profile['timeline'] = ['frames' => $timeline['frames'], 'duration_sec' => $timeline['duration_sec'], 'shots' => count($timeline['shots']), 'cues' => count($timeline['cues'])];
            $revision->forceFill([
                'profile' => $profile, 'progress' => 78, 'stage_message' => 'Menunggu antrean render animasi',
            ])->save();
            KriukartaAudit::event($revision->id, 'timeline_ready', 78, ['frames' => $timeline['frames'], 'duration_sec' => $timeline['duration_sec']]);

            RenderRevisionJob::dispatch($revision->id)->onConnection('kk-heavy')->onQueue('kk-heavy');
        } catch (Throwable $e) {
            $code = preg_match('/^[A-Z0-9_]{3,80}$/', $e->getMessage()) ? $e->getMessage() : 'TIMELINE_FAILED';
            KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'Penyusunan waktu/render gagal. Dapat dilanjutkan.', $code, 'Lihat log server untuk kode '.$code);
        }
    }
}
