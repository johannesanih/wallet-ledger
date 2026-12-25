<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientFunds;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WalletController extends Controller
{
    public function __construct(private WalletService $service)
    {
    }

    public function show(Request $request)
    {
        return ['balance' => $this->myWallet($request)->balance];
    }

    public function history(Request $request)
    {
        return $this->myWallet($request)->entries()->latest('id')->paginate(20);
    }

    public function deposit(Request $request)
    {
        $data = $this->validatePayment($request);
        $wallet = $this->myWallet($request);

        return $this->pay(fn () => $this->service->deposit($wallet, (int) $data['amount'], $data['reference']));
    }

    public function transfer(Request $request)
    {
        $data = $this->validatePayment($request, ['to_wallet_id' => 'required|integer|exists:wallets,id']);
        $from = $this->myWallet($request); // sender always comes from the token
        $to = Wallet::findOrFail($data['to_wallet_id']);

        return $this->pay(fn () => $this->service->transfer($from, $to, (int) $data['amount'], $data['reference']));
    }

    private function myWallet(Request $request): Wallet
    {
        return $request->user()->wallet()->firstOrCreate()->refresh();
    }

    private function validatePayment(Request $request, array $extra = []): array
    {
        $request->merge(['reference' => $request->header('Idempotency-Key')]);

        return $request->validate([
            'amount' => 'required|integer|min:1', // in kobo
            'reference' => 'required|uuid',
        ] + $extra);
    }

    private function pay(callable $action)
    {
        try {
            return $action();
        } catch (InsufficientFunds | InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }
}