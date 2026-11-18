<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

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

    /** Input user -> BIND skor + FILTER. Dipakai bersama oleh query data dan query COUNT. */
    private function kondisi(array $filter): array
    {
        $binds = [];
        $filters = [];
        $extra = '';
        $order = 'ORDER BY ?nama ?id';          
        $bpjs = !empty($filter['bpjs']);

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $skor = [];
            foreach ($this->parseQuery($q) as $i => $varian) {
                if ($varian[0] === 'bpjs') { $bpjs = true; continue; }   
                
                // Menggunakan regex fleksibel agar tahan terhadap typo kecil (misal: "rsud" vs "rsut", "umun" vs "umum")
                $binds[]   = 'BIND(' . $this->skorKataFuzzy($varian) . " AS ?s$i)";
                $filters[] = "?s$i > 0";                                  
                $skor[]    = "?s$i";
            }
            if ($skor) {
                $binds[] = 'BIND(' . implode(' + ', $skor) . ' AS ?skor)';
                $extra   = ' ?skor';
                $order   = 'ORDER BY DESC(?skor) ?nama ?id';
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

        return compact('binds', 'filters', 'extra', 'order');
    }

    /** Skor kata dengan toleransi typo ringan menggunakan pencarian substring modular / regex */
    private function skorKataFuzzy(array $varian): string
    {
        $bagian = array_map(function (string $v) {
            $l = $this->lit($v);
            // Jika kata terlalu pendek (<= 3 huruf), gunakan exact/contains biasa agar tidak salah tangkap
            if (mb_strlen($v) <= 3) {
                return 'IF(CONTAINS(LCASE(STR(?nama)), ' . $l . '), 3,'
                     . ' IF(CONTAINS(' . $this->teks(['?kabKota', '?kecamatan', '?kelurahan', '?alamat']) . ', ' . $l . '), 2,'
                     . ' IF(CONTAINS(' . $this->teks(['?jenisRS', '?tipeRS', '?kepemilikan']) . ', ' . $l . ')'
                     . ' || ' . $this->adaLabel(self::P_LAYANAN,  'CONTAINS(' . $this->norm('?lb') . ", $l)")
                     . ' || ' . $this->adaLabel(self::P_ASURANSI, 'CONTAINS(' . $this->norm('?lb') . ", $l)") . ', 1, 0)))';
            }

            // Untuk kata > 3 huruf, potong sedikit ujungnya (stemming sederhana/fuzzy substring) untuk toleransi typo di akhir kata
            $vPendek = mb_substr($v, 0, -1); 
            $lPendek = $this->lit($vPendek);

            return 'IF(CONTAINS(LCASE(STR(?nama)), ' . $l . ') || CONTAINS(LCASE(STR(?nama)), ' . $lPendek . '), 3,'
                 . ' IF(CONTAINS(' . $this->teks(['?kabKota', '?kecamatan', '?kelurahan', '?alamat']) . ', ' . $l . ') || CONTAINS(' . $this->teks(['?kabKota', '?kecamatan', '?kelurahan', '?alamat']) . ', ' . $lPendek . '), 2,'
                 . ' IF(CONTAINS(' . $this->teks(['?jenisRS', '?tipeRS', '?kepemilikan']) . ', ' . $l . ')'
                 . ' || ' . $this->adaLabel(self::P_LAYANAN,  'CONTAINS(' . $this->norm('?lb') . ", $l) || CONTAINS(" . $this->norm('?lb') . ", $lPendek)")
                 . ' || ' . $this->adaLabel(self::P_ASURANSI, 'CONTAINS(' . $this->norm('?lb') . ", $l) || CONTAINS(" . $this->norm('?lb') . ", $lPendek)") . ', 1, 0)))';
            }, $varian);

            return '(' . implode(' + ', $bagian) . ')';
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

    private function parseQuery(string $q): array
    {
        $q = mb_strtolower($q);
        foreach (self::PRA_FRASA as $dari => $ke) {
            $q = str_replace($dari, $ke, $q);
        }
        $kata = array_diff(preg_split('/[\s,.\/]+/u', $q, -1, PREG_SPLIT_NO_EMPTY), self::STOPWORD);

        return array_map(
            fn ($k) => array_values(array_unique(array_merge([$k], self::SINONIM[$k] ?? []))),
            array_values($kata)
        );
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
                'skor'         => $v('skor') !== null ? (int) $v('skor') : null,
                'menerimaBPJS' => $bpjs === null ? null : in_array(strtolower($bpjs), ['true', '1', 'ya', 'yes'], true),
                'layanan'      => $list('layanan'),
                'asuransi'     => $list('asuransi'),
                'foto'         => null,
                'deskripsi'    => null,
            ];
        })->unique('id')->values()->all();
    }
}