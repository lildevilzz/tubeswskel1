<?php

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FusekiController;
use App\Http\Controllers\RumahSakitController;


Route::get('/test-fuseki', [FusekiController::class, 'testQuery']);

Route::get('/', function () {
    return view('home');
});

Route::get('/', [RumahSakitController::class, 'beranda'])->name('home');

Route::get('/test-fuseki', [FusekiController::class,'testQuery']);

Route::get('/rumah-sakit', [RumahSakitController::class, 'index'])->name('rumah-sakit.index');

Route::get('/rumah-sakit/{id}', [RumahSakitController::class, 'show'])->name('rumah-sakit.show');


