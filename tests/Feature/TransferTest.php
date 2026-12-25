<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    private function makeWallet(): Wallet
    {
        return Wallet::create(['user_id' => User::factory()->create()->id]);
    }

    public function test_transfer_moves_money_once(): void
    {
        $service = new WalletService();
        $ada = $this->makeWallet();
        $tunde = $this->makeWallet();
        $service->deposit($ada, 50000, (string) Str::uuid());

        $reference = (string) Str::uuid();
        $service->transfer($ada, $tunde, 20000, $reference);
        $service->transfer($ada, $tunde, 20000, $reference); // sent again

        $this->assertSame(30000, (int) $ada->fresh()->balance);
        $this->assertSame(20000, (int) $tunde->fresh()->balance);
        $this->assertSame(1, $tunde->entries()->count());
    }

    public function test_cannot_send_more_than_balance(): void
    {
        $service = new WalletService();
        $ada = $this->makeWallet();
        $tunde = $this->makeWallet();

        try {
            $service->transfer($ada, $tunde, 100, (string) Str::uuid());
            $this->fail('Transfer should have been refused.');
        } catch (RuntimeException $e) {
            $this->assertSame('Insufficient funds.', $e->getMessage());
        }

        $this->assertDatabaseCount('ledger_entries', 0);
    }
}