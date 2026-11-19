<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pencarian rumah sakit di SPARQL (Apache Jena Fuseki).
 *
 * Gaya pencarian:
 *   1. Keyword dibersihkan di PHP: huruf kecil, buang tanda baca, rapikan spasi,
 *      kompres huruf berulang ("siloaam" -> "siloam"), "jl"/"jln" -> "jalan".
 *   2. Di SPARQL, tiap bidang dibuat versi "_norm"-nya lewat BIND dengan
 *      normalisasi yang sama (?nama_norm, ?alamat_norm, ?lokasi_norm, ?profil_norm).
 *   3. Tiap kata dicocokkan dengan REGEX ke semua bidang (OR antar bidang),
 *      dan semua kata harus ketemu (AND antar kata).
 *   4. FILTER hanya dibuat kalau user mengisi kata kunci (opsional).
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

    public ?string $queryCari   = null;   // query data (untuk ditampilkan saat demo)
    public ?string $queryHitung = null;   // query COUNT

    // ============ API PUBLIK ============

    /** Pencarian + paginasi di SPARQL: COUNT untuk total, LIMIT/OFFSET untuk isi halaman. */
    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);
        $k = $this->kondisi($filter);

        $this->queryHitung = $this->queryHitung($k);
        $total = (int) ($this->jalankan($this->queryHitung)[0]['total']['value'] ?? 0);

        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman  = min(max(1, $halaman), $terakhir);

        $this->queryCari = $this->queryDaftar($k, 'LIMIT ' . $perHalaman . ' OFFSET ' . (($halaman - 1) * $perHalaman));
        $data = $total > 0 ? $this->petakan($this->jalankan($this->queryCari)) : [];

        return ['data' => $data, 'total' => $total, 'halaman' => $halaman,
                'perHalaman' => $perHalaman, 'halamanTerakhir' => $terakhir];
    }

    /** Detail satu RS (semua atribut, layanan, dan asuransi). */
    public function temukan(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }
        $ns  = rtrim(config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'), '/');
        $hasil = $this->petakan($this->jalankan($this->queryDetail("<$ns/$id>")));
        return $hasil[0] ?? null;
    }

    /** Isi dropdown beranda: lokasi dan jenis RS, langsung dari graf. */
    public function opsiFilter(): array
    {
        $query = $this->prefixes() . '
            SELECT DISTINCT ?kunci ?nilai WHERE {
                { ?s a rs:KabKota ; rdfs:label ?nilai . BIND("lokasi" AS ?kunci) }
                UNION
                { ?s a rs:JenisRS ; rdfs:label ?nilai . BIND("jenis" AS ?kunci) }
            }';

        $opsi = ['lokasi' => [], 'jenis' => []];
        foreach ($this->jalankan($query) as $row) {
            $opsi[$row['kunci']['value']][] = $this->rapikan($row['nilai']['value']);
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
        $ns = config('services.jena.ontology_ns', 'https://XtraHealth.id/rs-sumut/ontology#');
        return "PREFIX rs: <$ns>\n"
             . "PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
             . "PREFIX schema: <https://schema.org/>\n"
             . "PREFIX geo: <http://www.w3.org/2003/01/geo/wgs84_pos#>\n";
    }

    /** Input user -> BIND _norm + FILTER regex. Dipakai bersama oleh query data dan query COUNT. */
    private function kondisi(array $filter): array
    {
        $binds   = [];
        $filters = [];
        $order   = 'ORDER BY ?nama ?id';
        $bpjs    = !empty($filter['bpjs']);

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $tokenFilters = [];
            foreach ($this->parseQuery($q) as $varian) {
                if ($varian[0] === 'bpjs') { $bpjs = true; continue; }
                $tokenFilters[] = $this->filterToken($varian);
            }

            // OPSIONAL: BIND dan FILTER hanya dibuat kalau ada kata yang dicari
            if ($tokenFilters) {
                $binds     = $this->bindNorm();
                $filters[] = '(' . implode(' && ', $tokenFilters) . ')';   // AND antar kata
            }
        }

        foreach (['lokasi' => '?kabKota', 'jenis' => '?jenisRS'] as $param => $var) {
            if (!empty($filter[$param])) {
                $filters[] = $this->norm($var) . ' = ' . $this->lit(mb_strtolower($this->rapikan($filter[$param])));
            }
        }

        if ($bpjs) {
            $filters[] = '(COALESCE(?menerimaBPJS, false) = true || '
                . $this->adaLabel(self::P_ASURANSI, 'CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")') . ')';
        }

        return ['binds' => $binds, 'filters' => $filters, 'extra' => '', 'order' => $order];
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
     * Satu kata (beserta sinonimnya) -> ( regex(bidang1) || regex(bidang2) || ... )
     * Layanan dan asuransi bernilai banyak, jadi dicek lewat EXISTS.
     */
    private function filterToken(array $varian): string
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

    /** Pola graf dasar: semua variabel yang dipakai FILTER/BIND dan kartu daftar. */
    private function polaDasar(): string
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
                           BIND(COALESCE(?lt, REPLACE(STR(?tp), "^.*/", "")) AS ?tipeRS) }';
    }

    /** Query DAFTAR (ringkas): untuk kartu di halaman index. */
    private function queryDaftar(array $k, string $limit): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota
                            ?kepemilikan ?jenisRS ?tipeRS ?menerimaBPJS' . $k['extra'] . '
            WHERE {' . $this->polaDasar() . '
                ' . implode("\n                ", $k['binds']) . '
                ' . implode("\n                ", array_map(fn ($f) => "FILTER($f)", $k['filters'])) . '
            }
            ' . $k['order'] . ' ' . $limit;
    }

    /** Query COUNT: pola dan filter SAMA dengan query daftar. */
    private function queryHitung(array $k): string
    {
        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {' . $this->polaDasar() . '
                ' . implode("\n                ", $k['binds']) . '
                ' . implode("\n                ", array_map(fn ($f) => "FILTER($f)", $k['filters'])) . '
            }';
    }

    /** Query DETAIL (lengkap): untuk show.php, satu RS. */
    private function queryDetail(string $iri): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?telepon ?email ?website ?kecamatan ?kelurahan
                            ?kabKota ?kepemilikan ?jenisRS ?tipeRS
                            ?mapsUrl ?lat ?long ?menerimaBPJS ?kodeSarana ?layanan ?asuransi
            WHERE {
                VALUES ?id { ' . $iri . ' }' . $this->polaDasar() . '
                OPTIONAL { ?id schema:telephone ?telepon }
                OPTIONAL { ?id schema:email ?email }
                OPTIONAL { ?id rs:website ?website }
                OPTIONAL { ?id rs:kodeSarana ?kodeSarana }
                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
                OPTIONAL { ?id geo:lat ?lat }
                OPTIONAL { ?id geo:long ?long }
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

    // ============ NORMALISASI KEYWORD ============

    /**
     * Pembersihan keyword di PHP (HARUS sejajar dengan normSparql di bawah):
     *   - huruf kecil, buang tanda baca ($ % ^ dst), rapikan spasi
     *   - "jl" / "jln" -> "jalan"
     *   - kompres huruf berulang: "siloaam" -> "siloam"
     */
    private function normKeyword(string $t): string
    {
        $t = mb_strtolower($t);
        $t = preg_replace('/[^a-z0-9\s]/', ' ', $t);
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = preg_replace('/\b(jl|jln)\b/', 'jalan', $t);

        return preg_replace('/([a-z])\1+/', '$1', $t);
    }

    /** Normalisasi yang sama, tapi dijalankan di SPARQL pada data (untuk BIND _norm). */
    private function normSparql(string $ekspresi): string
    {
        return 'REPLACE(REPLACE(REPLACE(REPLACE(LCASE(' . $ekspresi . '), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1")';
    }

    private function parseQuery(string $q): array
    {
        $q = mb_strtolower($q);
        foreach (self::PRA_FRASA as $dari => $ke) {
            $q = str_replace($dari, $ke, $q);
        }

        $q       = $this->normKeyword($q);
        $stop    = array_map(fn ($s) => $this->normKeyword($s), self::STOPWORD);
        $kata    = array_diff(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY), $stop);

        return array_map(function (string $k) {
            $varian = array_merge([$k], self::SINONIM[$k] ?? []);

            // sinonim juga dinormalisasi supaya sejajar dengan isi _norm
            return array_values(array_unique(array_map(fn ($v) => $this->normKeyword($v), $varian)));
        }, array_values($kata));
    }

    // ============ UTILITAS ============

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
                'mapsUrl'      => $v('mapsUrl'),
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