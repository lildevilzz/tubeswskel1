<?php

namespace App\Http\Controllers;

use App\Services\RSSemantic;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class RumahSakitController extends Controller
{
    private function gabungkanFoto(array $dataFuseki): array
    {
        $path = public_path('data/rs_foto.json');

        $json = is_file($path)
            ? file_get_contents($path)
            : '[]';

        $daftarFoto = json_decode($json, true) ?? [];

        $dataFoto = collect($daftarFoto)->keyBy('id');

        return collect($dataFuseki)
            ->map(function ($rs) use ($dataFoto) {
                $foto = $dataFoto->get($rs['id']);

                $rs['foto'] = $foto['foto']
                    ?? asset('images/logo.png');

                return $rs;
            })
            ->all();
    }

    public function index(Request $request, RSSemantic $semantic)
    {
        $q = trim((string) $request->query('q', ''));

        // Ambil data utama dari Fuseki.
        $data = $semantic->cari($q);

        // Gabungkan foto dari JSON lokal.
        $data = $this->gabungkanFoto($data);

        $perPage = 12;
        $page = LengthAwarePaginator::resolveCurrentPage();

        $rumahSakit = new LengthAwarePaginator(
            array_slice($data, ($page - 1) * $perPage, $perPage),
            count($data),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view(
            'rumah-sakit.index',
            compact('rumahSakit', 'q')
        );
    }

    public function show(string $id, RSSemantic $semantic)
    {
        // Cari rumah sakit dari Fuseki.
        $data = $semantic->cari();

        // Gabungkan foto dari JSON sebelum mencari detail.
        $data = $this->gabungkanFoto($data);

        $rs = collect($data)->firstWhere('id', $id);

        abort_if(!$rs, 404);

        return view('rumah-sakit.show', compact('rs'));
    }
}
