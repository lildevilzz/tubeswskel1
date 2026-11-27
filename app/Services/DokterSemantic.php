<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class DokterSemantic
{
    public ?string $queryCari = null;
    public ?string $queryHitung = null;

    // =====================================================================
    // API PUBLIK
    // =====================================================================

    /** Pencarian + paginasi dokter (nama, spesialisasi, rumah sakit, lokasi, hari praktik). */
    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);

        $this->queryCari   = $this->queryIndexStatis();
        $this->queryHitung = $this->queryIndexHitungStatis();

        $kandidat = $this->petakan($this->jalankan($this->queryCari));

        $q = trim((string) ($filter['q'] ?? ''));
        $kataList = $q !== ''
            ? preg_split('/[\s,.\/]+/u', mb_strtolower($q, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY)
            : [];

        $hasil = [];
        foreach ($kandidat as $dokter) {
            if (!$this->cocokFilter($dokter, $filter)) {
                continue;
            }

            if ($kataList) {
                $skor = $this->hitungSkor($dokter, $kataList);
                if ($skor === null) {
                    continue;
                }
                $dokter['skor'] = $skor;
            }

            unset($dokter['_hari']);
            $hasil[] = $dokter;
        }

        if ($kataList && $hasil) {
            usort($hasil, fn (array $a, array $b) =>
                ($b['skor'] ?? 0) <=> ($a['skor'] ?? 0)
                ?: strcmp((string) $a['nama'], (string) $b['nama'])
                ?: strcmp((string) $a['id'], (string) $b['id'])
            );
        }

        $total    = count($hasil);
        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman  = min(max(1, $halaman), $terakhir);

        return [
            'data'            => array_slice($hasil, ($halaman - 1) * $perHalaman, $perHalaman),
            'total'           => $total,
            'halaman'         => $halaman,
            'perHalaman'      => $perHalaman,
            'halamanTerakhir' => $terakhir,
        ];
    }

    /** Detail 1 dokter beserta daftar jadwal terstruktur (hari & jam). */
    public function temukan(string $id): ?array
    {
        $iri = $this->buatIri($id);
        if ($iri === null) {
            return null;
        }

        $hasil = $this->petakan($this->jalankan($this->queryDetail($iri)));
        if (empty($hasil)) {
            return null;
        }

        $dokter = $hasil[0];
        unset($dokter['_hari']);
        $dokter['jadwalList'] = $this->ambilJadwal($iri);

        return $dokter;
    }

    /** Daftar dokter yang berpraktik di satu rumah sakit tertentu. */
    public function berdasarkanRumahSakit(string $rsId, int $limit = 50): array
    {
        $iri = $this->buatIri($rsId);
        if ($iri === null) {
            return [];
        }

        return array_map(function (array $d) {
            unset($d['_hari']);
            return $d;
        }, $this->petakan($this->jalankan($this->queryBerdasarkanRumahSakit($iri, max(1, $limit)))));
    }

    /** Opsi dropdown spesialisasi & lokasi langsung dari graf RDF. */
    public function opsiFilter(): array
    {
        return [
            'spesialisasi' => $this->ambilOpsi($this->queryOpsiSpesialisasi(), true),
            'lokasi'       => $this->ambilOpsi($this->queryOpsiLokasi(), false),
        ];
    }

    // =====================================================================
    // QUERY SPARQL STATIS (masing-masing berdiri sendiri)
    // =====================================================================

    private function queryIndexStatis(): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT DISTINCT ?id ?nama ?spesialisasi ?subspesialisasi ?jadwalText ?rsId ?rsNama ?kabKota ?hariList
        WHERE {
            ?id a rs:Dokter ;
                schema:name ?nama .

            FILTER(STR(?nama) != "" && STR(?nama) != "-")

            OPTIONAL {
                ?id rs:spesialisasi ?sp .
                OPTIONAL { ?sp rdfs:label ?lsp }
                BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?spesialisasi)
            }

            OPTIONAL { ?id rs:subspesialisasi ?subspesialisasi }
            OPTIONAL { ?id rs:jadwalText ?jadwalText }

            OPTIONAL {
                ?id rs:bekerjaDi ?rsId .
                OPTIONAL { ?rsId schema:name ?rsNama }
                OPTIONAL {
                    ?rsId rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }
                    BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }
            }

            OPTIONAL {
                SELECT ?id (GROUP_CONCAT(DISTINCT ?hp; separator="|") AS ?hariList)
                WHERE {
                    ?id rs:memilikiJadwal ?j .
                    ?j rs:hariPraktik ?hp .
                }
                GROUP BY ?id
            }
        }
        ORDER BY ?nama ?id
        SPARQL;
    }

    private function queryIndexHitungStatis(): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT (COUNT(DISTINCT ?id) AS ?total)
        WHERE {
            ?id a rs:Dokter ;
                schema:name ?nama .

            FILTER(STR(?nama) != "" && STR(?nama) != "-")
        }
        SPARQL;
    }

    private function queryDetail(string $iri): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT DISTINCT ?id ?nama ?spesialisasi ?subspesialisasi ?jadwalText
                        ?rsId ?rsNama ?kabKota ?alamat ?telepon ?sumberUrl ?isDummyData
        WHERE {
            VALUES ?id { {$iri} }

            ?id a rs:Dokter ;
                schema:name ?nama .

            OPTIONAL {
                ?id rs:spesialisasi ?sp .
                OPTIONAL { ?sp rdfs:label ?lsp }
                BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?spesialisasi)
            }

            OPTIONAL { ?id rs:subspesialisasi ?subspesialisasi }
            OPTIONAL { ?id rs:jadwalText ?jadwalText }
            OPTIONAL { ?id rs:sumberUrl ?sumberUrl }
            OPTIONAL { ?id rs:isDummyData ?isDummyData }

            OPTIONAL {
                ?id rs:bekerjaDi ?rsId .
                OPTIONAL { ?rsId schema:name ?rsNama }
                OPTIONAL { ?rsId schema:streetAddress ?alamat }
                OPTIONAL { ?rsId schema:telephone ?telepon }
                OPTIONAL {
                    ?rsId rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }
                    BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }
            }
        }
        SPARQL;
    }

    private function queryJadwal(string $iri): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT DISTINCT ?hari ?jam
        WHERE {
            {$iri} rs:memilikiJadwal ?j .
            OPTIONAL { ?j rs:hariPraktik ?hari }
            OPTIONAL { ?j rs:jamPraktik ?jam }
        }
        SPARQL;
    }

    private function queryBerdasarkanRumahSakit(string $rsIri, int $limit): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT DISTINCT ?id ?nama ?spesialisasi ?subspesialisasi ?jadwalText ?rsId ?rsNama ?kabKota
        WHERE {
            VALUES ?rsId { {$rsIri} }

            ?id a rs:Dokter ;
                schema:name ?nama ;
                rs:bekerjaDi ?rsId .

            OPTIONAL { ?rsId schema:name ?rsNama }

            OPTIONAL {
                ?rsId rs:kabKota ?kota .
                OPTIONAL { ?kota rdfs:label ?lk }
                BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
            }

            OPTIONAL {
                ?id rs:spesialisasi ?sp .
                OPTIONAL { ?sp rdfs:label ?lsp }
                BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?spesialisasi)
            }

            OPTIONAL { ?id rs:subspesialisasi ?subspesialisasi }
            OPTIONAL { ?id rs:jadwalText ?jadwalText }
        }
        ORDER BY ?spesialisasi ?nama
        LIMIT {$limit}
        SPARQL;
    }

    private function queryOpsiSpesialisasi(): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT DISTINCT ?nilai
        WHERE {
            ?d a rs:Dokter ;
               rs:spesialisasi ?sp .
            OPTIONAL { ?sp rdfs:label ?lsp }
            BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?nilai)
            FILTER(STRLEN(STR(?nilai)) > 0)
        }
        ORDER BY ?nilai
        SPARQL;
    }

    private function queryOpsiLokasi(): string
    {
        return $this->prefixes() . <<<SPARQL
        SELECT DISTINCT ?nilai
        WHERE {
            ?d a rs:Dokter ;
               rs:bekerjaDi ?rs .
            ?rs rs:kabKota ?kota .
            OPTIONAL { ?kota rdfs:label ?lk }
            BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?nilai)
            FILTER(STRLEN(STR(?nilai)) > 0)
        }
        ORDER BY ?nilai
        SPARQL;
    }

    // =====================================================================
    // FILTER & SKOR DI PHP
    // =====================================================================

    private function cocokFilter(array $dokter, array $filter): bool
    {
        if (!empty($filter['spesialisasi'])) {
            $target = mb_strtolower($this->bersihkanLabel((string) $filter['spesialisasi']), 'UTF-8');
            $nilai  = mb_strtolower((string) ($dokter['spesialisasi'] ?? ''), 'UTF-8');
            if ($target !== '' && !str_contains($nilai, $target)) {
                return false;
            }
        }

        if (!empty($filter['lokasi'])) {
            $target = mb_strtolower($this->rapikan((string) $filter['lokasi']), 'UTF-8');
            $nilai  = mb_strtolower($this->rapikan((string) ($dokter['lokasi'] ?? '')), 'UTF-8');
            if ($nilai !== $target) {
                return false;
            }
        }

        if (!empty($filter['hari'])) {
            $target   = mb_strtolower($this->rapikan((string) $filter['hari']), 'UTF-8');
            $daftar   = $dokter['_hari'] ?? [];
            $cocok    = in_array($target, $daftar, true);
            $teksJdwl = mb_strtolower((string) ($dokter['jadwalText'] ?? ''), 'UTF-8');

            if (!$cocok && ($teksJdwl === '' || !str_contains($teksJdwl, $target))) {
                return false;
            }
        }

        if (!empty($filter['rs'])) {
            $target = mb_strtolower($this->rapikan((string) $filter['rs']), 'UTF-8');
            $nilai  = mb_strtolower($this->rapikan((string) ($dokter['rsNama'] ?? '')), 'UTF-8');
            if (!str_contains($nilai, $target)) {
                return false;
            }
        }

        return true;
    }

    private function hitungSkor(array $dokter, array $kataList): ?int
    {
        $nama   = mb_strtolower((string) ($dokter['nama'] ?? ''), 'UTF-8');
        $sp     = mb_strtolower(trim(($dokter['spesialisasi'] ?? '') . ' ' . ($dokter['subspesialisasi'] ?? '')), 'UTF-8');
        $tempat = mb_strtolower(trim(($dokter['rsNama'] ?? '') . ' ' . ($dokter['lokasi'] ?? '')), 'UTF-8');

        $totalSkor = 0;

        foreach ($kataList as $kata) {
            $skorKata = 0;
            if (str_contains($nama, $kata)) {
                $skorKata += 3;
            }
            if (str_contains($sp, $kata)) {
                $skorKata += 2;
            }
            if (str_contains($tempat, $kata)) {
                $skorKata += 1;
            }

            if ($skorKata === 0) {
                return null;
            }

            $totalSkor += $skorKata;
        }

        return $totalSkor;
    }

    // =====================================================================
    // JADWAL, OPSI & PEMETAAN
    // =====================================================================

    private function ambilJadwal(string $iri): array
    {
        $urutanHari = [
            'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4,
            'jumat' => 5, 'sabtu' => 6, 'minggu' => 7,
        ];

        return collect($this->jalankan($this->queryJadwal($iri)))
            ->map(fn (array $r) => [
                'hari' => $r['hari']['value'] ?? '-',
                'jam'  => $r['jam']['value'] ?? '-',
            ])
            ->sortBy(fn (array $item) => $urutanHari[mb_strtolower(trim($item['hari']), 'UTF-8')] ?? 99)
            ->values()
            ->all();
    }

    private function ambilOpsi(string $query, bool $bersihkanSpesialis): array
    {
        $unik = [];

        foreach ($this->jalankan($query) as $row) {
            $raw = $row['nilai']['value'] ?? null;
            if ($raw === null) {
                continue;
            }

            $bersih = $bersihkanSpesialis
                ? $this->bersihkanLabel($raw)
                : $this->rapikan($raw);

            if ($bersih !== '') {
                $unik[mb_strtolower($bersih, 'UTF-8')] ??= $bersih;
            }
        }

        $daftar = array_values($unik);
        natcasesort($daftar);

        return array_values($daftar);
    }

    private function petakan(array $bindings): array
    {
        return collect($bindings)
            ->map(function (array $row) {
                $v     = fn (string $key) => $row[$key]['value'] ?? null;
                $uri   = $v('id') ?? '';
                $rsUri = $v('rsId') ?? '';
                $sub   = $this->bersihkanLabel($v('subspesialisasi'));

                $hariList = array_values(array_filter(array_map(
                    fn (string $h) => mb_strtolower($this->rapikan($h), 'UTF-8'),
                    explode('|', (string) $v('hariList'))
                )));

                return [
                    'id'              => basename(parse_url($uri, PHP_URL_PATH) ?: $uri),
                    'uri'             => $uri,
                    'nama'            => $v('nama') ?? '',
                    'spesialisasi'    => $this->formatSpesialisasi($v('spesialisasi')),
                    'subspesialisasi' => $sub !== '' ? $sub : null,
                    'jadwalText'      => $v('jadwalText'),
                    'rsId'            => $rsUri ? basename(parse_url($rsUri, PHP_URL_PATH) ?: $rsUri) : null,
                    'rsNama'          => $v('rsNama'),
                    'lokasi'          => $v('kabKota'),
                    'alamat'          => $v('alamat'),
                    'telepon'         => $v('telepon'),
                    'sumberUrl'       => $v('sumberUrl'),
                    'isDummyData'     => in_array(strtolower((string) $v('isDummyData')), ['true', '1'], true),
                    'skor'            => null,
                    '_hari'           => $hariList,
                ];
            })
            ->unique('id')
            ->values()
            ->all();
    }

    // =====================================================================
    // EKSEKUSI & UTILITAS
    // =====================================================================

    private function jalankan(string $query): array
    {
        $endpoint = config('services.jena.sparql_endpoint');

        $ambil = fn () => Http::timeout(15)
            ->asForm()
            ->accept('application/sparql-results+json')
            ->post($endpoint, ['query' => $query])
            ->throw()
            ->json('results.bindings', []);

        $menit = (int) config('services.jena.cache_menit', 10);

        return $menit > 0
            ? Cache::remember('sparql_dokter:' . md5($query), now()->addMinutes($menit), $ambil)
            : $ambil();
    }

    private function buatIri(string $id): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }

        $ns = rtrim(
            config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'),
            '/'
        );

        return "<$ns/$id>";
    }

    private function prefixes(): string
    {
        $ns = config('services.jena.ontology_ns', 'https://XtraHealth.id/rs-sumut/ontology#');

        return "PREFIX rs: <$ns>\n"
             . "PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
             . "PREFIX schema: <https://schema.org/>\n";
    }

    private function rapikan(string $t): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    private function formatSpesialisasi(?string $raw): string
    {
        $bersih = $this->bersihkanLabel($raw);

        return $bersih !== '' ? $bersih : 'Umum';
    }

    private function bersihkanLabel(?string $raw): string
    {
        $val = trim((string) $raw);
        if ($val === '') {
            return '';
        }

        if (str_contains($val, '#') || str_contains($val, '/')) {
            $parts = preg_split('/[#\/]/', $val);
            $val   = end($parts) ?: $val;
        }

        $val = preg_replace('/^spesialisasi-/i', '', $val);
        $val = str_replace('-', ' ', $val);
        $val = preg_replace('/^dokter\s+/i', '', $val);
        $val = $this->rapikan($val);

        if ($val === '') {
            return '';
        }

        $kataSambung = ['dan', 'di', 'ke', 'dari', 'yang', 'atau'];

        return preg_replace_callback('/\S+/u', function (array $m) use ($kataSambung): string {
            $kata  = $m[0];
            $lower = mb_strtolower($kata, 'UTF-8');

            if ($lower === 'tht') {
                return 'THT';
            }

            if (in_array($lower, $kataSambung, true)) {
                return $lower;
            }

            return mb_strtoupper(mb_substr($kata, 0, 1, 'UTF-8'), 'UTF-8')
                . mb_strtolower(mb_substr($kata, 1, null, 'UTF-8'), 'UTF-8');
        }, $val);
    }
}