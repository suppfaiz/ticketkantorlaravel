<?php

namespace App\Console\Commands;

use App\Models\ExternalLoaTransaction;
use App\Services\Contracts\LoaServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PollLoaDecisions extends Command
{
    protected $signature = 'loa:poll {--limit=50 : Jumlah maksimal transaksi per eksekusi}';

    protected $description = 'Sinkronkan keputusan LOA yang masih menunggu';

    public function handle(LoaServiceInterface $loaService): int
    {
        if (! in_array(config('services.loa.driver'), ['api', 'enterprise'], true)) {
            $this->info('Polling LOA hanya berjalan saat LOA_DRIVER=api.');

            return self::SUCCESS;
        }

        $lock = Cache::lock('loa:poll:decisions', 300);
        if (! $lock->get()) {
            $this->info('Polling LOA sebelumnya masih berjalan.');

            return self::SUCCESS;
        }

        try {
            return $this->poll($loaService);
        } finally {
            $lock->release();
        }
    }

    private function poll(LoaServiceInterface $loaService): int
    {
        $limit = min(max((int) $this->option('limit'), 1), 50);
        $transactions = ExternalLoaTransaction::query()
            ->where('sync_status', ExternalLoaTransaction::SYNC_SYNCED)
            ->where('decision', ExternalLoaTransaction::DECISION_WAITING)
            ->whereNotNull('external_reference_id')
            ->oldest('id')
            ->limit($limit)
            ->get();

        $updated = 0;
        foreach ($transactions as $transaction) {
            $result = $loaService->pollStatus($transaction);
            if (($result['status'] ?? null) === 'synced'
                && ($result['decision'] ?? null) !== ExternalLoaTransaction::DECISION_WAITING) {
                $updated++;
            }
        }

        $this->info("Diperiksa: {$transactions->count()}, keputusan ditemukan: {$updated}.");

        return self::SUCCESS;
    }
}
