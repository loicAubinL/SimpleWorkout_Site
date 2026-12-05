<?php

use App\Http\Controllers\Api\WorkoutSplitController;
use Illuminate\Support\Facades\Route;

Route::apiResource('workout-splits', WorkoutSplitController::class)
    ->names('api.workout-splits')
    ->only(['index', 'show']);
