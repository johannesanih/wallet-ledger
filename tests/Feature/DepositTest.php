<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DepositTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_deposit_sent_twice_counts_once(): void
    {
        $wallet = Wallet::create(['user_id' => User::factory()->create()->id]);
        $service = new WalletService();
        $reference = (string) Str::uuid();

        $service->deposit($wallet, 50000, $reference); // ₦500
        $service->deposit($wallet, 50000, $reference); // sent again

        $this->assertSame(50000, (int) $wallet->fresh()->balance);
        $this->assertSame(1, $wallet->entries()->count());
    }
}