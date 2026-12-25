<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WalletApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_refused(): void
    {
        $this->getJson('/api/wallet')->assertUnauthorized();
    }

    public function test_user_can_fund_and_send_money(): void
    {
        $friend = User::factory()->create()->wallet()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/wallet/deposit', ['amount' => 50000], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertSuccessful();

        $this->postJson('/api/wallet/transfer', ['to_wallet_id' => $friend->id, 'amount' => 20000], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertSuccessful();

        $this->getJson('/api/wallet')->assertJson(['balance' => 30000]);

        $this->postJson('/api/wallet/transfer', ['to_wallet_id' => $friend->id, 'amount' => 999999], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(422);
    }
}