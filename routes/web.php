<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FusekiController;

Route::get('/test-fuseki', [FusekiController::class, 'testQuery']);

Route::get('/', function () {
    return view('welcome');
});
