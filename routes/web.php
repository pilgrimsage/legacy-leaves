<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\HistoryController;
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

Route::middleware('auth')->prefix('trees/{tree}')->whereNumber('tree')->controller(FamilyController::class)->group(function () {
    Route::post('people/{person}', 'profile')->whereNumber('person');
    Route::get('people/{person}/photo', 'photo')->whereNumber('person');
    Route::post('links', 'connect');
    Route::delete('links/{link}', 'unlink')->whereNumber('link');
    Route::post('preview', 'preview')->middleware('throttle:15,1');
    Route::delete('preview', 'cancel');
    Route::post('confirm', 'confirm');
});

Route::middleware('auth')->prefix('trees/{tree}')->whereNumber('tree')->controller(HistoryController::class)->group(function () {
    Route::get('history', 'show');
    Route::get('people/{person}', 'show')->whereNumber('person');
    Route::post('history/{memory?}', 'save')->whereNumber('memory');
    Route::get('history/{memory}/files/{file}', 'file')->whereNumber(['memory', 'file']);
    Route::delete('history/{memory}/{file?}', 'remove')->whereNumber(['memory', 'file']);
});

Route::middleware('auth')->prefix('trees/{tree}/book')->whereNumber('tree')->controller(BookController::class)->group(function () {
    Route::get('/', 'studio')->name('studio');
    Route::post('/', 'save');
    Route::get('pdf', 'pdf')->middleware('throttle:12,1');
    Route::post('biography/{person}', 'biography')->whereNumber('person')->middleware('throttle:10,1');
});
