<?php

use App\Http\Controllers\Api\V1\AgentRunController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BuyerController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MatchController;
use App\Http\Controllers\Api\V1\MaterialController;
use App\Http\Controllers\Api\V1\SalesOfferController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\TransactionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/dashboard/insights', [DashboardController::class, 'insights']);
        Route::get('/materials', [MaterialController::class, 'index']);

        Route::get('/stocks', [StockController::class, 'index']);
        Route::post('/stocks', [StockController::class, 'store']);
        Route::post('/stocks/photo-suggestion', [StockController::class, 'photoSuggestion'])->middleware('throttle:20,1');
        Route::get('/stocks/{id}', [StockController::class, 'show']);
        Route::patch('/stocks/{id}', [StockController::class, 'update']);
        Route::post('/stocks/{id}/adjustments', [StockController::class, 'adjust']);

        Route::get('/buyers', [BuyerController::class, 'index']);
        Route::post('/buyers', [BuyerController::class, 'store']);
        Route::get('/buyers/{id}', [BuyerController::class, 'show']);
        Route::patch('/buyers/{id}', [BuyerController::class, 'update']);
        Route::get('/buyers/{id}/offers', [BuyerController::class, 'offers']);
        Route::post('/buyers/{id}/offers', [BuyerController::class, 'storeOffer']);
        Route::patch('/buyer-offers/{id}', [BuyerController::class, 'updateOffer']);

        Route::post('/matches', [MatchController::class, 'store']);

        Route::post('/agent/parse-intent', [AgentRunController::class, 'parseIntent']);
        Route::get('/agent/runs', [AgentRunController::class, 'index']);
        Route::post('/agent/runs', [AgentRunController::class, 'store']);
        Route::get('/agent/runs/{id}', [AgentRunController::class, 'show']);
        Route::get('/agent/runs/{id}/stream', [AgentRunController::class, 'stream']);
        Route::post('/agent/runs/{id}/input', [AgentRunController::class, 'input']);
        Route::post('/agent/runs/{id}/ask', [AgentRunController::class, 'ask']);
        Route::post('/agent/runs/{id}/buyer-reply', [AgentRunController::class, 'buyerReply']);

        Route::get('/sales-offers', [SalesOfferController::class, 'index']);
        Route::post('/sales-offers', [SalesOfferController::class, 'store']);
        Route::get('/sales-offers/{id}', [SalesOfferController::class, 'show']);
        Route::patch('/sales-offers/{id}', [SalesOfferController::class, 'update']);
        Route::post('/sales-offers/{id}/request-approval', [SalesOfferController::class, 'requestApproval']);
        Route::post('/sales-offers/{id}/approve', [SalesOfferController::class, 'approve']);
        Route::post('/sales-offers/{id}/reject', [SalesOfferController::class, 'reject']);
        Route::post('/sales-offers/{id}/mark-sent', [SalesOfferController::class, 'markSent']);
        Route::post('/sales-offers/{id}/confirm', [SalesOfferController::class, 'confirm']);
        Route::post('/sales-offers/{id}/apply-buyer-reply', [SalesOfferController::class, 'applyBuyerReply']);

        Route::get('/transactions', [TransactionController::class, 'index']);
    });
});
