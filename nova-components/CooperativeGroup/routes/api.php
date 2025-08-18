<?php

use Illuminate\Support\Facades\Route;
use Setbc\CooperativeGroup\Http\Controllers\GroupController;

/*
|--------------------------------------------------------------------------
| Tool API Routes
|--------------------------------------------------------------------------
|
| Here is where you may register API routes for your tool. These routes
| are loaded by the ServiceProvider of your tool. They are protected
| by your tool's "Authorize" middleware by default. Now, go build!
|
*/

Route::prefix('cooperative-group')->group(function () {
    Route::get('/groups', [GroupController::class, 'index']);
    Route::post('/groups', [GroupController::class, 'store']);
    Route::get('/groups/{groupId}', [GroupController::class, 'show']);
    Route::delete('/groups/{groupId}', [GroupController::class, 'destroy']);
    
    Route::post('/groups/{groupId}/upload-cooperatives', [GroupController::class, 'uploadCooperatives']);
    Route::post('/groups/{groupId}/add-cooperatives', [GroupController::class, 'addCooperatives']);
    Route::delete('/groups/{groupId}/remove-cooperatives', [GroupController::class, 'removeCooperatives']);
    
    Route::get('/groups/{groupId}/analytics', [GroupController::class, 'analytics']);
    Route::get('/cooperatives', [GroupController::class, 'availableCooperatives']);
});