<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Cat\Controllers\AdminCatWebController;
use App\Modules\CatHunter\Controllers\AdminCatHunterWebController;
use App\Modules\CatSocial\Controllers\AdminSocialWebController;
use App\Modules\FeedingSpot\Controllers\AdminFeedingSpotController;
use App\Modules\FeedingSpot\Controllers\FeedingSpotController;
use App\Modules\IncidentReport\Controllers\AdminIncidentWebController;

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
    if ($user && $user->can('incident.view') && $user->can('incident.dispatch')) {
        return redirect('/admin/incidents');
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

// Master menu CatCare: panel admin modul insiden (Optimind). Akses diperiksa ulang di controller
// (incident.view + incident.dispatch; tutup/tolak/duplikat butuh incident.close).
Route::middleware(['auth', 'can:incident.dispatch'])->prefix('admin/incidents')->group(function () {
    Route::get('/', [AdminIncidentWebController::class, 'index'])->name('admin.incidents.index');
    Route::post('/caretakers', [AdminIncidentWebController::class, 'storeCaretaker'])->name('admin.incidents.caretakers.store');
    Route::post('/caretakers/{userId}/update', [AdminIncidentWebController::class, 'updateCaretaker'])->name('admin.incidents.caretakers.update');
    Route::post('/caretakers/{userId}/delete', [AdminIncidentWebController::class, 'deleteCaretaker'])->name('admin.incidents.caretakers.destroy');
    Route::post('/vets', [AdminIncidentWebController::class, 'storeVet'])->name('admin.incidents.vets.store');
    Route::post('/vets/{id}/update', [AdminIncidentWebController::class, 'updateVet'])->name('admin.incidents.vets.update');
    Route::post('/vets/{id}/delete', [AdminIncidentWebController::class, 'deleteVet'])->name('admin.incidents.vets.destroy');
    Route::get('/{id}', [AdminIncidentWebController::class, 'show'])->name('admin.incidents.show');
    Route::post('/{id}/verify', [AdminIncidentWebController::class, 'verify'])->name('admin.incidents.verify');
    Route::post('/{id}/urgency', [AdminIncidentWebController::class, 'urgency'])->name('admin.incidents.urgency');
    Route::post('/{id}/assign', [AdminIncidentWebController::class, 'assign'])->name('admin.incidents.assign');
    Route::post('/{id}/status', [AdminIncidentWebController::class, 'status'])->name('admin.incidents.status');
    Route::post('/{id}/close', [AdminIncidentWebController::class, 'close'])->name('admin.incidents.close');
});

Route::middleware(['auth', 'can:cat.curate'])->prefix('admin/social')->group(function () {
    Route::get('/', [AdminSocialWebController::class, 'index'])->name('admin.social.index');
    Route::post('/posts', [AdminSocialWebController::class, 'storePromotedPost'])->name('admin.social.posts.store');
    Route::post('/posts/{postId}/toggle-promote', [AdminSocialWebController::class, 'togglePromote'])->name('admin.social.posts.toggle-promote');
    Route::post('/posts/{postId}/delete', [AdminSocialWebController::class, 'deletePost'])->name('admin.social.posts.delete');
    Route::post('/posts/{postId}/restore', [AdminSocialWebController::class, 'restorePost'])->name('admin.social.posts.restore');
    Route::post('/post-comments/{commentId}/delete', [AdminSocialWebController::class, 'deletePostComment'])->name('admin.social.post-comments.delete');
    Route::post('/post-comments/{commentId}/restore', [AdminSocialWebController::class, 'restorePostComment'])->name('admin.social.post-comments.restore');
    Route::post('/cat-comments/{commentId}/delete', [AdminSocialWebController::class, 'deleteCatComment'])->name('admin.social.cat-comments.delete');
    Route::post('/cat-comments/{commentId}/restore', [AdminSocialWebController::class, 'restoreCatComment'])->name('admin.social.cat-comments.restore');
    Route::post('/users/{userId}/toggle-status', [AdminSocialWebController::class, 'toggleUserStatus'])->name('admin.social.users.toggle-status');
});
