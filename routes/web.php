<?php

use App\Http\Controllers\SessionController;
use App\Http\Controllers\TreeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/trees');
Route::middleware('guest')->group(function () {
    Route::inertia('/login', 'Auth', ['register' => false])->name('login');
    Route::inertia('/register', 'Auth', ['register' => true]);
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:5,1');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'logout']);
    Route::get('/trees', [TreeController::class, 'index'])->name('trees');
    Route::post('/trees', [TreeController::class, 'store']);
    Route::get('/trees/{tree}', [TreeController::class, 'show'])->whereNumber('tree')->name('tree');
    Route::post('/trees/{tree}/people', [TreeController::class, 'addPerson'])->whereNumber('tree');
});
