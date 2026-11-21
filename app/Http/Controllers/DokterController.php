<?php

namespace App\Http\Controllers;

use App\Services\DokterSemantic;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class DokterController extends Controller
{
    public function index(Request $request, DokterSemantic $semantic)
    {
        $filter = [
            'q'            => trim((string) $request->query('q', '')),
            'spesialisasi' => (string) $request->query('spesialisasi', ''),
            'lokasi'       => (string) $request->query('lokasi', ''),
            'hari'         => (string) $request->query('hari', ''),
            'rs'           => trim((string) $request->query('rs', '')),
        ];

        $q = $filter['q'];
        $adaFilter = collect($filter)->filter()->isNotEmpty();

        $perPage = 12;
        $page = max(1, (int) $request->query('page', 1));

        $hasil = $semantic->cariHalaman($filter, $page, $perPage);

        $dokter = new LengthAwarePaginator(
            $hasil['data'],
            $hasil['total'],
            $perPage,
            $hasil['halaman'],
            ['path' => $request->url(), 'query' => $request->query()]
        );

        try {
            $opsi = $semantic->opsiFilter();
        } catch (\Throwable $e) {
            report($e);
            $opsi = ['spesialisasi' => [], 'lokasi' => []];
        }

        $hariList = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $sparql = $semantic->queryCari;
        $sparqlCount = $semantic->queryHitung;

        return view('dokter.index', compact(
            'dokter', 'q', 'filter', 'opsi', 'hariList', 'adaFilter', 'sparql', 'sparqlCount'
        ));
    }

    public function show(string $id, DokterSemantic $semantic)
    {
        $dokter = $semantic->temukan($id);

        abort_if(!$dokter, 404);

        return view('dokter.show', compact('dokter'));
    }
}