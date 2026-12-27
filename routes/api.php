<?php

use App\Http\Controllers\SyncApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('sync')->middleware('sync.secret')->group(function () {
    Route::get('/pending', [SyncApiController::class, 'pending']);
    Route::post('/apply', [SyncApiController::class, 'apply']);
    Route::post('/mark-synced', [SyncApiController::class, 'markSynced']);
    Route::get('/delta', [SyncApiController::class, 'delta']);
});
