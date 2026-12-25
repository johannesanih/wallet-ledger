<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use Illuminate\Console\Command;

class ReconcileWallets extends Command
{
    protected $signature = 'wallet:reconcile';

    protected $description = 'Check that every wallet balance matches its ledger';

    public function handle(): int
    {
        $bad = 0;

        Wallet::query()
            ->withSum(['entries as credits' => fn ($q) => $q->where('type', 'credit')], 'amount')
            ->withSum(['entries as debits' => fn ($q) => $q->where('type', 'debit')], 'amount')
            ->each(function (Wallet $wallet) use (&$bad) {
                $expected = (int) $wallet->credits - (int) $wallet->debits;

                if ($expected !== (int) $wallet->balance) {
                    $bad++;
                    $this->error("Wallet {$wallet->id}: balance {$wallet->balance}, ledger says {$expected}");
                }
            });

        if ($bad > 0) {
            return self::FAILURE;
        }

        $this->info('All wallets match the ledger.');

        return self::SUCCESS;
    }
}