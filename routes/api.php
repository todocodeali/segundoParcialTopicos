<?php

use App\Http\Controllers\Api\PredictionApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/predict', [PredictionApiController::class, 'store'])
        ->middleware(['prediction.token', 'prediction.available'])
        ->name('api.predict');
});
