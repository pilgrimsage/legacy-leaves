<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SharingController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\TreeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [BillingController::class, 'home']);
Route::middleware('guest')->group(function () {
    Route::inertia('/login', 'Auth', ['register' => false])->name('login');
    Route::inertia('/register', 'Auth', ['register' => true]);
    Route::post('/login', [SessionController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/register', [SessionController::class, 'register'])->middleware('throttle:5,1');
});
Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('/trees', [TreeController::class, 'index'])->name('trees');
    Route::post('/trees', [TreeController::class, 'store']);
    Route::get('/trees/{tree}', [TreeController::class, 'show'])->whereNumber('tree')->name('tree');
    Route::post('/trees/{tree}/people', [TreeController::class, 'addPerson'])->whereNumber('tree');
});

Route::middleware(['auth', 'verified'])->prefix('trees/{tree}')->whereNumber('tree')->controller(FamilyController::class)->group(function () {
    Route::post('people/{person}', 'profile')->whereNumber('person');
    Route::get('people/{person}/photo', 'photo')->whereNumber('person');
    Route::post('links', 'connect');
    Route::delete('links/{link}', 'unlink')->whereNumber('link');
    Route::post('preview', 'preview')->middleware('throttle:15,1');
    Route::delete('preview', 'cancel');
    Route::post('confirm', 'confirm');
});

Route::middleware(['auth', 'verified'])->prefix('trees/{tree}')->whereNumber('tree')->controller(HistoryController::class)->group(function () {
    Route::get('history', 'show');
    Route::get('people/{person}', 'show')->whereNumber('person');
    Route::post('history/{memory?}', 'save')->whereNumber('memory');
    Route::get('history/{memory}/files/{file}', 'file')->whereNumber(['memory', 'file']);
    Route::delete('history/{memory}/{file?}', 'remove')->whereNumber(['memory', 'file']);
});

Route::middleware(['auth', 'verified'])->prefix('trees/{tree}/book')->whereNumber('tree')->controller(BookController::class)->group(function () {
    Route::get('/', 'studio')->name('studio');
    Route::post('/', 'save');
    Route::get('pdf', 'pdf')->middleware('throttle:12,1');
    Route::post('biography/{person}', 'biography')->whereNumber('person')->middleware('throttle:10,1');
});

Route::middleware('guest')->group(function () {
    Route::inertia('/forgot-password', 'Recovery', ['mode' => 'forgot'])->name('password.request');
    Route::post('/forgot-password', [AccountController::class, 'forgot'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AccountController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [AccountController::class, 'reset'])->middleware('throttle:5,1')->name('password.update');
});
Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'logout']);
    Route::inertia('/verify-email', 'Recovery', ['mode' => 'verify'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [AccountController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verification-notification', [AccountController::class, 'resend'])->middleware('throttle:3,1')->name('verification.send');
});
Route::middleware(['auth', 'verified', 'can:administer'])->group(function () {
    Route::get('/admin', [AdminController::class, 'index']);
    Route::post('/admin/users/{id}', [AdminController::class, 'update'])->whereNumber('id');
});

Route::controller(BillingController::class)->group(function () {
    Route::post('/billing/razorpay', 'webhook');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::get('/account', 'account');
        Route::post('/account', 'settings');
        Route::post('/account/read', 'read');
        Route::post('/account/checkout', 'checkout')->middleware('throttle:5,1');
        Route::get('/account/invoices/{id}', 'invoice')->whereNumber('id');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('trees/{tree}/tools')->whereNumber('tree')->controller(TransferController::class)->group(function () {
        Route::get('/', 'index')->name('tools');
        Route::get('export', 'export');
        Route::post('preview', 'preview')->middleware('throttle:10,1');
        Route::delete('preview', 'cancel');
        Route::post('apply', 'apply');
        Route::post('undo/{change}', 'undo')->whereNumber('change');
    });
    Route::controller(SharingController::class)->group(function () {
        Route::post('trees/{tree}/invite', 'invite')->whereNumber('tree')->middleware('throttle:15,1');
        Route::delete('trees/{tree}/invite/{invite}', 'revoke')->whereNumber(['tree', 'invite']);
        Route::post('shared/{invite}', 'accept')->whereNumber('invite');
        Route::get('shared/{invite}', 'view')->whereNumber('invite')->name('shared');
    });
});
