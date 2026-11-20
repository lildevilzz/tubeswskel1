<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pencarian rumah sakit di SPARQL (Apache Jena Fuseki).
 *
 * Setiap fitur punya query SPARQL sendiri (tidak ada pola dasar bersama):
 *
 *   1. queryIndex / queryIndexHitung            -> halaman index (tanpa kata kunci)
 *   2. queryPencarian / queryPencarianHitung    -> halaman index (dengan kata kunci, REGEX)
 *   3. queryDetail                              -> halaman show
 *   4. queryOpsiLokasi                          -> dropdown lokasi
 *   5. queryOpsiJenis                           -> dropdown jenis RS
 *
 * Pemakaian OPTIONAL dan FILTER:
 *   - OPTIONAL : atribut yang tidak selalu ada (alamat, kecamatan, kelurahan, BPJS, tipe, dst).
 *   - FILTER   : lokasi/jenis/tipe/kepemilikan/BPJS (index), REGEX per kata (pencarian),
 *                STRLEN (dropdown).
 */
class RSSemantic
{
    private const P_LAYANAN  = 'rs:menyediakanLayanan';
    private const P_ASURANSI = 'rs:asuransiRekanan';

    private const STOPWORD = ['rumah','sakit','rs','di','yang','dan','dengan','untuk',
                              'kota','kab','kabupaten','kec','kecamatan','cari'];

    private const PRA_FRASA = [
        'cuci darah'         => 'hemodialisa',
        'unit gawat darurat' => 'gawat darurat',
        'rsud'               => 'umum daerah',
    ];

    private const SINONIM = [
        'igd' => ['gawat darurat'], 'ugd' => ['gawat darurat'],
        'kandungan' => ['obstetri','ginekologi'], 'bersalin' => ['obstetri','kia'],
        'kanker' => ['onkologi','radioterapi'], 'tht' => ['telinga hidung tenggorok'],
        'icu' => ['intensif'], 'psikiatri' => ['jiwa'], 'hemodialisa' => ['dialisis'],
    ];

    public ?string $queryCari   = null;   // query data yang terakhir dijalankan (untuk demo)
    public ?string $queryHitung = null;   // query COUNT yang terakhir dijalankan

    // =====================================================================
    // API PUBLIK
    // =====================================================================

    /**
     * Index: otomatis memilih query.
     *   - ada kata kunci  -> queryPencarian (REGEX)
     *   - tanpa kata kunci -> queryIndex (tanpa REGEX)
     */
    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);

        // Pisahkan kata kunci. Kata "bpjs" dijadikan filter BPJS, bukan REGEX.
        $kata = [];
        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            foreach ($this->parseQuery($q) as $varian) {
                if ($varian[0] === 'bpjs') {
                    $filter['bpjs'] = true;
                    continue;
                }
                $kata[] = $varian;
            }
        }

        $pakaiRegex = !empty($kata);

        $this->queryHitung = $pakaiRegex
            ? $this->queryPencarianHitung($kata, $filter)
            : $this->queryIndexHitung($filter);

        $total = (int) ($this->jalankan($this->queryHitung)[0]['total']['value'] ?? 0);

        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman  = min(max(1, $halaman), $terakhir);
        $limit    = 'LIMIT ' . $perHalaman . ' OFFSET ' . (($halaman - 1) * $perHalaman);

        $this->queryCari = $pakaiRegex
            ? $this->queryPencarian($kata, $filter, $limit)
            : $this->queryIndex($filter, $limit);

        $data = $total > 0 ? $this->petakan($this->jalankan($this->queryCari)) : [];

        return ['data' => $data, 'total' => $total, 'halaman' => $halaman,
                'perHalaman' => $perHalaman, 'halamanTerakhir' => $terakhir];
    }

    /** Show: detail satu RS (semua atribut, layanan, dan asuransi). */
    public function temukan(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }
        $ns = rtrim(config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'), '/');

        $hasil = $this->petakan($this->jalankan($this->queryDetail("<$ns/$id>")));
        return $hasil[0] ?? null;
    }

    /** Dropdown lokasi. */
    public function opsiLokasi(): array
    {
        return $this->ambilOpsi($this->queryOpsiLokasi());
    }

    /** Dropdown jenis RS. */
    public function opsiJenis(): array
    {
        return $this->ambilOpsi($this->queryOpsiJenis());
    }

    /** Gabungan dua dropdown (dipakai controller: beranda dan index). */
    public function opsiFilter(): array
    {
        return ['lokasi' => $this->opsiLokasi(), 'jenis' => $this->opsiJenis()];
    }

    // =====================================================================
    // QUERY 1 — INDEX (tanpa kata kunci)
    // FILTER: lokasi, jenis, tipe, kepemilikan, BPJS
    // =====================================================================

    private function queryIndex(array $filter, string $limit): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota
                            ?kepemilikan ?jenisRS ?tipeRS ?menerimaBPJS
            WHERE {' . $this->bodyIndex($filter) . '
            }
            ORDER BY ?nama ?id ' . $limit;
    }

    private function queryIndexHitung(array $filter): string
    {
        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {' . $this->bodyIndex($filter) . '
            }';
    }

    /** Isi WHERE query index. Dipakai bersama oleh query data dan COUNT supaya hasilnya konsisten. */
    private function bodyIndex(array $filter): string
    {
        return '
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:kecamatan ?kecamatan }
                OPTIONAL { ?id rs:kelurahan ?kelurahan }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id rs:kabKota ?kota .
                           OPTIONAL { ?kota rdfs:label ?lk }
                           BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota) }
                OPTIONAL { ?id rs:kepemilikan ?pm .
                           OPTIONAL { ?pm rdfs:label ?lp }
                           BIND(COALESCE(?lp, REPLACE(STR(?pm), "^.*/", "")) AS ?kepemilikan) }
                OPTIONAL { ?id rs:jenisRS ?jn .
                           OPTIONAL { ?jn rdfs:label ?lj }
                           BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }
                OPTIONAL { ?id rs:tipeRS ?tp .
                           OPTIONAL { ?tp rdfs:label ?lt }
                           BIND(COALESCE(?lt, REPLACE(STR(?tp), "^.*/", "")) AS ?tipeRS) }
                ' . $this->teksFilter($filter);
    }

    // =====================================================================
    // QUERY 2 — PENCARIAN (dengan kata kunci, REGEX)
    //   - BIND ?xxx_norm : normalisasi bidang di SPARQL
    //   - FILTER REGEX   : tiap kata dicocokkan ke semua bidang (OR antar bidang),
    //                      semua kata harus ketemu (AND antar kata)
    // =====================================================================

    private function queryPencarian(array $kata, array $filter, string $limit): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota
                            ?kepemilikan ?jenisRS ?tipeRS ?menerimaBPJS
            WHERE {' . $this->bodyPencarian($kata, $filter) . '
            }
            ORDER BY ?nama ?id ' . $limit;
    }

    private function queryPencarianHitung(array $kata, array $filter): string
    {
        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {' . $this->bodyPencarian($kata, $filter) . '
            }';
    }

    private function bodyPencarian(array $kata, array $filter): string
    {
        $regex = array_map(fn ($varian) => $this->regexKata($varian), $kata);

        return '
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:kecamatan ?kecamatan }
                OPTIONAL { ?id rs:kelurahan ?kelurahan }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id rs:kabKota ?kota .
                           OPTIONAL { ?kota rdfs:label ?lk }
                           BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota) }
                OPTIONAL { ?id rs:kepemilikan ?pm .
                           OPTIONAL { ?pm rdfs:label ?lp }
                           BIND(COALESCE(?lp, REPLACE(STR(?pm), "^.*/", "")) AS ?kepemilikan) }
                OPTIONAL { ?id rs:jenisRS ?jn .
                           OPTIONAL { ?jn rdfs:label ?lj }
                           BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }
                OPTIONAL { ?id rs:tipeRS ?tp .
                           OPTIONAL { ?tp rdfs:label ?lt }
                           BIND(COALESCE(?lt, REPLACE(STR(?tp), "^.*/", "")) AS ?tipeRS) }

                ' . implode("\n                ", $this->bindNorm()) . '

                FILTER(' . implode(' && ', $regex) . ')
                ' . $this->teksFilter($filter);
    }

    /** Versi "_norm" tiap bidang: huruf kecil, tanpa tanda baca, spasi rapi, huruf berulang dikompres. */
    private function bindNorm(): array
    {
        return [
            'BIND(' . $this->normSparql('COALESCE(STR(?nama), "")') . ' AS ?nama_norm)',
            'BIND(' . $this->normSparql('COALESCE(STR(?alamat), "")') . ' AS ?alamat_norm)',
            'BIND(' . $this->normSparql($this->teks(['?kabKota', '?kecamatan', '?kelurahan'])) . ' AS ?lokasi_norm)',
            'BIND(' . $this->normSparql($this->teks(['?jenisRS', '?tipeRS', '?kepemilikan'])) . ' AS ?profil_norm)',
        ];
    }

    /**
     * Satu kata (beserta sinonimnya) -> ( REGEX(bidang1) || REGEX(bidang2) || ... )
     * Layanan dan asuransi bernilai banyak, jadi dicek lewat EXISTS.
     */
    private function regexKata(array $varian): string
    {
        $atau = [];

        foreach ($varian as $v) {
            $p = $this->lit($v);

            foreach (['?alamat_norm', '?lokasi_norm', '?nama_norm', '?profil_norm'] as $bidang) {
                $atau[] = "REGEX($bidang, $p, \"i\")";
            }

            $labelNorm = $this->normSparql('STR(?lb)');
            $atau[] = $this->adaLabel(self::P_LAYANAN,  "REGEX($labelNorm, $p, \"i\")");
            $atau[] = $this->adaLabel(self::P_ASURANSI, "REGEX($labelNorm, $p, \"i\")");
        }

        return '(' . implode(' || ', $atau) . ')';
    }

    // =====================================================================
    // QUERY 3 — SHOW (detail satu RS)
    // VALUES mengunci satu RS; sisanya OPTIONAL karena tidak semua RS punya datanya.
    // =====================================================================

    private function queryDetail(string $iri): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?telepon ?email ?website ?kecamatan ?kelurahan
                            ?kabKota ?kepemilikan ?jenisRS ?tipeRS
                            ?lat ?long ?menerimaBPJS ?kodeSarana ?layanan ?asuransi
            WHERE {
                VALUES ?id { ' . $iri . ' }
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id schema:telephone ?telepon }
                OPTIONAL { ?id schema:email ?email }
                OPTIONAL { ?id rs:website ?website }
                OPTIONAL { ?id rs:kodeSarana ?kodeSarana }
                OPTIONAL { ?id rs:kecamatan ?kecamatan }
                OPTIONAL { ?id rs:kelurahan ?kelurahan }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id geo:lat ?lat }
                OPTIONAL { ?id geo:long ?long }
                OPTIONAL { ?id rs:kabKota ?kota .
                           OPTIONAL { ?kota rdfs:label ?lk }
                           BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota) }
                OPTIONAL { ?id rs:kepemilikan ?pm .
                           OPTIONAL { ?pm rdfs:label ?lp }
                           BIND(COALESCE(?lp, REPLACE(STR(?pm), "^.*/", "")) AS ?kepemilikan) }
                OPTIONAL { ?id rs:jenisRS ?jn .
                           OPTIONAL { ?jn rdfs:label ?lj }
                           BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }
                OPTIONAL { ?id rs:tipeRS ?tp .
                           OPTIONAL { ?tp rdfs:label ?lt }
                           BIND(COALESCE(?lt, REPLACE(STR(?tp), "^.*/", "")) AS ?tipeRS) }
                ' . $this->multi(self::P_LAYANAN, 'layanan')
                  . $this->multi(self::P_ASURANSI, 'asuransi') . '
            }';
    }

    /** Layanan/asuransi (banyak nilai) dikumpulkan jadi satu kolom "a|b|c". */
    private function multi(string $predikat, string $var): string
    {
        return "
                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_$var; separator=\"|\") AS ?$var)
                    WHERE {
                        ?id $predikat ?v_$var .
                        OPTIONAL { ?v_$var rdfs:label ?l_$var }
                        BIND(COALESCE(STR(?l_$var), REPLACE(STR(?v_$var), \"^.*[/#]\", \"\")) AS ?lbl_$var)
                    }
                    GROUP BY ?id
                }";
    }

    // =====================================================================
    // QUERY 4 — DROPDOWN LOKASI
    // =====================================================================

    private function queryOpsiLokasi(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?nilai
            WHERE {
                ?s a rs:KabKota ;
                   rdfs:label ?nilai .
                FILTER(STRLEN(STR(?nilai)) > 0)
            }
            ORDER BY ?nilai';
    }

    // =====================================================================
    // QUERY 5 — DROPDOWN JENIS RS
    // =====================================================================

    private function queryOpsiJenis(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?nilai
            WHERE {
                ?s a rs:JenisRS ;
                   rdfs:label ?nilai .
                FILTER(STRLEN(STR(?nilai)) > 0)
            }
            ORDER BY ?nilai';
    }

    private function ambilOpsi(string $query): array
    {
        $nilai = array_map(
            fn ($row) => $this->rapikan($row['nilai']['value'] ?? ''),
            $this->jalankan($query)
        );

        $nilai = array_values(array_unique(array_filter($nilai)));
        natcasesort($nilai);

        return array_values($nilai);
    }

    // =====================================================================
    // FILTER DROPDOWN (dipakai query index dan query pencarian)
    // =====================================================================

    /** Filter lokasi, jenis, tipe, kepemilikan, dan BPJS -> baris "FILTER(...)". */
    private function teksFilter(array $filter): string
    {
        $f = [];

        $peta = ['lokasi' => '?kabKota', 'jenis' => '?jenisRS',
                 'tipe'   => '?tipeRS',  'kepemilikan' => '?kepemilikan'];

        foreach ($peta as $param => $var) {
            if (!empty($filter[$param])) {
                $f[] = $this->norm($var) . ' = ' . $this->lit(mb_strtolower($this->rapikan($filter[$param])));
            }
        }

        if (!empty($filter['bpjs'])) {
            $f[] = '(COALESCE(?menerimaBPJS, false) = true || '
                 . $this->adaLabel(self::P_ASURANSI, 'CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")') . ')';
        }

        return implode("\n                ", array_map(fn ($x) => "FILTER($x)", $f));
    }

    // =====================================================================
    // NORMALISASI KEYWORD
    // =====================================================================

    /**
     * Pembersihan keyword di PHP (HARUS sejajar dengan normSparql di bawah):
     *   - huruf kecil, buang tanda baca, rapikan spasi
     *   - "jl" / "jln" -> "jalan"
     *   - kompres huruf berulang: "siloaam" -> "siloam"
     */
    private function normKeyword(string $t): string
    {
        $t = mb_strtolower($t);
        $t = preg_replace('/[^a-z0-9\s]/', ' ', $t);
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = preg_replace('/\b(jl|jln)\b/', 'jalan', $t);

        // Maksimal 2 huruf sama berurutan (misal: "siloaam" -> "siloam", "metta" tetap "metta")
        return preg_replace('/([a-z])\1{2,}/', '$1$1', $t);
    }

    private function normSparql(string $ekspresi): string
    {
        return 'REPLACE(REPLACE(REPLACE(REPLACE(LCASE(' . $ekspresi . '), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1")';
    }


    private function parseQuery(string $q): array
    {
        $q = mb_strtolower($q);
        foreach (self::PRA_FRASA as $dari => $ke) {
            $q = str_replace($dari, $ke, $q);
        }

        $q    = $this->normKeyword($q);
        $stop = array_map(fn ($s) => $this->normKeyword($s), self::STOPWORD);
        $kata = array_diff(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY), $stop);

        return array_map(function (string $k) {
            $varian = array_merge([$k], self::SINONIM[$k] ?? []);

            // sinonim juga dinormalisasi supaya sejajar dengan isi _norm
            return array_values(array_unique(array_map(fn ($v) => $this->normKeyword($v), $varian)));
        }, array_values($kata));
    }

    // =====================================================================
    // UTILITAS
    // =====================================================================

    private function prefixes(): string
    {
        $ns = config('services.jena.ontology_ns', 'https://XtraHealth.id/rs-sumut/ontology#');
        return "PREFIX rs: <$ns>\n"
             . "PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
             . "PREFIX schema: <https://schema.org/>\n"
             . "PREFIX geo: <http://www.w3.org/2003/01/geo/wgs84_pos#>\n";
    }

    private function teks(array $vars): string
    {
        $isi = array_map(fn ($v) => "COALESCE(STR($v), \"\")", $vars);
        return 'LCASE(CONCAT(' . implode(', " ", ', $isi) . '))';
    }

    private function adaLabel(string $predikat, string $kondisi): string
    {
        return "EXISTS { ?id $predikat ?r . ?r rdfs:label ?lb . FILTER($kondisi) }";
    }

    private function norm(string $v): string       // huruf kecil + spasi ganda dirapikan
    {
        return "LCASE(REPLACE(STR($v), \"\\\\s+\", \" \"))";
    }

    private function lit(string $s): string        // literal SPARQL aman (anti-injeksi)
    {
        return '"' . strtr($s, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']) . '"';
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
            ? Cache::remember('sparql:' . md5($query), now()->addMinutes($menit), $ambil)
            : $ambil();
    }

    private function petakan(array $bindings): array
    {
        return collect($bindings)->map(function (array $row) {
            $v    = fn (string $key) => $row[$key]['value'] ?? null;
            $list = fn (string $key) => array_values(array_unique(array_filter(
                array_map(fn ($x) => $this->rapikan($x), explode('|', (string) $v($key)))
            )));
            $bpjs = $v('menerimaBPJS');
            $uri  = $v('id') ?? '';

            return [
                'id'           => basename(parse_url($uri, PHP_URL_PATH) ?: $uri),
                'uri'          => $uri,
                'kodeSarana'   => $v('kodeSarana'),
                'nama'         => $v('nama') ?? '',
                'alamat'       => $v('alamat'),
                'telepon'      => $v('telepon'),
                'email'        => $v('email'),
                'website'      => $v('website'),
                'lokasi'       => $v('kabKota'),
                'kecamatan'    => $v('kecamatan'),
                'kelurahan'    => $v('kelurahan'),
                'kepemilikan'  => $v('kepemilikan'),
                'jenisRS'      => $v('jenisRS'),
                'tipeRS'       => $v('tipeRS'),
                'lat'          => $v('lat')  !== null ? (float) $v('lat')  : null,
                'lon'          => $v('long') !== null ? (float) $v('long') : null,
                'skor'         => null,
                'menerimaBPJS' => $bpjs === null ? null : in_array(strtolower($bpjs), ['true', '1', 'ya', 'yes'], true),
                'layanan'      => $list('layanan'),
                'asuransi'     => $list('asuransi'),
                'foto'         => null,
                'deskripsi'    => null,
            ];
        })->unique('id')->values()->all();
    }
}