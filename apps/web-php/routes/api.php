<?php

use App\Http\Controllers\ExternalCommentController;
use Illuminate\Support\Facades\Route;

Route::post('/v1/external/comments', [ExternalCommentController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('api.v1.external.comments.store');
