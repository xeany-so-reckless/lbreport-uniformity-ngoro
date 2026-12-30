<?php

use App\Http\Controllers\LbReport\AuthController as LbReportAuthController;
use App\Http\Controllers\LbReport\LbReportController;
use App\Http\Controllers\Uniformity\UniformityController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('dashboard');

// ==================== UNIFORMITY ====================
Route::prefix('uniformity')->name('uniformity.')->group(function () {
    Route::get('/', [UniformityController::class, 'index'])->name('index');
    Route::get('/data', [UniformityController::class, 'data'])->name('data');
    Route::get('/po-list', [UniformityController::class, 'poList'])->name('po-list');
    Route::get('/dta-by-rit', [UniformityController::class, 'dtaByRit'])->name('dta-by-rit');
    Route::post('/verify-pin', [UniformityController::class, 'verifyPin'])->middleware('throttle:10,1')->name('verify-pin');
    Route::get('/rits/samples', [UniformityController::class, 'samples'])->name('rits.samples');
    Route::post('/rits', [UniformityController::class, 'store'])->name('rits.store');
});

// ==================== REPORT LB ====================
Route::prefix('report-lb')->name('lbreport.')->group(function () {
    // Dashboard terbuka tanpa login
    Route::get('/', [LbReportController::class, 'dashboard'])->name('dashboard');
    Route::get('/rekap-data', [LbReportController::class, 'rekap'])->name('rekap-data');
    Route::get('/detail', [LbReportController::class, 'detail'])->name('detail');

    Route::middleware('guest.lbreport')->group(function () {
        Route::get('/login', [LbReportAuthController::class, 'showLogin'])->name('login');
        Route::post('/login', [LbReportAuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
    });

    Route::middleware(['auth:tally', 'role:supervisor', 'no-cache'])->group(function () {
        Route::post('/logout', [LbReportAuthController::class, 'logout'])->name('logout');
        Route::get('/workspace', [LbReportController::class, 'workspace'])->name('workspace');

        Route::post('/sebelum', [LbReportController::class, 'storeSebelum'])->name('sebelum.store');
        Route::get('/sebelum/{penerimaan}', [LbReportController::class, 'showSebelum'])->whereNumber('penerimaan')->name('sebelum.show');
        Route::put('/sebelum/{penerimaan}', [LbReportController::class, 'updateSebelum'])->whereNumber('penerimaan')->name('sebelum.update');
        Route::post('/setelah', [LbReportController::class, 'storeSetelah'])->name('setelah.store');
        Route::post('/hanging', [LbReportController::class, 'storeHanging'])->name('hanging.store');

        Route::get('/daftar-po', [LbReportController::class, 'daftarPo'])->name('daftar-po');
        Route::get('/daftar-rit-po', [LbReportController::class, 'daftarRitByPo'])->name('daftar-rit-po');
        Route::get('/ekor-netto-hanging', [LbReportController::class, 'ekorNettoHanging'])->name('ekor-netto-hanging');
        Route::get('/detail-hanging', [LbReportController::class, 'detailHangingLengkap'])->name('detail-hanging');
        Route::get('/ritase', [LbReportController::class, 'ritase'])->name('ritase');
    });
});