<?php

use App\Http\Controllers\WalletController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

Route::post('/login', function (Request $request) {
    $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
    $user = User::where('email', $data['email'])->first();

    if (! $user || ! Hash::check($data['password'], $user->password)) {
        abort(401, 'Wrong email or password.');
    }

    return ['token' => $user->createToken('api')->plainTextToken];
})->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/wallet/history', [WalletController::class, 'history']);
    Route::post('/wallet/transfer', [WalletController::class, 'transfer']);

    // fake funding for testing only: real money must come from a payment provider
    if (app()->environment('local', 'testing')) {
        Route::post('/wallet/deposit', [WalletController::class, 'deposit']);
    }
});