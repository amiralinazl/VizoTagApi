<?php

use Illuminate\Http\Request;
use App\Http\Controllers\Api\Public\BusinessController;
use Illuminate\Support\Facades\Route;

Route::prefix('public')->group(function () {
    Route::get('/business/{slug}', [BusinessController::class, 'show']);
});
