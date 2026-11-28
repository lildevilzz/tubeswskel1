<?php

namespace App\Http\Controllers;

use App\Services\RSSemantic;
use App\Services\DokterSemantic;
use App\Services\SIRANAPService;
use App\Services\WikidataService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class RumahSakitController extends Controller
{
    /**
     * Menggabungkan foto lokal rumah sakit dari public/data/rs_foto.json.
     * Jika foto tidak tersedia, gunakan logo default.
     */
    private function gabungkanFoto(array $dataRumahSakit): array
    {
        $path = public_path('data/rs_foto.json');

        $json = is_file($path)
            ? file_get_contents($path)
            : '[]';

        $dataFoto = collect(json_decode($json, true) ?? [])
            ->keyBy('id');

        return collect($dataRumahSakit)
            ->map(function (array $rs) use ($dataFoto) {
                $foto = $dataFoto->get($rs['id']);

                $rs['foto'] = $foto['foto']
                    ?? asset('images/logo.png');

                return $rs;
            })
            ->all();
    }

    /**
     * Beranda.
     * Mengambil opsi filter langsung dari Fuseki.
     */
    public function beranda(RSSemantic $semantic)
    {
        try {
            $opsi = $semantic->opsiFilter();
        } catch (\Throwable $e) {
            report($e);

            $opsi = [
                'lokasi' => [],
                'jenis' => [],
                'tipe' => [],
                'kepemilikan' => [],
                'layanan' => [],
                'asuransi' => [],
            ];
        }

        return view('home', compact('opsi'));
    }

    /**
     * Halaman daftar rumah sakit.
     *
     * Semua parameter filter dikirim ke RSSemantic.
     * Filtering sebenarnya dilakukan oleh SPARQL/Fuseki,
     * bukan dengan memfilter hasil di PHP.
     */
    public function index(Request $request, RSSemantic $semantic)
    {
        /*
         * ============================================================
         * KOORDINAT PENGGUNA
         * ============================================================
         */

        $lat = $request->filled('lat')
            ? filter_var($request->query('lat'), FILTER_VALIDATE_FLOAT)
            : false;

        $lon = $request->filled('lon')
            ? filter_var($request->query('lon'), FILTER_VALIDATE_FLOAT)
            : false;

        $koordinatValid =
            $lat !== false &&
            $lon !== false &&
            $lat >= -90 &&
            $lat <= 90 &&
            $lon >= -180 &&
            $lon <= 180;

        /*
         * ============================================================
         * FILTER
         * ============================================================
         */

        $filter = [
            'q' => trim((string) $request->query('q', '')),

            'nama' => trim((string) $request->query('nama', '')),

            'lokasi' => trim((string) $request->query('lokasi', '')),

            'jenis' => trim((string) $request->query('jenis', '')),

            'tipe' => trim((string) $request->query('tipe', '')),

            'kepemilikan' => trim(
                (string) $request->query('kepemilikan', '')
            ),

            'layanan' => trim(
                (string) $request->query('layanan', '')
            ),

            'asuransi' => trim(
                (string) $request->query('asuransi', '')
            ),

            'bpjs' => $request->boolean('bpjs'),

            'spesialis' => trim((string) $request->query('spesialis', '')),
            'hari' => trim((string) $request->query('hari', '')),

            /*
             * Jika browser berhasil mendapatkan GPS,
             * koordinat dikirim ke RSSemantic.
             *
             * RSSemantic nanti bertugas menghitung dan
             * mengurutkan berdasarkan jarak.
             */
            'dekat' => $koordinatValid
                ? [(float) $lat, (float) $lon]
                : null,
        ];

        $q = $filter['q'];

        /*
         * Jangan memakai collect()->filter() secara mentah untuk
         * menentukan filter aktif karena nilai boolean/array perlu
         * diperlakukan secara eksplisit.
         */
        $adaFilter =
            $filter['q'] !== '' ||
            $filter['nama'] !== '' ||
            $filter['lokasi'] !== '' ||
            $filter['jenis'] !== '' ||
            $filter['tipe'] !== '' ||
            $filter['kepemilikan'] !== '' ||
            $filter['layanan'] !== '' ||
            $filter['asuransi'] !== '' ||
            $filter['bpjs'] === true ||
            $filter['spesialis'] !== '' ||
            $filter['hari'] !== '' ||
            $filter['dekat'] !== null;

        /*
         * ============================================================
         * PAGINATION
         * ============================================================
         */

        $perPage = 12;

        $page = max(
            1,
            (int) $request->query('page', 1)
        );

        /*
         * Query COUNT dan query data dilakukan oleh RSSemantic.
         */
        $hasil = $semantic->cariHalaman(
            $filter,
            $page,
            $perPage
        );

        /*
         * Tambahkan foto setelah data diperoleh dari Fuseki.
         */
        $dataRumahSakit = $this->gabungkanFoto(
            $hasil['data'] ?? []
        );

        /*
         * Laravel paginator.
         */
        $rumahSakit = new LengthAwarePaginator(
            $dataRumahSakit,
            (int) ($hasil['total'] ?? 0),
            (int) ($hasil['perHalaman'] ?? $perPage),
            (int) ($hasil['halaman'] ?? $page),
            [
                'path' => $request->url(),

                /*
                 * Pertahankan semua filter ketika pindah halaman.
                 */
                'query' => $request->except('page'),
            ]
        );

        /*
         * ============================================================
         * OPSI FILTER
         * ============================================================
         */

        try {
            $opsi = $semantic->opsiFilter();
        } catch (\Throwable $e) {
            report($e);

            /*
             * Halaman daftar tetap dapat dibuka meskipun query
             * opsi dropdown sedang gagal.
             */
            $opsi = [
                'lokasi' => [],
                'jenis' => [],
                'tipe' => [],
                'kepemilikan' => [],
                'layanan' => [],
                'asuransi' => [],
            ];
        }

        /*
         * Query disediakan untuk kebutuhan debug/demo.
         */
        $sparql = $semantic->queryCari;
        $sparqlCount = $semantic->queryHitung;

        return view(
            'rumah-sakit.index',
            compact(
                'rumahSakit',
                'q',
                'filter',
                'opsi',
                'adaFilter',
                'sparql',
                'sparqlCount'
            )
        );
    }

    /**
     * Halaman detail rumah sakit.
     */
    public function show(
        string $id,
        RSSemantic $semantic,
        SIRANAPService $siranap,
        WikidataService $wikidata,
        DokterSemantic $dokterService
    ) {
        /*
         * ============================================================
         * DATA UTAMA RUMAH SAKIT
         * ============================================================
         */

        $rs = $semantic->temukan($id);

        abort_if(!$rs, 404);

        [$rs] = $this->gabungkanFoto([$rs]);

        /*
         * ============================================================
         * KETERSEDIAAN KAMAR SIRANAP
         * ============================================================
         */

        $kamar = [];
        $errorKamar = null;

        if (!empty($rs['kodeSarana'])) {
            try {
                $kamar = $siranap->ambilKetersediaan(
                    $rs['kodeSarana']
                );
            } catch (\Throwable $e) {
                report($e);

                $errorKamar =
                    'Data kamar belum dapat dimuat.';
            }
        } else {
            $errorKamar =
                'Kode rumah sakit belum tersedia.';
        }

        /*
         * ============================================================
         * INFORMASI WILAYAH DARI WIKIDATA
         * ============================================================
         */

        $infoKota = null;

        if (!empty($rs['lokasi'])) {
            try {
                $infoKota = $wikidata->infoWilayah(
                    $rs['lokasi']
                );
            } catch (\Throwable $e) {
                report($e);

                /*
                 * Gagal mengambil Wikidata tidak boleh membuat
                 * halaman detail ikut gagal.
                 */
                $infoKota = null;
            }
        }

        /*
         * Jumlah rumah sakit di wilayah yang sama.
         * Gunakan total dari cariHalaman(), dengan fallback jika Fuseki gagal.
         */

        $jumlahRsWilayah = 0;

        if (!empty($rs['lokasi'])) {
            try {
                $hasilWilayah = $semantic->cariHalaman(
                    [
                        'lokasi' => $rs['lokasi'],
                    ],
                    1,
                    1
                );

                $jumlahRsWilayah = (int) (
                    $hasilWilayah['total'] ?? 0
                );
            } catch (\Throwable $e) {
                report($e);

                $jumlahRsWilayah = 0;
            }
        }

        $dokterList = [];

        try {
            $dokterList = $dokterService->berdasarkanRumahSakit($id, 100);
        } catch (\Throwable $e) {
            report($e);
        }

        return view(
            'rumah-sakit.show',
            compact(
                'rs',
                'kamar',
                'errorKamar',
                'infoKota',
                'jumlahRsWilayah',
                'dokterList'
            )
        );

    }
}