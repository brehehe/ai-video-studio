<?php

namespace App\Services\Kriukarta;

use App\Models\KkEvent;
use App\Models\KkRevision;
use App\Support\KriukartaContext;
use Illuminate\Support\Str;

class KriukartaAudit
{
    public static function event(?string $revisionId, string $stage, ?int $progress = null, array $safe = [], ?string $actorId = null): void
    {
        try {
            KkEvent::query()->create([
                'id' => (string) Str::uuid7(),
                'team_id' => KriukartaContext::teamId(),
                'revision_id' => $revisionId,
                'actor_id' => $actorId ?? KriukartaContext::userId(),
                'stage' => $stage,
                'progress' => $progress,
                'safe_fields' => $safe,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // audit must never break the pipeline
        }
    }

    public static function setStatus(KkRevision $revision, string $status, ?int $progress = null, ?string $message = null, ?string $errorCode = null, ?string $errorMessage = null): void
    {
        $update = ['status' => $status];
        if ($progress !== null) {
            $update['progress'] = max(0, min(100, $progress));
        }
        if ($message !== null) {
            $update['stage_message'] = $message;
        }
        if ($errorCode !== null) {
            $update['error_code'] = $errorCode;
        }
        if ($errorMessage !== null) {
            $update['error_message'] = $errorMessage;
        }
        if (in_array($status, ['ready', 'failed', 'cancelled', 'waiting_setup', 'waiting_planner', 'waiting_voice', 'waiting_quota', 'waiting_capacity', 'waiting_reconciliation'], true)) {
            $update['finished_at'] = now();
        }
        if ($status === 'ready') {
            $update['error_code'] = null;
            $update['error_message'] = null;
        }
        $revision->forceFill($update)->save();
        self::event($revision->id, $status, $update['progress'] ?? $revision->progress, ['message' => $message, 'error_code' => $errorCode]);
    }
}
