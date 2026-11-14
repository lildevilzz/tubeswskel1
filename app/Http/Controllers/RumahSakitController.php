<?php

namespace App\Http\Controllers;
use App\Services\SIRANAPService;
use App\Services\RoomService;

use App\Services\RSSemantic;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class RumahSakitController extends Controller
{
    private function gabungkanFoto(array $dataFuseki): array
    {
        $path = public_path('data/rs_foto.json');
        $json = is_file($path) ? file_get_contents($path) : '[]';
        $dataFoto = collect(json_decode($json, true) ?? [])->keyBy('id');

        return collect($dataFuseki)
            ->map(function ($rs) use ($dataFoto) {
                $rs['foto'] = $dataFoto->get($rs['id'])['foto'] ?? asset('images/logo.png');
                return $rs;
            })
            ->all();
    }

    /** Beranda: kirim opsi dropdown (dari Fuseki) ke view home. */
    public function beranda(RSSemantic $semantic)
    {
        try {
            $opsi = $semantic->opsiFilter();
        } catch (\Throwable $e) {
            report($e);   // Fuseki mati -> beranda tetap tampil, dropdown kosong
            $opsi = [];
        }

        return view('home', compact('opsi'));
    }

    public function index(Request $request, RSSemantic $semantic)
    {
        $filter = [
            'q'            => trim((string) $request->query('q', '')),
            'nama'         => (string) $request->query('nama', ''),
            'lokasi'       => (string) $request->query('lokasi', ''),
            'jenis'        => (string) $request->query('jenis', ''),
            'tipe'         => (string) $request->query('tipe', ''),
            'kepemilikan'  => (string) $request->query('kepemilikan', ''),
            'layanan'      => trim((string) $request->query('layanan', '')),
            'asuransi'     => (string) $request->query('asuransi', ''),
            'bpjs'         => $request->boolean('bpjs'),
        ];

        $q = $filter['q'];
        $adaFilter = collect($filter)->filter()->isNotEmpty();

        $data = $this->gabungkanFoto($semantic->cari($filter));
        $opsi = $semantic->opsiFilter();

        $perPage = 12;
        $page = LengthAwarePaginator::resolveCurrentPage();

        $rumahSakit = new LengthAwarePaginator(
            array_slice($data, ($page - 1) * $perPage, $perPage),
            count($data),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('rumah-sakit.index', compact('rumahSakit', 'q', 'filter', 'opsi', 'adaFilter'));
    }

    public function show( string $id, RSSemantic $semantic, SIRANAPService $siranap) {
        $rs = $semantic->temukan($id);

        abort_if(!$rs, 404);

        [$rs] = $this->gabungkanFoto([$rs]);

        $kamar = [];
        $errorKamar = null;

        if (!empty($rs['kodeSarana'])) {
            try {
                $kamar = $siranap->ambilKetersediaan(
                    $rs['kodeSarana']
                );
            } catch (\Throwable $e) {
                report($e);
                $errorKamar = 'Data kamar belum dapat dimuat.';
            }
        } else {
            $errorKamar = 'Kode rumah sakit belum tersedia.';
        }

        return view(
            'rumah-sakit.show',
            compact('rs', 'kamar', 'errorKamar')
        );
    }
}