<?php

use App\Modules\CatAdoption\Controllers\AdminAdoptionController;
use App\Modules\CatAdoption\Controllers\AdoptionApplicationController;
use App\Modules\CatAdoption\Controllers\AdoptionController;
use App\Modules\CatAdoption\Controllers\FollowupController;
use App\Modules\CatAdoption\Controllers\PickupController;
use App\Modules\CatAdoption\Controllers\ReturnController;
use App\Modules\CatAdoption\Middleware\EnsureEmailVerified;
use App\Modules\Core\Middleware\RequireIdempotencyKey;
use Illuminate\Support\Facades\Route;

// PRD 8.6. EnsureEmailVerified berjalan sebelum Idempotency-Key agar 403 tidak tersimpan sebagai cache.
Route::prefix('adoption')->middleware(['auth:sanctum', EnsureEmailVerified::class])->group(function () {
    Route::get('cats', [AdoptionController::class, 'cats']);
    Route::get('mine', [AdoptionController::class, 'mine']);

    Route::post('applications', [AdoptionApplicationController::class, 'store'])->middleware(RequireIdempotencyKey::class);
    Route::get('applications/mine', [AdoptionApplicationController::class, 'mine']);
    Route::put('applications/{id}', [AdoptionApplicationController::class, 'update']);
    Route::post('applications/{id}/submit', [AdoptionApplicationController::class, 'submit'])->middleware(RequireIdempotencyKey::class);

    Route::post('pickups/start', [PickupController::class, 'start'])->middleware(RequireIdempotencyKey::class);
    Route::post('pickups/confirm', [PickupController::class, 'confirm'])->middleware(RequireIdempotencyKey::class);
    Route::post('pickups/{id}/cancel', [PickupController::class, 'cancel']);

    Route::post('{id}/followups', [FollowupController::class, 'store'])->middleware(RequireIdempotencyKey::class);
    Route::post('{id}/returns', [ReturnController::class, 'store'])->middleware(RequireIdempotencyKey::class);
    Route::post('{id}/returns/evidence', [ReturnController::class, 'evidence'])->middleware(RequireIdempotencyKey::class);
});

// Admin adopsi: izin per aksi dicek di controller (permission Spatie).
Route::prefix('admin/adoption')->middleware('auth:sanctum')->group(function () {
    Route::get('applications', [AdminAdoptionController::class, 'applications']);
    Route::post('applications/{id}/decision', [AdminAdoptionController::class, 'decide']);
    Route::post('cats/{catId}/set-ready', [AdminAdoptionController::class, 'setReady']);
    Route::post('returns/{id}/decision', [AdminAdoptionController::class, 'decideReturn']);
    Route::post('returns/{id}/verify', [AdminAdoptionController::class, 'verifyReturn']);
});
