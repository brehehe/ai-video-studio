<?php

namespace App\Actions\Kriukarta;

use App\Models\KkRevision;
use App\Services\Kriukarta\KriukartaAudit;
use Illuminate\Support\Facades\DB;

class CancelRevision
{
    public function handle(KkRevision $revision): KkRevision
    {
        if (in_array($revision->status, ['ready', 'cancelled'], true)) {
            return $revision;
        }
        DB::transaction(function () use ($revision) {
            $fresh = KkRevision::query()->where('id', $revision->id)->lockForUpdate()->firstOrFail();
            if (in_array($fresh->status, ['ready', 'cancelled'], true)) {
                return;
            }
            $fresh->forceFill([
                'status' => 'cancelled',
                'stage_message' => 'Dibatalkan oleh pengguna',
                'error_code' => 'CANCELLED',
                'error_message' => null,
                'finished_at' => now(),
            ])->save();
            KriukartaAudit::event($fresh->id, 'cancelled', $fresh->progress, ['message' => 'Dibatalkan oleh pengguna']);
        });

        return $revision->fresh();
    }
}
