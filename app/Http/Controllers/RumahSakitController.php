<?php

namespace App\Http\Controllers;

use App\Services\RSSemantic;
use App\Services\WikidataService;
use App\Services\SIRANAPService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Pagination\LengthAwarePaginator;

class RumahSakitController extends Controller
{
    private function gabungkanFoto(array $dataRumahSakit): array
    {
        $path = public_path('data/rs_foto.json');
        $json = is_file($path) ? file_get_contents($path) : '[]';
        $dataFoto = collect(json_decode($json, true) ?? [])->keyBy('id');

        return collect($dataRumahSakit)
            ->map(function ($rs) use ($dataFoto) {
                $rs['foto'] = $dataFoto->get($rs['id'])['foto'] ?? asset('images/logo.png');
                return $rs;
            })
            ->all();
    }

    /** Beranda: mengambil pilihan dropdown lokasi dan jenis RS dari SPARQL. */
    public function beranda(RSSemantic $semantic)
    {
        try {
            $opsi = $semantic->opsiFilter();
        } catch (\Throwable $e) {
            report($e);
            $opsi = ['lokasi' => [], 'jenis' => []];
        }

        return view('home', compact('opsi'));
    }

    /** Index: COUNT dan data halaman dijalankan dengan query SPARQL masing-masing. */
    public function index(Request $request, RSSemantic $semantic)
    {
        $filter = [
            'q' => trim((string) $request->query('q', '')),
            'nama'        => (string) $request->query('nama', ''),
            'lokasi' => (string) $request->query('lokasi', ''),
            'jenis'       => (string) $request->query('jenis', ''),
            'tipe'        => (string) $request->query('tipe', ''),
            'kepemilikan' => (string) $request->query('kepemilikan', ''),
            'layanan'     => trim((string) $request->query('layanan', '')),
            'asuransi'    => (string) $request->query('asuransi', ''),
            'bpjs'        => $request->boolean('bpjs'),
            'dekat'       => ($request->filled('lat') && $request->filled('lon'))
                ? [(float) $request->query('lat'), (float) $request->query('lon')]
                : null,
        ];

        $q = $filter['q'];
        $adaFilter = collect($filter)->filter()->isNotEmpty();

        $perPage = 12;
        $page = max(1, (int) $request->query('page', 1));

        $hasil = $semantic->cariHalaman($filter, $page, $perPage);

        $rumahSakit = new LengthAwarePaginator(
            $this->gabungkanFoto($hasil['data']),
            $hasil['total'],
            $perPage,
            $hasil['halaman'],
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $opsi = $semantic->opsiFilter();
        $sparql = $semantic->queryCari;
        $sparqlCount = $semantic->queryHitung;

        return view('rumah-sakit.index', compact(
            'rumahSakit', 'q', 'filter', 'opsi', 'adaFilter', 'sparql', 'sparqlCount'
        ));
    }

    /** Detail rumah sakit menggunakan query SPARQL khusus halaman show. */
    public function show(string $id, RSSemantic $semantic, SIRANAPService $siranap, WikidataService $wikidata)
    {
        $rs = $semantic->temukan($id);

        abort_if(!$rs, 404);

        [$rs] = $this->gabungkanFoto([$rs]);

        $kamar = [];
        $errorKamar = null;

        if (!empty($rs['kodeSarana'])) {
            try {
                $kamar = $siranap->ambilKetersediaan($rs['kodeSarana']);
            } catch (\Throwable $e) {
                report($e);
                $errorKamar = 'Data kamar belum dapat dimuat.';
            }
        } else {
            $errorKamar = 'Kode rumah sakit belum tersedia.';
        }

        $infoKota = null;
        if (!empty($rs['lokasi'])) {
            try {
                $infoKota = $wikidata->infoWilayah($rs['lokasi']);
            } catch (\Throwable $e) {
                report($e);   // kalau gagal, bagian ini hilang tapi halaman tetap jalan
            }
        }

        $hasilWilayah = !empty($rs['lokasi'])
            ? $semantic->cariHalaman(['lokasi' => $rs['lokasi']], 1, 1)
            : ['total' => 0];

        $jumlahRsWilayah = (int) ($hasilWilayah['total'] ?? 0);

        return view('rumah-sakit.show',
            compact('rs', 'kamar', 'errorKamar', 'infoKota', 'jumlahRsWilayah'));
        }
}
