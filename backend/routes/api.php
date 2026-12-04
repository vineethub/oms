<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Organization-specific routes
Route::middleware(['auth:sanctum', 'organization'])
    ->prefix('organization')
    ->group(function () {

        Route::get('/profile', function (Request $request) {
            return response()->json([
                'organization' => $request->attributes->get('organization'),
            ]);
        });

    });
