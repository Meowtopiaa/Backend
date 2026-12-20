<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Cat\Controllers\AdminCatWebController;
use App\Modules\CatAdoption\Controllers\AdminAdoptionWebController;
use App\Modules\CatHunter\Controllers\AdminCatHunterWebController;
use App\Modules\FeedingSpot\Controllers\AdminFeedingSpotController;
use App\Modules\FeedingSpot\Controllers\FeedingSpotController;

Route::get('/', function () {
    return response()->json([
        'message' => 'Welcome to Meowtopia API Backend',
        'api_docs' => '/api/v1',
    ]);
});

Route::get('/spots/{id}', [FeedingSpotController::class, 'publicSharePage'])->name('feeding.spots.share');

Route::get('/admin/login', [AdminFeedingSpotController::class, 'adminLogin'])->name('login');
Route::post('/admin/login', [AdminFeedingSpotController::class, 'adminAuthenticate'])->name('admin.login.submit');
Route::get('/admin', function () {
    $user = auth('web')->user();
    if ($user && ($user->can('spot.manage') || $user->can('feeding.review'))) {
        return redirect('/admin/feeding');
    }
    if ($user && ($user->can('cat.edit') || $user->can('cat.curate'))) {
        return redirect('/admin/cats');
    }
    if ($user && $user->can('game.config')) {
        return redirect('/admin/cat-hunter');
    }
    if ($user && $user->canAny(AdminAdoptionWebController::PERMISSIONS)) {
        return redirect('/admin/adoption');
    }

    return redirect('/admin/login');
})->middleware('auth')->name('admin.home');

Route::middleware('auth')->prefix('admin/cats')->group(function () {
    Route::middleware('can:cat.edit')->group(function () {
        Route::get('/', [AdminCatWebController::class, 'index'])->name('admin.cats.index');
        Route::post('/', [AdminCatWebController::class, 'store'])->name('admin.cats.store');
        Route::post('/{id}/update', [AdminCatWebController::class, 'update'])->name('admin.cats.update');
        Route::post('/{id}/photos', [AdminCatWebController::class, 'uploadPhotos'])->name('admin.cats.photos.store');
        Route::post('/{id}/photos/{photoId}/primary', [AdminCatWebController::class, 'setPrimaryPhoto'])->name('admin.cats.photos.primary');
        Route::post('/{id}/photos/{photoId}/delete', [AdminCatWebController::class, 'deletePhoto'])->name('admin.cats.photos.destroy');
        Route::post('/{id}/delete', [AdminCatWebController::class, 'destroy'])->name('admin.cats.destroy');
        Route::post('/{id}/restore', [AdminCatWebController::class, 'restore'])->name('admin.cats.restore');
        Route::get('/qr-sheet', [AdminCatWebController::class, 'printAllQrSheets'])->name('admin.cats.qr-sheet.all');
        Route::get('/{id}/qr-sheet', [AdminCatWebController::class, 'printQrSheet'])->name('admin.cats.qr-sheet');
        Route::get('/{id}/qr-download', [AdminCatWebController::class, 'downloadQr'])->name('admin.cats.qr-download');
    });
});

Route::middleware('auth')->prefix('admin/feeding')->group(function () {
    Route::post('/logout', [AdminFeedingSpotController::class, 'adminLogout'])->name('admin.logout');
    Route::get('/', [AdminFeedingSpotController::class, 'adminPreviewPanel']);

    Route::middleware('can:spot.manage')->group(function () {
        Route::post('/spots', [AdminFeedingSpotController::class, 'adminPreviewStoreSpot']);
        Route::post('/spots/{id}/update', [AdminFeedingSpotController::class, 'adminPreviewUpdateSpot']);
        Route::post('/spots/{id}/cats', [AdminFeedingSpotController::class, 'adminPreviewAttachCat']);
        Route::post('/spots/{id}/cats/{catId}/detach', [AdminFeedingSpotController::class, 'adminPreviewDetachCat']);
        Route::post('/settings', [AdminFeedingSpotController::class, 'adminPreviewUpdateSettings']);
        Route::get('/qr-sheet', [AdminFeedingSpotController::class, 'adminPreviewAllQrSheets']);
        Route::get('/spots/{id}/qr-sheet', [AdminFeedingSpotController::class, 'adminPreviewQrSheet']);
        Route::get('/spots/{id}/qr-download', [AdminFeedingSpotController::class, 'downloadSpotQr']);
    });

    Route::middleware('can:feeding.review')->group(function () {
        Route::get('/reviews/{id}', [AdminFeedingSpotController::class, 'adminPreviewReview']);
        Route::post('/activities/{id}/review', [AdminFeedingSpotController::class, 'adminPreviewSubmitReview']);
    });
});

Route::middleware(['auth', 'can:game.config'])->prefix('admin/cat-hunter')->group(function () {
    Route::get('/', [AdminCatHunterWebController::class, 'index'])->name('admin.cat-hunter.index');
    Route::post('/cats/{id}/reset-name', [AdminCatHunterWebController::class, 'resetCatName'])->name('admin.cat-hunter.reset-name');
});

// Panel admin adopsi (E-Nigma). Izin per bagian dicek di controller; keputusan
// diteruskan ke AdminAdoptionController agar aturannya sama dengan API admin.
Route::middleware('auth')->prefix('admin/adoption')->group(function () {
    Route::get('/', [AdminAdoptionWebController::class, 'index'])->name('admin.adoption.index');
    Route::get('/applications/{id}', [AdminAdoptionWebController::class, 'showApplication'])->name('admin.adoption.applications.show');
    Route::post('/applications/{id}/decision', [AdminAdoptionWebController::class, 'decideApplication'])->name('admin.adoption.applications.decide');
    Route::get('/returns/{id}', [AdminAdoptionWebController::class, 'showReturn'])->name('admin.adoption.returns.show');
    Route::post('/returns/{id}/decision', [AdminAdoptionWebController::class, 'decideReturn'])->name('admin.adoption.returns.decide');
    Route::post('/returns/{id}/verify', [AdminAdoptionWebController::class, 'verifyReturn'])->name('admin.adoption.returns.verify');
    Route::get('/issues/{id}', [AdminAdoptionWebController::class, 'showIssue'])->name('admin.adoption.issues.show');
    Route::post('/issues/{id}/handle', [AdminAdoptionWebController::class, 'handleIssue'])->name('admin.adoption.issues.handle');
    Route::post('/cats/{catId}/set-ready', [AdminAdoptionWebController::class, 'setReady'])->name('admin.adoption.cats.set-ready');
    Route::get('/media/{mediaId}', [AdminAdoptionWebController::class, 'media'])->name('admin.adoption.media');
});
