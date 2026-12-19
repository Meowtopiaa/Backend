<?php

use App\Modules\CatAdoption\Controllers\AdminAdoptionController;
use App\Modules\CatAdoption\Controllers\AdoptionApplicationController;
use App\Modules\CatAdoption\Controllers\AdoptionController;
use App\Modules\CatAdoption\Controllers\FollowupController;
use App\Modules\CatAdoption\Controllers\IssueController;
use App\Modules\CatAdoption\Controllers\PickupController;
use App\Modules\CatAdoption\Controllers\ReturnController;
use App\Modules\CatAdoption\Middleware\EnsureVerifiedStudent;
use App\Modules\Core\Middleware\RequireIdempotencyKey;
use Illuminate\Support\Facades\Route;

// PRD 8.6. EnsureVerifiedStudent (ADP-01) berjalan sebelum Idempotency-Key agar 403 tidak tersimpan sebagai cache.
Route::prefix('adoption')->middleware(['auth:sanctum', EnsureVerifiedStudent::class])->group(function () {
    Route::get('cats', [AdoptionController::class, 'cats']);
    Route::get('mine', [AdoptionController::class, 'mine']);

    Route::post('applications', [AdoptionApplicationController::class, 'store'])->middleware(RequireIdempotencyKey::class);
    Route::get('applications/mine', [AdoptionApplicationController::class, 'mine']);
    Route::put('applications/{id}', [AdoptionApplicationController::class, 'update']);
    Route::post('applications/{id}/submit', [AdoptionApplicationController::class, 'submit'])->middleware(RequireIdempotencyKey::class);

    Route::post('pickups/start', [PickupController::class, 'start'])->middleware(RequireIdempotencyKey::class);
    Route::post('pickups/confirm', [PickupController::class, 'confirm'])->middleware(RequireIdempotencyKey::class);

    // ADP-09, ADP-10: Follow-up
    Route::post('{adoptionId}/followups', [FollowupController::class, 'submit'])->middleware(RequireIdempotencyKey::class);

    // ADP-11, ADP-12: Return
    Route::post('{adoptionId}/returns', [ReturnController::class, 'request'])->middleware(RequireIdempotencyKey::class);
    Route::post('{adoptionId}/returns/proof', [ReturnController::class, 'uploadProof'])->middleware(RequireIdempotencyKey::class);

    // ADP-13: Issues
    Route::post('{adoptionId}/issues', [IssueController::class, 'store'])->middleware(RequireIdempotencyKey::class);
});

// Admin adopsi: izin per aksi dicek di controller (permission Spatie).
Route::prefix('admin/adoption')->middleware('auth:sanctum')->group(function () {
    Route::get('applications', [AdminAdoptionController::class, 'applications']);
    Route::post('applications/{id}/decision', [AdminAdoptionController::class, 'decide']);
    Route::post('cats/{catId}/set-ready', [AdminAdoptionController::class, 'setReady']);

    // ADP-11, ADP-12: Admin return
    Route::post('returns/{returnId}/decision', [AdminAdoptionController::class, 'decideReturn']);
    Route::post('returns/{returnId}/verify', [AdminAdoptionController::class, 'verifyReturn']);

    // ADP-13, ADP-15: Admin issues
    Route::get('issues', [AdminAdoptionController::class, 'issues']);
    Route::post('issues/{issueId}/handle', [AdminAdoptionController::class, 'handleIssue']);
});
