<?php

namespace App\Jobs;

use App\Models\KkRevision;
use App\Models\KkSegment;
use App\Models\KkShot;
use App\Services\Kriukarta\AssetCatalog;
use App\Services\Kriukarta\CastingException;
use App\Services\Kriukarta\ActingDirector;
use App\Services\Kriukarta\CastingService;
use App\Services\Kriukarta\ExtensionDesigner;
use App\Services\Kriukarta\KriukartaAudit;
use App\Services\Kriukarta\KriukartaSettings;
use App\Services\Kriukarta\PlannerException;
use App\Services\Kriukarta\PlannerService;
use App\Services\Kriukarta\ScriptInput;
use App\Services\Kriukarta\ScriptSegmenter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class PlanRevisionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(public readonly string $revisionId) {}

    public function handle(
        PlannerService $planner,
        CastingService $casting,
        ScriptSegmenter $segmenter,
        KriukartaSettings $settings,
        AssetCatalog $catalog,
        ExtensionDesigner $extensions,
        ActingDirector $director,
    ): void {
        $revision = KkRevision::query()->with('project')->find($this->revisionId);
        if (! $revision) {
            return;
        }
        if (in_array($revision->status, ['ready', 'cancelled'], true)) {
            return;
        }
        try {
            $revision->forceFill(['started_at' => $revision->started_at ?? now()])->save();
            KriukartaAudit::setStatus($revision, 'validating', 6, 'Memvalidasi naskah & memecah segmen');

            if ($revision->segments()->count() === 0) {
                $input = ScriptInput::validate(['judul' => $revision->title, 'narasi' => $revision->narrative]);
                $pieces = $segmenter->segment($input['narasi']);
                if (! $pieces) {
                    throw new \RuntimeException('SCRIPT_EMPTY');
                }
                foreach ($pieces as $i => $piece) {
                    KkSegment::query()->create([
                        'team_id' => $revision->team_id,
                        'revision_id' => $revision->id,
                        'seq' => $i,
                        'source_start' => $piece['source_start'],
                        'source_end' => $piece['source_end'],
                        'raw_text' => $piece['raw_text'],
                        'display_text' => $piece['display_text'],
                        'spoken_text' => $piece['spoken_text'],
                        'type' => $piece['type'],
                        'action_hint' => $piece['action_hint'] ?? null,
                        'speaker' => (string) $piece['speaker'],
                        'voice_snapshot' => [],
                        'status' => 'pending',
                    ]);
                }
                $profile = $revision->profile ?? [];
                $profile['segments_count'] = count($pieces);
                $profile['script_stats'] = [
                    'segments' => count($pieces),
                    'dialogue' => count(array_filter($pieces, fn ($p) => $p['type'] === 'dialogue')),
                    'words' => count(preg_split('/\s+/u', trim($input['narasi']), -1, PREG_SPLIT_NO_EMPTY) ?: []),
                ];
                $revision->forceFill(['profile' => $profile])->save();
                KriukartaAudit::event($revision->id, 'segments_ready', 10, ['segments' => count($pieces)]);
            }
            if ($revision->cast_version === 0) {
                $revision->forceFill(['cast_version' => $settings->castVersion()])->save();
            }

            // Aset ekstensi prosedural (mis. payung berlubang, permen) dibuat otomatis sesuai naskah.
            $extensionResult = $extensions->prepare((string) $revision->team_id, $revision->title.' '.$revision->narrative);
            $extProfile = $revision->profile ?? [];
            $extProfile['extensions'] = [
                'families' => $extensionResult['families'] ?? [],
                'states' => array_map(fn ($states) => array_keys($states), $extensionResult['states'] ?? []),
            ];
            $revision->forceFill(['profile' => $extProfile])->save();

            KriukartaAudit::setStatus($revision, 'planning', 14, 'Menyutradarai shot dengan Qwen lokal');
            $segments = $revision->segments()->orderBy('seq')->get()->map(fn (KkSegment $s) => [
                'id' => $s->id, 'seq' => $s->seq, 'raw_text' => $s->raw_text, 'display_text' => $s->display_text,
                'spoken_text' => $s->spoken_text, 'type' => $s->type, 'action_hint' => $s->action_hint, 'speaker' => (int) $s->speaker,
            ])->all();
            $total = count($segments);
            $plan = $planner->plan($revision->title, $segments, function (int $done, int $all) use ($revision) {
                $pct = 14 + (int) floor(26 * $done / max(1, $all));
                $revision->forceFill(['progress' => min(40, $pct), 'stage_message' => "Menyutradarai shot {$done}/{$all}"])->save();
                KriukartaAudit::event($revision->id, 'planning_batch', $pct, ['done' => $done, 'total' => $all]);
            });

            $directed = $director->direct($revision->title, $revision->narrative, $segments, $plan['shots'], $extensionResult);
            $revision->shots()->delete();
            foreach ($directed['shots'] as $i => $shot) {
                $seq = (int) ($shot['segment_seq'] ?? $shot['nomor'] ?? $i);
                $shot['seq'] = $seq;
                KkShot::query()->create([
                    'team_id' => $revision->team_id,
                    'revision_id' => $revision->id,
                    'seq' => $seq,
                    'shot' => $shot,
                    'status' => 'planned',
                ]);
            }
            $profile = $revision->profile ?? [];
            $profile['planner_result'] = $plan['meta'];
            $profile['acting_report'] = $directed['report'];
            $profile['missing_assets'] = $directed['report']['missing_assets'] ?? [];
            $revision->forceFill(['profile' => $profile, 'progress' => 40])->save();
            KriukartaAudit::event($revision->id, 'planning_done', 40, ['shots' => count($plan['shots']), 'duration_ms' => $plan['meta']['duration_ms'] ?? null]);

            KriukartaAudit::setStatus($revision, 'casting', 44, 'Memilih suara tokoh');
            $mode = $casting->modeForRevision();
            if ($mode === null) {
                KriukartaAudit::setStatus($revision, 'waiting_setup', 44, 'Suara belum siap. Aktifkan ElevenLabs atau izin suara lokal di panel admin.', 'TTS_NOT_LIVE');
                return;
            }
            try {
                $cast = $casting->resolveForRevision((string) $revision->team_id, $revision, $segments, $mode);
            } catch (CastingException $e) {
                KriukartaAudit::setStatus($revision, 'waiting_voice', 44, 'Penguncian suara belum lengkap: '.implode(', ', $e->missingRoles), $e->errorCode, json_encode($e->missingRoles));
                return;
            }
            $revision->segments()->orderBy('seq')->get()->each(function (KkSegment $s) use ($cast) {
                $s->forceFill(['voice_snapshot' => $cast['segments'][$s->seq] ?? []])->save();
            });

            if ($mode === 'elevenlabs') {
                if (! (config('kriukarta.tts.live') && $settings->ttsLiveRequested())) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', 45, 'Sintesis ElevenLabs belum diaktifkan admin.', 'TTS_NOT_LIVE');
                    return;
                }
                if ((float) config('kriukarta.episode_credit_ceiling', 0) <= 0) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', 45, 'Plafon kredit per episode masih 0; atur kebijakan biaya sebelum produksi.', 'BUDGET_POLICY');
                    return;
                }
                $activeKeys = \App\Models\KkKey::query()->where('team_id', $revision->team_id)->where('enabled', true)->where('status', 'active')->whereNull('deleted_at')->count();
                if ($activeKeys === 0) {
                    KriukartaAudit::setStatus($revision, 'waiting_setup', 45, 'Belum ada API key ElevenLabs aktif dan terverifikasi.', 'KEY_NOT_CONFIGURED');
                    return;
                }
            }

            KriukartaAudit::setStatus($revision, 'budgeting', 50, 'Menghitung estimasi biaya & menyiapkan antrean suara');
            $profile = $revision->profile ?? [];
            $profile['voice_mode'] = $mode;
            $profile['voice_roles'] = array_values(array_unique(array_map(fn ($v) => $v['role_slug'] ?? 'narator', $cast['segments'])));
            $revision->forceFill(['profile' => $profile, 'progress' => 54, 'stage_message' => 'Menunggu antrean sintesis suara'])->save();
            KriukartaAudit::event($revision->id, 'synthesis_queued', 54, ['mode' => $mode]);

            SynthesizeRevisionJob::dispatch($revision->id)->onConnection('kk-control')->onQueue('kk-tts');
        } catch (PlannerException $e) {
            $message = match ($e->errorCode) {
                'OLLAMA_UNREACHABLE', 'OLLAMA_TIMEOUT', 'OLLAMA_HTTP_503' => 'Qwen lokal tidak dapat dihubungi. Pastikan Ollama aktif dan model tersedia.',
                'PLANNER_INVALID' => 'Jawaban Qwen tidak lolos validasi setelah satu perbaikan. Periksa Operasi lalu lanjutkan.',
                default => 'Perencana Qwen tertahan: '.$e->errorCode,
            };
            KriukartaAudit::setStatus($revision, 'waiting_planner', $revision->progress, $message, $e->errorCode, $e->getMessage());
        } catch (Throwable $e) {
            $code = $e->getMessage() ?: 'PLAN_FAILED';
            if (! preg_match('/^[A-Z0-9_]{3,80}$/', $code)) {
                $code = 'PLAN_FAILED';
            }
            KriukartaAudit::setStatus($revision, 'failed', $revision->progress, 'Perencanaan gagal. Pekerjaan dapat dilanjutkan.', $code, $message = 'Lihat log server untuk kode '.$code);
        }
    }
}
