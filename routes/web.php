<?php

use App\Http\Controllers\Api;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// ---- Halaman publik
Route::view('/', 'landing')->name('landing');
Route::view('/player', 'player')->name('player');
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:10,1,masuk');
    Route::get('/daftar', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [AuthController::class, 'register'])->middleware('throttle:5,1,daftar');
});
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ---- Aplikasi Studio (Vue SPA)
Route::middleware('auth')->get('/studio/{any?}', fn () => view('studio'))->where('any', '.*')->name('studio');

// ---- API JSON (sesi + CSRF)
Route::middleware('auth')->prefix('api')->group(function () {
    Route::get('me', [Api\MeController::class, 'me']);
    Route::put('me', [Api\MeController::class, 'updateProfile']);
    Route::post('me/marketplace', [Api\MeController::class, 'connectMarketplace']);
    Route::get('dashboard', [Api\MeController::class, 'dashboard']);
    Route::get('templates', [Api\ProjectController::class, 'templates']);

    Route::post('projects', [Api\ProjectController::class, 'store']);
    Route::get('projects/{id}', [Api\ProjectController::class, 'show']);
    Route::put('projects/{id}', [Api\ProjectController::class, 'update']);
    Route::delete('projects/{id}', [Api\ProjectController::class, 'destroy']);
    Route::post('projects/{id}/archive', [Api\ProjectController::class, 'archive']);
    Route::post('projects/{id}/duplicate', [Api\ProjectController::class, 'duplicate']);
    Route::post('projects/{id}/objectives', [Api\ProjectController::class, 'saveObjective']);
    Route::put('projects/{id}/objectives/{oid}', [Api\ProjectController::class, 'saveObjective']);
    Route::delete('projects/{id}/objectives/{oid}', [Api\ProjectController::class, 'deleteObjective']);
    Route::get('projects/{id}/coverage', [Api\ProjectController::class, 'coverage']);
    Route::post('projects/{id}/sources', [Api\ProjectController::class, 'saveSource']);
    Route::put('projects/{id}/sources/{sid}', [Api\ProjectController::class, 'saveSource']);
    Route::delete('projects/{id}/sources/{sid}', [Api\ProjectController::class, 'deleteSource']);
    Route::get('projects/{id}/teachers', [Api\ProjectController::class, 'schoolTeachers']);
    Route::post('projects/{id}/collaborators', [Api\ProjectController::class, 'addCollaborator']);
    Route::delete('projects/{id}/collaborators/{cid}', [Api\ProjectController::class, 'removeCollaborator']);
    Route::get('projects/{id}/audit', [Api\ProjectController::class, 'audit']);

    Route::get('projects/{id}/pages', [Api\PageController::class, 'index']);
    Route::post('projects/{id}/pages', [Api\PageController::class, 'store']);
    Route::post('projects/{id}/pages/reorder', [Api\PageController::class, 'reorder']);
    Route::put('projects/{id}/pages/{pageId}', [Api\PageController::class, 'update']);
    Route::delete('projects/{id}/pages/{pageId}', [Api\PageController::class, 'destroy']);
    Route::post('projects/{id}/pages/{pageId}/duplicate', [Api\PageController::class, 'duplicate']);

    Route::get('projects/{id}/assets', [Api\AssetController::class, 'index']);
    Route::post('projects/{id}/assets', [Api\AssetController::class, 'upload'])->middleware('throttle:60,1,aset');
    Route::put('assets/{assetId}', [Api\AssetController::class, 'update']);
    Route::post('assets/{assetId}/replace', [Api\AssetController::class, 'replace']);
    Route::delete('assets/{assetId}', [Api\AssetController::class, 'destroy']);
    Route::get('assets/{assetId}/file', [Api\AssetController::class, 'file']);
    Route::get('assets/{assetId}/thumb', [Api\AssetController::class, 'thumb']);

    Route::get('projects/{id}/ai-jobs', [Api\AiController::class, 'index']);
    Route::post('projects/{id}/ai-jobs', [Api\AiController::class, 'store'])->middleware('throttle:10,1,ai');
    Route::get('ai-jobs/{jobId}', [Api\AiController::class, 'show']);
    Route::post('ai-jobs/{jobId}/cancel', [Api\AiController::class, 'cancel']);
    Route::post('ai-jobs/{jobId}/decision', [Api\AiController::class, 'decide']);

    Route::get('projects/{id}/validate', [Api\VersionController::class, 'validateDraft']);
    Route::get('projects/{id}/versions', [Api\VersionController::class, 'index']);
    Route::post('projects/{id}/versions', [Api\VersionController::class, 'lock']);
    Route::get('versions/{versionId}', [Api\VersionController::class, 'preview']);
    Route::post('versions/{versionId}/review', [Api\VersionController::class, 'requestReview']);
    Route::post('versions/{versionId}/export', [Api\VersionController::class, 'export']);
    Route::post('versions/{versionId}/publish', [Api\VersionController::class, 'publish']);
    Route::post('projects/{id}/marketplace-sync', [Api\VersionController::class, 'marketplaceSync']);
    Route::get('exports/{exportId}', [Api\VersionController::class, 'exportStatus']);
    Route::get('exports/{exportId}/download', [Api\VersionController::class, 'download']);
    Route::get('reviews', [Api\VersionController::class, 'reviewQueue']);
    Route::post('reviews/{reviewId}/decide', [Api\VersionController::class, 'decideReview']);
    Route::get('curation', [Api\VersionController::class, 'curationQueue']);
    Route::post('publish-requests/{reqId}/decide', [Api\VersionController::class, 'decidePublish']);
    Route::post('publish-requests/{reqId}/withdraw', [Api\VersionController::class, 'withdraw']);

    Route::get('projects/{id}/comments', [Api\CommentController::class, 'index']);
    Route::post('projects/{id}/comments', [Api\CommentController::class, 'store']);
    Route::post('comments/{commentId}/resolve', [Api\CommentController::class, 'resolve']);
    Route::delete('comments/{commentId}', [Api\CommentController::class, 'destroy']);

    Route::get('admin/schools', [Api\AdminController::class, 'schools']);
    Route::post('admin/schools', [Api\AdminController::class, 'saveSchool']);
    Route::put('admin/schools/{id}', [Api\AdminController::class, 'saveSchool']);
    Route::post('admin/schools/{id}/code', [Api\AdminController::class, 'regenerateCode']);
    Route::get('admin/schools/{id}/members', [Api\AdminController::class, 'members']);
    Route::post('admin/schools/{id}/members', [Api\AdminController::class, 'addMember']);
    Route::put('admin/schools/{id}/members/{memberId}', [Api\AdminController::class, 'updateMember']);
    Route::post('admin/schools/{id}/members/{memberId}/reset', [Api\AdminController::class, 'resetPassword']);
    Route::get('admin/users', [Api\AdminController::class, 'users']);
    Route::put('admin/users/{userId}', [Api\AdminController::class, 'updateUser']);
    Route::get('admin/stats', [Api\AdminController::class, 'stats']);
});
