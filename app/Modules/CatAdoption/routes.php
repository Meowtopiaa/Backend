<?php

use App\Modules\CatAdoption\Controllers\AdminAdoptionController;
use App\Modules\CatAdoption\Controllers\AdoptionApplicationController;
use App\Modules\CatAdoption\Controllers\AdoptionController;
use App\Modules\CatAdoption\Controllers\FollowupController;
use App\Modules\CatAdoption\Controllers\IssueController;
use App\Modules\CatAdoption\Controllers\PickupController;
use App\Modules\CatAdoption\Controllers\ReturnController;
use App\Modules\CatAdoption\Middleware\EnsureEmailVerified;
use App\Modules\CatAdoption\Commands\SendFollowupRemindersCommand;
use App\Modules\Core\Middleware\RequireIdempotencyKey;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Scheduling\Schedule;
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
    Route::post('{id}/issues', [IssueController::class, 'store'])->middleware(RequireIdempotencyKey::class);
});

// Admin adopsi: izin per aksi dicek di controller (permission Spatie).
Route::prefix('admin/adoption')->middleware('auth:sanctum')->group(function () {
    Route::get('applications', [AdminAdoptionController::class, 'applications']);
    Route::post('applications/{id}/decision', [AdminAdoptionController::class, 'decide']);
    Route::post('cats/{catId}/set-ready', [AdminAdoptionController::class, 'setReady']);
    Route::post('returns/{id}/decision', [AdminAdoptionController::class, 'decideReturn']);
    Route::post('returns/{id}/verify', [AdminAdoptionController::class, 'verifyReturn']);
    Route::get('followups/overdue', [AdminAdoptionController::class, 'overdueFollowups']);
    Route::get('issues', [AdminAdoptionController::class, 'issues']);
    Route::get('returns', [AdminAdoptionController::class, 'returns']);
    Route::get('followups', [AdminAdoptionController::class, 'followups']);
    Route::get('decisions', [AdminAdoptionController::class, 'decisions']);
    Route::post('issues/{id}/handle', [AdminAdoptionController::class, 'handleIssue']);
});

view()->addNamespace('cat-adoption', __DIR__ . '/resources/views');

// ADP-14: pengingat harian 08:00 (zona waktu aplikasi). Server tetap butuh cron `php artisan schedule:run`.
if (app()->runningInConsole()) {
    Artisan::starting(fn ($artisan) => $artisan->resolve(SendFollowupRemindersCommand::class));
    app()->booted(fn () => app(Schedule::class)->command('adoption:send-followup-reminders')->dailyAt('08:00')->withoutOverlapping());
}
