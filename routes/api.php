<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FarmerController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlotController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\SampleCollectionController;
use App\Http\Controllers\Api\SampleController;
use App\Http\Controllers\Api\TargetController;
use App\Http\Controllers\Api\FrontPageController;
use App\Http\Controllers\SampleDocumentController;
use Illuminate\Support\Facades\Route;

// ---- Public Auth ----
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,15');
Route::post('/auth/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:5,15');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,15');

// ---- Front Page (public - needed for maintenance mode check before login) ----
Route::get('/front-page', [FrontPageController::class, 'index']);

// ---- Authenticated ----
Route::middleware('auth:sanctum')->group(function () {

    // Auth
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::put('/user/profile', [AuthController::class, 'updateProfile']);
    Route::put('/user/password', [AuthController::class, 'updatePassword']);
    Route::post('/user/avatar', [AuthController::class, 'updateAvatar']);

    // Reference data
    Route::get('/soil-types', [ReferenceController::class, 'soilTypes']);
    Route::get('/crops', [ReferenceController::class, 'crops']);
    Route::get('/soil-colors', [ReferenceController::class, 'soilColors']);

    // ---- Sample Requests ----
    Route::middleware('role:Field Official|Lab Manager|Admin')->group(function () {
        Route::get('/notifications/pending-requests', [NotificationController::class, 'pendingRequests']);
        Route::get('/requests/{id}', [NotificationController::class, 'requestDetail']);
        Route::post('/requests/{id}/accept', [NotificationController::class, 'acceptRequest']);
        Route::post('/requests/{id}/prepare-farmer', [NotificationController::class, 'prepareFarmer']);
    });
    Route::get('/notifications', [NotificationController::class, 'listAll']);
    Route::get('/notifications/unread', [NotificationController::class, 'unreadNotifications']);
    Route::post('/notifications/register-device', [NotificationController::class, 'registerDevice']);
    Route::post('/notifications/mark-read', [NotificationController::class, 'markRead']);

    // ---- Farmers ----
    Route::middleware('permission:register-farmers')->group(function () {
        Route::get('/farmers', [FarmerController::class, 'index']);
        Route::get('/farmers/search', [FarmerController::class, 'search']);
        Route::get('/farmers/{id}', [FarmerController::class, 'show']);
        Route::get('/farmers/{id}/plots', [FarmerController::class, 'plots']);
        Route::post('/farmers', [FarmerController::class, 'store']);
    });

    // ---- Plots ----
    Route::post('/plots', [PlotController::class, 'store'])->middleware('permission:manage-plots');

    // ---- Locations ----
    Route::get('/locations/states', [LocationController::class, 'states']);
    Route::get('/locations/{parentId}/children', [LocationController::class, 'children']);
    Route::get('/locations/{id}/ancestors', [LocationController::class, 'ancestors']);

    // ---- My Samples ----
    Route::get('/samples', [SampleController::class, 'index']);
    Route::get('/samples/{sample}', [SampleController::class, 'show']);
    Route::get('/samples/{sample}/acknowledgement/pdf', [SampleDocumentController::class, 'acknowledgementPdf']);
    Route::get('/samples/{sample}/report/pdf', [SampleDocumentController::class, 'downloadReport']);

    // ---- Sample Collection ----
    Route::middleware('permission:collect-samples')->group(function () {
        Route::get('/qr-codes/available', [SampleCollectionController::class, 'availableQrCodes']);
        Route::post('/qr-codes/validate', [SampleCollectionController::class, 'validateQr']);
        Route::post('/samples/collect', [SampleCollectionController::class, 'collect']);
    });

    // ---- QR Code Generation & PDF (User End) ----
    Route::middleware('role:Field Official|Lab Manager|Lab Technician|Admin')->group(function () {
        Route::get('/qr-codes', [\App\Http\Controllers\Api\QrController::class, 'index']);
        Route::post('/qr-codes/generate', [\App\Http\Controllers\Api\QrController::class, 'generate']);
        Route::get('/qr-codes/pdf', [\App\Http\Controllers\Api\QrController::class, 'downloadPdf']);
    });

    // ---- Targets ----
    Route::get('/targets', [TargetController::class, 'index']);

    // ---- Covering Letter ----
    Route::middleware('role:Field Official|Lab Manager|Admin')->group(function () {
        Route::get('/covering-letter/data', [\App\Http\Controllers\Api\CoveringLetterController::class, 'getData']);
        Route::post('/covering-letter/pdf', [\App\Http\Controllers\Api\CoveringLetterController::class, 'generatePdf']);
        Route::post('/covering-letter/save-defaults', [\App\Http\Controllers\Api\CoveringLetterController::class, 'saveUserDefaults']);
        Route::post('/covering-letter/reset-defaults', [\App\Http\Controllers\Api\CoveringLetterController::class, 'resetUserDefaults']);
    });

    // ---- Dispatch Batches ----
    Route::middleware('role:Field Official|Lab Manager|Lab Technician|Admin')->group(function () {
        Route::get('/dispatch-batches', [\App\Http\Controllers\Api\DispatchBatchController::class, 'index']);
        Route::get('/dispatch-batches/{id}', [\App\Http\Controllers\Api\DispatchBatchController::class, 'show']);
        Route::get('/dispatch-batches/{id}/pdf', [\App\Http\Controllers\Api\DispatchBatchController::class, 'downloadPdf']);
        Route::delete('/dispatch-batches/{id}', [\App\Http\Controllers\Api\DispatchBatchController::class, 'destroy']);
    });
    Route::post('/dispatch-batches/{id}/receive', [\App\Http\Controllers\Api\DispatchBatchController::class, 'receive'])
        ->middleware('role:Lab Manager|Lab Technician|Admin');
});
