<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FusekiController;
use App\Http\Controllers\RumahSakitController;
use App\Http\Controllers\DokterController;
use App\Http\Controllers\ChatbotController;

Route::get('/', [RumahSakitController::class, 'beranda'])
    ->name('home');

Route::post('/chatbot', ChatbotController::class)
    ->middleware('throttle:15,1')
    ->name('chatbot.send');

Route::get('/test-fuseki', [FusekiController::class, 'testQuery']);

Route::get('/rumah-sakit', [RumahSakitController::class, 'index'])
    ->name('rumah-sakit.index');

Route::get('/rumah-sakit/{id}', [RumahSakitController::class, 'show'])
    ->name('rumah-sakit.show');

Route::get('/dokter', [DokterController::class, 'index'])
    ->name('dokter.index');

Route::get('/dokter/{id}', [DokterController::class, 'show'])
    ->name('dokter.show');
