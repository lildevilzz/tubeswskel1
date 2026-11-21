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
        $k = $this->kondisi($filter);

        $this->queryHitung = $this->queryHitung($k);
        $total = (int) ($this->jalankan($this->queryHitung)[0]['total']['value'] ?? 0);

        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman = min(max(1, $halaman), $terakhir);

        $this->queryCari = $this->queryDaftar(
            $k,
            'LIMIT ' . $perHalaman . ' OFFSET ' . (($halaman - 1) * $perHalaman)
        );

        $data = $total > 0
            ? $this->petakan($this->jalankan($this->queryCari))
            : [];

        return [
            'data'            => $data,
            'total'           => $total,
            'halaman'         => $halaman,
            'perHalaman'      => $perHalaman,
            'halamanTerakhir' => $terakhir,
        ];
    }

    /** Detail 1 dokter beserta daftar jadwal terstruktur (hari & jam). */
    public function temukan(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }

        $ns = rtrim(
            config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'),
            '/'
        );

        $iri = "<$ns/$id>";

        $hasil = $this->petakan($this->jalankan($this->queryDetail($iri)));

        if (empty($hasil)) {
            return null;
        }

        $dokter = $hasil[0];
        $dokter['jadwalList'] = $this->ambilJadwalDetail($iri);

        return $dokter;
    }

    /** Daftar dokter yang berpraktik di satu rumah sakit tertentu. */
    public function berdasarkanRumahSakit(string $rsId, int $limit = 50): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $rsId)) {
            return [];
        }

        $ns = rtrim(
            config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'),
            '/'
        );

        $limit = max(1, (int) $limit);

        $query = $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?spesialisasi ?subspesialisasi ?jadwalText ?rsId ?rsNama ?kabKota
            WHERE {
                VALUES ?rsId { <' . $ns . '/' . $rsId . '> }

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
            LIMIT ' . $limit;

        return $this->petakan($this->jalankan($query));
    }

    /** Opsi dropdown spesialisasi & lokasi langsung dari graf RDF. */
    public function opsiFilter(): array
    {
        $query = $this->prefixes() . '
            SELECT DISTINCT ?kunci ?nilai WHERE {
                {
                    ?d a rs:Dokter ;
                       rs:spesialisasi ?sp .

                    OPTIONAL { ?sp rdfs:label ?lsp }

                    BIND(
                        COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", ""))
                        AS ?nilai
                    )

                    BIND("spesialisasi" AS ?kunci)
                }
                UNION
                {
                    ?d a rs:Dokter ;
                       rs:bekerjaDi ?rs .

                    ?rs rs:kabKota ?kota .

                    OPTIONAL { ?kota rdfs:label ?lk }

                    BIND(
                        COALESCE(?lk, REPLACE(STR(?kota), "^.*/", ""))
                        AS ?nilai
                    )

                    BIND("lokasi" AS ?kunci)
                }
            }';

        $opsi = [
            'spesialisasi' => [],
            'lokasi'       => [],
        ];

        foreach ($this->jalankan($query) as $row) {
            $kunci = $row['kunci']['value'] ?? null;
            $nilai = $row['nilai']['value'] ?? null;

            if (
                $kunci !== null
                && array_key_exists($kunci, $opsi)
                && $nilai !== null
            ) {
                $opsi[$kunci][] = $this->rapikan($nilai);
            }
        }

        foreach ($opsi as $k => $v) {
            $v = array_values(array_unique(array_filter($v)));
            natcasesort($v);
            $opsi[$k] = array_values($v);
        }

        return $opsi;
    }

    // ============ PEMBANGUN QUERY ============

    private function prefixes(): string
    {
        // Namespace ontology yang digunakan data dokter di Fuseki.
        $ns = 'https://example.org/rs-sumut/ontology#';

        return "PREFIX rs: <$ns>\n"
             . "PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
             . "PREFIX schema: <https://schema.org/>\n";
    }

    private function polaDasar(): string
    {
        return '
            ?id a rs:Dokter ;
                schema:name ?nama .

            FILTER(STR(?nama) != "" && STR(?nama) != "-")

            OPTIONAL {
                ?id rs:spesialisasi ?sp .
                OPTIONAL { ?sp rdfs:label ?lsp }

                BIND(
                    COALESCE(?lsp, REPLACE(STR(?sp), "^.*/", ""))
                    AS ?spesialisasi
                )
            }

            OPTIONAL { ?id rs:subspesialisasi ?subspesialisasi }
            OPTIONAL { ?id rs:jadwalText ?jadwalText }

            OPTIONAL {
                ?id rs:bekerjaDi ?rsId .

                OPTIONAL { ?rsId schema:name ?rsNama }

                OPTIONAL {
                    ?rsId rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }

                    BIND(
                        COALESCE(?lk, REPLACE(STR(?kota), "^.*/", ""))
                        AS ?kabKota
                    )
                }
            }';
    }

    private function kondisi(array $filter): array
    {
        $binds = [];
        $filters = [];
        $extra = '';
        $order = 'ORDER BY ?nama ?id';

        $q = trim((string) ($filter['q'] ?? ''));

        if ($q !== '') {
            $kataList = preg_split(
                '/[\s,.\/]+/u',
                mb_strtolower($q),
                -1,
                PREG_SPLIT_NO_EMPTY
            );

            $skor = [];

            foreach ($kataList as $i => $kata) {
                $l = $this->lit($kata);

                $binds[] = 'BIND(('
                    . 'IF(CONTAINS(LCASE(STR(?nama)), ' . $l . '), 3, 0) + '
                    . 'IF(CONTAINS(LCASE(COALESCE(STR(?spesialisasi), "")), ' . $l . '), 2, 0) + '
                    . 'IF(CONTAINS(LCASE(CONCAT(COALESCE(STR(?rsNama), ""), " ", COALESCE(STR(?kabKota), ""))), ' . $l . '), 1, 0)'
                    . ") AS ?s$i)";

                $filters[] = "?s$i > 0";
                $skor[] = "?s$i";
            }

            if ($skor) {
                $binds[] = 'BIND(' . implode(' + ', $skor) . ' AS ?skor)';
                $extra = ' ?skor';
                $order = 'ORDER BY DESC(?skor) ?nama ?id';
            }
        }

        if (!empty($filter['spesialisasi'])) {
            $val = $this->lit(
                mb_strtolower($this->rapikan($filter['spesialisasi']))
            );

            $filters[] = 'CONTAINS('
                . $this->norm('?spesialisasi')
                . ', '
                . $val
                . ')';
        }

        if (!empty($filter['lokasi'])) {
            $val = $this->lit(
                mb_strtolower($this->rapikan($filter['lokasi']))
            );

            $filters[] = $this->norm('?kabKota') . ' = ' . $val;
        }

        if (!empty($filter['hari'])) {
            $val = $this->lit(
                mb_strtolower($this->rapikan($filter['hari']))
            );

            $filters[] = 'EXISTS {
                ?id rs:memilikiJadwal ?j .
                ?j rs:hariPraktik ?hp .
                FILTER(' . $this->norm('?hp') . ' = ' . $val . ')
            }';
        }

        if (!empty($filter['rs'])) {
            $val = $this->lit(
                mb_strtolower($this->rapikan($filter['rs']))
            );

            $filters[] = 'CONTAINS('
                . $this->norm('?rsNama')
                . ', '
                . $val
                . ')';
        }

        return compact('binds', 'filters', 'extra', 'order');
    }

    private function queryDaftar(array $k, string $limit): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT
                ?id
                ?nama
                ?spesialisasi
                ?subspesialisasi
                ?jadwalText
                ?rsId
                ?rsNama
                ?kabKota'
                . $k['extra'] . '

            WHERE {
                ' . $this->polaDasar() . '

                ' . implode("\n", $k['binds']) . '

                ' . implode(
                    "\n",
                    array_map(fn ($f) => "FILTER($f)", $k['filters'])
                ) . '
            }

            ' . $k['order'] . '
            ' . $limit;
    }

    private function queryHitung(array $k): string
    {
        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {
                ' . $this->polaDasar() . '

                ' . implode("\n", $k['binds']) . '

                ' . implode(
                    "\n",
                    array_map(fn ($f) => "FILTER($f)", $k['filters'])
                ) . '
            }';
    }

    private function queryDetail(string $iri): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT
                ?id
                ?nama
                ?spesialisasi
                ?subspesialisasi
                ?jadwalText
                ?rsId
                ?rsNama
                ?kabKota
                ?alamat
                ?telepon
                ?sumberUrl
                ?isDummyData

            WHERE {
                VALUES ?id { ' . $iri . ' }

                ' . $this->polaDasar() . '

                OPTIONAL { ?rsId schema:streetAddress ?alamat }
                OPTIONAL { ?rsId schema:telephone ?telepon }
                OPTIONAL { ?id rs:sumberUrl ?sumberUrl }
                OPTIONAL { ?id rs:isDummyData ?isDummyData }
            }';
    }

    private function ambilJadwalDetail(string $iri): array
    {
        $query = $this->prefixes() . '
            SELECT DISTINCT ?hari ?jam
            WHERE {
                ' . $iri . ' rs:memilikiJadwal ?j .

                OPTIONAL { ?j rs:hariPraktik ?hari }
                OPTIONAL { ?j rs:jamPraktik ?jam }
            }';

        $urutanHari = [
            'senin'  => 1,
            'selasa' => 2,
            'rabu'   => 3,
            'kamis'  => 4,
            'jumat'  => 5,
            'sabtu'  => 6,
            'minggu' => 7,
        ];

        return collect($this->jalankan($query))
            ->map(fn ($r) => [
                'hari' => $r['hari']['value'] ?? '-',
                'jam'  => $r['jam']['value'] ?? '-',
            ])
            ->sortBy(
                fn ($item) =>
                    $urutanHari[mb_strtolower(trim($item['hari']))] ?? 99
            )
            ->values()
            ->all();
    }

    // ============ UTILITAS ============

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

    private function rapikan(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', $t));
    }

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
            ? Cache::remember(
                'sparql_dokter:' . md5($query),
                now()->addMinutes($menit),
                $ambil
            )
            : $ambil();
    }

    private function formatSpesialisasi(?string $raw): string
    {
        if (!$raw) {
            return 'Dokter Umum';
        }

        if (str_starts_with(strtolower($raw), 'spesialisasi-')) {
            $clean = preg_replace('/^spesialisasi-/i', '', $raw);

            return ucwords(str_replace('-', ' ', $clean));
        }

        return $this->rapikan($raw);
    }

    private function petakan(array $bindings): array
    {
        return collect($bindings)
            ->map(function (array $row) {
                $v = fn (string $key) => $row[$key]['value'] ?? null;

                $uri = $v('id') ?? '';
                $rsUri = $v('rsId') ?? '';

                return [
                    'id' => basename(
                        parse_url($uri, PHP_URL_PATH) ?: $uri
                    ),

                    'uri' => $uri,
                    'nama' => $v('nama') ?? '',

                    'spesialisasi' => $this->formatSpesialisasi(
                        $v('spesialisasi')
                    ),

                    'subspesialisasi' => $v('subspesialisasi'),
                    'jadwalText' => $v('jadwalText'),

                    'rsId' => $rsUri
                        ? basename(parse_url($rsUri, PHP_URL_PATH) ?: $rsUri)
                        : null,

                    'rsNama' => $v('rsNama'),
                    'lokasi' => $v('kabKota'),
                    'alamat' => $v('alamat'),
                    'telepon' => $v('telepon'),
                    'sumberUrl' => $v('sumberUrl'),

                    'isDummyData' => in_array(
                        strtolower((string) $v('isDummyData')),
                        ['true', '1'],
                        true
                    ),

                    'skor' => $v('skor') !== null
                        ? (int) $v('skor')
                        : null,
                ];
            })
            ->unique('id')
            ->values()
            ->all();
    }
}
