<?php

use App\Http\Controllers\Api\WorkoutSplitController;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\SessionTokenController;

Route::post('login', [SessionTokenController::class, 'store'])
    ->middleware('throttle:6,1');

Route::get('/me', function (Request $request) {
    $user = $request->user();

    return response()->json([
        'user' => [
            'name' => $user->name,
        ],
    ]);
})->middleware('auth:sanctum');

Route::post('logout', [SessionTokenController::class, 'destroy'])
    ->middleware('auth:sanctum');

Route::apiResource('workout-splits', WorkoutSplitController::class)
    ->names('api.workout-splits')
    ->only(['index', 'show'])
    ->middleware('throttle:60,1');

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::apiResource('workout-splits', WorkoutSplitController::class)
        ->names('api.workout-splits')
        ->only(['store', 'update', 'destroy']);
});
