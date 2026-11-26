<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class DokterSemantic
{
    public ?string $queryCari = null;
    public ?string $queryHitung = null;

    /** Pencarian + paginasi dokter (nama, spesialisasi, rumah sakit, lokasi, hari praktik). */
    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);

        $this->queryHitung = $this->sparqlHitung($filter);
        $total = (int) ($this->jalankan($this->queryHitung)[0]['total']['value'] ?? 0);

        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman  = min(max(1, $halaman), $terakhir);

        $this->queryCari = $this->sparqlDaftar(
            $filter,
            $perHalaman,
            ($halaman - 1) * $perHalaman
        );

        return [
            'data'            => $total > 0 ? $this->petakan($this->jalankan($this->queryCari)) : [],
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

        $hasil = $this->petakan($this->jalankan($this->sparqlDetail($iri)));

        if (empty($hasil)) {
            return null;
        }

        $dokter = $hasil[0];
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

        return $this->petakan(
            $this->jalankan($this->sparqlBerdasarkanRumahSakit($iri, max(1, $limit)))
        );
    }

    /** Opsi dropdown spesialisasi & lokasi langsung dari graf RDF. */
    public function opsiFilter(): array
    {
        $opsi = ['spesialisasi' => [], 'lokasi' => []];

        foreach ($this->jalankan($this->sparqlOpsiFilter()) as $row) {
            $kunci = $row['kunci']['value'] ?? null;
            $nilai = $row['nilai']['value'] ?? null;

            if ($nilai === null || !array_key_exists($kunci, $opsi)) {
                continue;
            }

            $bersih = $kunci === 'spesialisasi'
                ? $this->bersihkanLabel($nilai)
                : $this->rapikan($nilai);

            if ($bersih !== '') {
                // key huruf kecil => otomatis unik tanpa peduli kapitalisasi
                $opsi[$kunci][mb_strtolower($bersih, 'UTF-8')] ??= $bersih;
            }
        }

        foreach ($opsi as $kunci => $daftar) {
            $daftar = array_values($daftar);
            natcasesort($daftar);
            $opsi[$kunci] = array_values($daftar);
        }

        return $opsi;
    }

    // ============ JADWAL ============

    private function ambilJadwal(string $iri): array
    {
        $urutanHari = [
            'senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4,
            'jumat' => 5, 'sabtu' => 6, 'minggu' => 7,
        ];

        return collect($this->jalankan($this->sparqlJadwal($iri)))
            ->map(fn ($r) => [
                'hari' => $r['hari']['value'] ?? '-',
                'jam'  => $r['jam']['value'] ?? '-',
            ])
            ->sortBy(fn ($item) => $urutanHari[mb_strtolower(trim($item['hari']))] ?? 99)
            ->values()
            ->all();
    }

    // ============ EKSEKUSI ============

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

    // ============ PEMETAAN HASIL ============

    private function petakan(array $bindings): array
    {
        return collect($bindings)
            ->map(function (array $row) {
                $v = fn (string $key) => $row[$key]['value'] ?? null;

                $uri     = $v('id') ?? '';
                $rsUri   = $v('rsId') ?? '';
                $sub     = $this->bersihkanLabel($v('subspesialisasi'));
                $skorRaw = $v('skorMax') ?? $v('skor');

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
                    'skor'            => $skorRaw !== null ? (int) $skorRaw : null,
                ];
            })
            ->unique('id')
            ->values()
            ->all();
    }

    // ============ UTILITAS TEKS ============

    private function rapikan(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', $t));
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
            $val = end($parts) ?: $val;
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

    // =====================================================================
    // QUERY SPARQL — tiap query ditulis utuh, tidak dibangun dari template
    // =====================================================================

    // ============ DAFTAR (PAGINASI) ============

    /**
     * Halaman dokter. ID dokter dipaginasi di subquery, jadi dokter yang
     * punya banyak spesialisasi / RS tidak membuat jumlah per halaman meleset.
     */
    private function sparqlDaftar(array $filter, int $limit, int $offset): string
    {
        $f = $this->saringFilter($filter);

        $skorPilih = $f['pakaiSkor'] ? '(MAX(?skor) AS ?skorMax)' : '';
        $skorLuar  = $f['pakaiSkor'] ? '?skorMax' : '';
        $urut      = $f['pakaiSkor'] ? 'ORDER BY DESC(?skorMax) ?nama ?id' : 'ORDER BY ?nama ?id';

        return $this->sparqlPrefixes() . <<<SPARQL

        SELECT DISTINCT ?id ?nama ?spesialisasi ?subspesialisasi ?jadwalText ?rsId ?rsNama ?kabKota {$skorLuar}
        WHERE {
            {
                SELECT ?id ?nama {$skorPilih}
                WHERE {
                    ?id a rs:Dokter ;
                        schema:name ?nama .

                    FILTER(STR(?nama) != "" && STR(?nama) != "-")

                    OPTIONAL {
                        ?id rs:spesialisasi ?sp .
                        OPTIONAL { ?sp rdfs:label ?lsp }
                        BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?spesialisasi)
                    }

                    OPTIONAL {
                        ?id rs:bekerjaDi ?rsId .
                        OPTIONAL { ?rsId schema:name ?rsNama }
                        OPTIONAL {
                            ?rsId rs:kabKota ?kota .
                            OPTIONAL { ?kota rdfs:label ?lk }
                            BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                        }
                    }

                    {$f['binds']}
                    {$f['filters']}
                }
                GROUP BY ?id ?nama
                {$urut}
                LIMIT {$limit}
                OFFSET {$offset}
            }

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
        }
        {$urut}
        SPARQL;
    }

    private function sparqlHitung(array $filter): string
    {
        $f = $this->saringFilter($filter);

        return $this->sparqlPrefixes() . <<<SPARQL

        SELECT (COUNT(DISTINCT ?id) AS ?total)
        WHERE {
            ?id a rs:Dokter ;
                schema:name ?nama .

            FILTER(STR(?nama) != "" && STR(?nama) != "-")

            OPTIONAL {
                ?id rs:spesialisasi ?sp .
                OPTIONAL { ?sp rdfs:label ?lsp }
                BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?spesialisasi)
            }

            OPTIONAL {
                ?id rs:bekerjaDi ?rsId .
                OPTIONAL { ?rsId schema:name ?rsNama }
                OPTIONAL {
                    ?rsId rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }
                    BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }
            }

            {$f['binds']}
            {$f['filters']}
        }
        SPARQL;
    }

    // ============ DETAIL ============

    private function sparqlDetail(string $iri): string
    {
        return $this->sparqlPrefixes() . <<<SPARQL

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

    private function sparqlJadwal(string $iri): string
    {
        return $this->sparqlPrefixes() . <<<SPARQL

        SELECT DISTINCT ?hari ?jam
        WHERE {
            {$iri} rs:memilikiJadwal ?j .
            OPTIONAL { ?j rs:hariPraktik ?hari }
            OPTIONAL { ?j rs:jamPraktik ?jam }
        }
        SPARQL;
    }

    // ============ PER RUMAH SAKIT ============

    private function sparqlBerdasarkanRumahSakit(string $rsIri, int $limit): string
    {
        return $this->sparqlPrefixes() . <<<SPARQL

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

    // ============ OPSI DROPDOWN ============

    private function sparqlOpsiFilter(): string
    {
        return $this->sparqlPrefixes() . <<<SPARQL

        SELECT DISTINCT ?kunci ?nilai
        WHERE {
            {
                ?d a rs:Dokter ;
                   rs:spesialisasi ?sp .
                OPTIONAL { ?sp rdfs:label ?lsp }
                BIND(COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", "")) AS ?nilai)
                BIND("spesialisasi" AS ?kunci)
            }
            UNION
            {
                ?d a rs:Dokter ;
                   rs:bekerjaDi ?rs .
                ?rs rs:kabKota ?kota .
                OPTIONAL { ?kota rdfs:label ?lk }
                BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?nilai)
                BIND("lokasi" AS ?kunci)
            }
        }
        SPARQL;
    }

    // ============ IRI ============

    /** Bentuk IRI data dokter / RS dari id. Null kalau id tidak valid. */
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

    // ============ FILTER DINAMIS ============

    /**
     * Ubah input pencarian jadi potongan BIND + FILTER.
     *
     * @return array{binds: string, filters: string, pakaiSkor: bool}
     */
    private function saringFilter(array $filter): array
    {
        $binds   = [];
        $filters = [];
        $skor    = [];

        $q = trim((string) ($filter['q'] ?? ''));

        if ($q !== '') {
            $kataList = preg_split('/[\s,.\/]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);

            foreach ($kataList as $i => $kata) {
                $l = $this->lit($kata);

                $binds[] = "BIND((
                    IF(CONTAINS(LCASE(STR(?nama)), $l), 3, 0) +
                    IF(CONTAINS(LCASE(COALESCE(STR(?spesialisasi), \"\")), $l), 2, 0) +
                    IF(CONTAINS(LCASE(CONCAT(COALESCE(STR(?rsNama), \"\"), \" \", COALESCE(STR(?kabKota), \"\"))), $l), 1, 0)
                ) AS ?s$i)";

                $filters[] = "FILTER(?s$i > 0)";
                $skor[]    = "?s$i";
            }

            if ($skor) {
                $binds[] = 'BIND(' . implode(' + ', $skor) . ' AS ?skor)';
            }
        }

        if (!empty($filter['spesialisasi'])) {
            $val = $this->lit(mb_strtolower($this->rapikan($filter['spesialisasi'])));

            // Samakan "spesialisasi-penyakit-dalam" dengan label dropdown "Penyakit Dalam".
            $filters[] = 'FILTER(CONTAINS('
                . 'LCASE(REPLACE(REPLACE(STR(?spesialisasi), "^spesialisasi-", "", "i"), "-", " ")), '
                . $val . '))';
        }

        if (!empty($filter['lokasi'])) {
            $val = $this->lit(mb_strtolower($this->rapikan($filter['lokasi'])));
            $filters[] = 'FILTER(' . $this->norm('?kabKota') . ' = ' . $val . ')';
        }

        if (!empty($filter['hari'])) {
            $val = $this->lit(mb_strtolower($this->rapikan($filter['hari'])));
            $filters[] = 'FILTER(EXISTS {
                ?id rs:memilikiJadwal ?j .
                ?j rs:hariPraktik ?hp .
                FILTER(' . $this->norm('?hp') . ' = ' . $val . ')
            })';
        }

        if (!empty($filter['rs'])) {
            $val = $this->lit(mb_strtolower($this->rapikan($filter['rs'])));
            $filters[] = 'FILTER(CONTAINS(' . $this->norm('?rsNama') . ', ' . $val . '))';
        }

        return [
            'binds'     => implode("\n", $binds),
            'filters'   => implode("\n", $filters),
            'pakaiSkor' => (bool) $skor,
        ];
    }

    // ============ UTILITAS ============

    private function sparqlPrefixes(): string
    {
        $ns = config('services.jena.ontology_ns', 'https://example.org/rs-sumut/ontology#');

        return "PREFIX rs: <$ns>\n"
             . "PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
             . "PREFIX schema: <https://schema.org/>\n";
    }

    private function norm(string $v): string
    {
        return "LCASE(REPLACE(STR($v), \"\\\\s+\", \" \"))";
    }

    private function lit(string $s): string
    {
        return '"' . strtr($s, [
            '\\' => '\\\\',
            '"'  => '\\"',
            "\n" => '\\n',
            "\r" => '\\r',
            "\t" => '\\t',
        ]) . '"';
    }
}