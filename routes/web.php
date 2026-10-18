<?php

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\FusekiController;

Route::get('/test-fuseki', [FusekiController::class, 'testQuery']);

Route::get('/', function () {
    return view('home');
});

Route::get('/rumah-sakit', function (Request $request) {
    $semua = collect(json_decode(file_get_contents(public_path('data/rs_foto.json')), true));

    // pencarian: ?q=nama
    $q = trim((string) $request->query('q', ''));
    if ($q !== '') {
        $semua = $semua->filter(fn ($rs) => stripos($rs['nama'], $q) !== false);
    }

    // potong jadi halaman-halaman, 12 rumah sakit per halaman
    $perPage = 12;
    $page = LengthAwarePaginator::resolveCurrentPage();

    $rumahSakit = new LengthAwarePaginator(
        $semua->forPage($page, $perPage)->values(),
        $semua->count(),
        $perPage,
        $page,
        ['path' => $request->url(), 'query' => $request->query()]
    );

    return view('rumah-sakit.index', compact('rumahSakit', 'q'));
})->name('rumah-sakit.index');

Route::get('/rumah-sakit/{id}', function (string $id) {
    $rs = collect(json_decode(file_get_contents(public_path('data/rs_foto.json')), true))
        ->firstWhere('id', $id);

    abort_if(! $rs, 404);

    return view('rumah-sakit.show', compact('rs'));
})->name('rumah-sakit.show');