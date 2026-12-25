<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class WalletSeeder extends Seeder
{
    public function run(): void
    {
        $ada = User::factory()->create(['email' => 'ada@test.com'])->wallet()->create();
        User::factory()->create(['email' => 'tunde@test.com'])->wallet()->create();

        // Ada starts with ₦1,000
        (new WalletService())->deposit($ada, 100000, (string) Str::uuid());
    }
}