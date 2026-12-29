<?php

namespace App\Console\Commands;

use App\Models\KkReservation;
use App\Services\Kriukarta\BudgetLedger;
use Illuminate\Console\Command;

class KriukartaReconcileCommand extends Command
{
    protected $signature = 'kriukarta:reconcile {--dry-run : Tampilkan laporan tanpa mengubah data}';
    protected $description = 'Rekonsiliasi reservasi TTS pending/ambiguous tanpa mengulang POST berbayar';

    public function handle(BudgetLedger $ledger): int
    {
        $rows = [];
        $released = 0;
        foreach (KkReservation::query()->whereIn('state', ['pending', 'reserved', 'sent', 'ambiguous'])->orderBy('created_at')->get() as $r) {
            $ageMin = (int) $r->created_at?->diffInMinutes(now());
            $action = 'tahan (perlu bukti provider)';
            if (! $this->option('dry-run') && $r->state === 'reserved' && $ageMin >= 15) {
                $ledger->transition($r, 'released', 0.0);
                $action = 'hold dilepas (belum pernah dikirim)';
                $released++;
            } elseif (! $this->option('dry-run') && $r->state === 'sent' && $ageMin >= 15) {
                $ledger->transition($r, 'ambiguous');
                $action = 'ditandai ambiguous (tidak diulang otomatis)';
            } elseif (! $this->option('dry-run') && $r->state === 'pending' && $ageMin >= 15) {
                $ledger->transition($r, 'released', 0.0);
                $action = 'pending dilepas';
                $released++;
            }
            $rows[] = [$r->operation_id, $r->state, $r->purpose, number_format((float) $r->estimated, 2), $ageMin.' mnt', $action];
        }
        $this->table(['Operasi', 'State', 'Tujuan', 'Estimasi', 'Umur', 'Tindakan'], $rows);
        $this->info(($this->option('dry-run') ? 'DRY-RUN. ' : '').'Total '.count($rows).' reservasi diperiksa, '.$released.' hold dilepas. Tidak ada POST berbayar diulang.');

        return self::SUCCESS;
    }
}
