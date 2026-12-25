<?php

namespace App\Services;

use App\Models\LedgerEntry;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class WalletService
{
    public function deposit(Wallet $wallet, int $amount, string $reference): LedgerEntry
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        return DB::transaction(function () use ($wallet, $amount, $reference) {
            // lock this wallet until the transaction finishes
            $locked = Wallet::whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            // seen this reference before? return the old line, add nothing
            $existing = $locked->entries()->where('reference', $reference)->first();

            if ($existing) {
                if ($existing->type !== 'credit' || $existing->amount != $amount) {
                    throw new InvalidArgumentException('Reference already used for a different payment.');
                }

                return $existing;
            }

            $locked->balance += $amount;
            $locked->save();

            return $locked->entries()->create([
                'type' => 'credit',
                'amount' => $amount,
                'balance_after' => $locked->balance,
                'reference' => $reference,
            ]);
        });
    }

    public function transfer(Wallet $from, Wallet $to, int $amount, string $reference): LedgerEntry
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }

        if ($from->id === $to->id) {
            throw new InvalidArgumentException('Cannot transfer to the same wallet.');
        }

        return DB::transaction(function () use ($from, $to, $amount, $reference) {
            // lock both wallets, always lowest ID first
            $wallets = Wallet::whereIn('id', [$from->id, $to->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sender = $wallets[$from->id];
            $receiver = $wallets[$to->id];

            // already done? return the old line
            $existing = $sender->entries()->where('reference', $reference)->first();

            if ($existing) {
                $received = $receiver->entries()->where('reference', $reference)->first();

                if ($existing->type !== 'debit' || $existing->amount != $amount || ! $received) {
                    throw new InvalidArgumentException('Reference already used for a different payment.');
                }

                return $existing;
            }

            if ($sender->balance < $amount) {
                throw new \App\Exceptions\InsufficientFunds('Insufficient funds.');
            }

            $sender->balance -= $amount;
            $sender->save();

            $receiver->balance += $amount;
            $receiver->save();

            $debit = $sender->entries()->create([
                'type' => 'debit',
                'amount' => $amount,
                'balance_after' => $sender->balance,
                'reference' => $reference,
            ]);

            $receiver->entries()->create([
                'type' => 'credit',
                'amount' => $amount,
                'balance_after' => $receiver->balance,
                'reference' => $reference,
            ]);

            return $debit;
        });
    }
}