<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pencarian rumah sakit di SPARQL (Apache Jena Fuseki).
 * Bagian peta mengikuti implementasi bawaan (semuaUntukPeta & queryPeta).
 */
class RSSemantic
{
    private const STOPWORD = ['rumah', 'sakit', 'rs', 'di', 'yang', 'dan', 'dengan', 'untuk', 'kota', 'kab', 'kabupaten', 'kec', 'kecamatan', 'cari'];

    private const PRA_FRASA = [
        'bpjs ketenagakerjaan'=> 'bpjsketenagakerjaan', 'bpjs tenaga kerja'=>'bpjsketenagakerjaan',
        'bpjs tk'=>'bpjsketenagakerjaan', 'cuci darah'=>'hemodialisa', 'unit gawat darurat'=>'gawat darurat',
        'rsud'=>'umum daerah', 'rsia'=>'ibu dan anak', 'rsib'=>'ibu anak',
    ];

    private const SINONIM = [
        'igd'=>['gawat darurat'], 'ugd'=>['gawat darurat'], 'emergensi'=>['gawat darurat'],
        'kandungan'=>['obstetri', 'ginekologi'], 'bersalin'=>['obstetri', 'kia'], 'kanker'=>['onkologi', 'radioterapi'],
        'tht'=>['telinga hidung tenggorok'], 'icu'=>['intensif'], 'psikiatri'=>['jiwa'], 'hemodialisa'=>['dialisis'],
        'bpjsketenagakerjaan'=>['bpjs ketenagakerjaan', 'ketenagakerjaan', 'tenaga kerja'], 'mcu'=>['medical check up'],
    ];

    public ?string $queryCari = null;
    public ?string $queryHitung = null;

    // =====================================================================
    // API PUBLIK
    // =====================================================================

    public function semuaUntukPeta(): array
    {
        return array_values(array_filter($this->petakan($this->jalankan($this->queryPeta())), fn ($rs) =>
            $rs['lat'] !== null && $rs['lon'] !== null &&
            is_finite($rs['lat']) && is_finite($rs['lon']) &&
            abs($rs['lat']) <= 90 && abs($rs['lon']) <= 180
        ));
    }

    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);
        $qRaw = trim((string) ($filter['q'] ?? ''));
        $kelompokKata = $this->pecahKata($qRaw);

        if (isset($kelompokKata['bpjs'])) {
            $filter['bpjs'] = true;
            unset($kelompokKata['bpjs']);
        }

        $tokens = array_keys($kelompokKata);
        $kataRegex = implode(' ', $tokens);

        $this->queryCari = $this->queryPencarianStatis($kataRegex);
        $this->queryHitung = $this->queryPencarianHitungStatis($kataRegex);

        $kandidat = $this->petakan($this->jalankan($this->queryCari));
        $hasil = array_values(array_filter($kandidat, fn (array $rs) =>
            $this->cocokFilter($rs, $filter) && (empty($kelompokKata) || $this->cocokKata($rs, $kelompokKata))
        ));

        // Fallback typo ringan (misal "mettamedika", "metta)medika", "mett", "mettaa medikaa")
        if (empty($hasil) && !empty($tokens)) {
            $semua = $this->petakan($this->jalankan($this->queryIndexStatis()));
            $hasil = $this->cariTypoRingan($semua, $filter, $tokens);
        }

        $dekat = $this->koordinatDekat($filter);
        if ($dekat && $hasil) {
            foreach ($hasil as &$rs) {
                $rs['jarak_km'] = $this->jarakKm($dekat[0], $dekat[1], $rs['lat'], $rs['lon']);
            }
            unset($rs);
        }

        if (!empty($tokens) && $hasil) {
            $fraseNorm = $this->normTeks($qRaw);
            foreach ($hasil as &$rs) {
                $rs['_skor'] = $this->hitungSkor($rs, $tokens, $fraseNorm);
            }
            unset($rs);

            usort($hasil, function ($a, $b) use ($dekat) {
                if ($dekat) {
                    $cmpJarak = ($a['jarak_km'] ?? INF) <=> ($b['jarak_km'] ?? INF);
                    if ($cmpJarak !== 0) return $cmpJarak;
                }
                return ($b['_skor'] ?? 0) <=> ($a['_skor'] ?? 0)
                    ?: strcmp((string) ($a['nama'] ?? ''), (string) ($b['nama'] ?? ''));
            });
        } elseif ($dekat && $hasil) {
            usort($hasil, fn ($a, $b) => ($a['jarak_km'] ?? INF) <=> ($b['jarak_km'] ?? INF)
                ?: strcmp((string) ($a['nama'] ?? ''), (string) ($b['nama'] ?? '')));
        }

        $total = count($hasil);
        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman = min(max(1, $halaman), $terakhir);

        return [
            'data'            => array_slice($hasil, ($halaman - 1) * $perHalaman, $perHalaman),
            'total'           => $total,
            'halaman'         => $halaman,
            'perHalaman'      => $perHalaman,
            'halamanTerakhir' => $terakhir,
        ];
    }

    public function temukan(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) return null;
        $ns = rtrim(config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'), '/');
        return $this->petakan($this->jalankan($this->queryDetail('<' . $ns . '/' . $id . '>')))[0] ?? null;
    }

    public function opsiLokasi(): array
    {
        return $this->ambilOpsi($this->queryOpsiLokasi());
    }

    public function opsiJenis(): array
    {
        return $this->ambilOpsi($this->queryOpsiJenis());
    }

    public function opsiFilter(): array
    {
        return [
            'lokasi'   => $this->opsiLokasi(),
            'jenis'    => $this->opsiJenis(),
            'layanan'  => $this->ambilOpsi($this->queryOpsiLayanan()),
            'asuransi' => $this->ambilOpsi($this->queryOpsiAsuransi()),
        ];
    }

    // =====================================================================
    // QUERY SPARQL PER FITUR
    // =====================================================================

    private function queryIndexStatis(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota ?jenisRS ?menerimaBPJS ?lat ?long ?layanan ?asuransi
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:kecamatan ?kecamatan }
                OPTIONAL { ?id rs:kelurahan ?kelurahan }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id geo:lat ?lat }
                OPTIONAL { ?id geo:long ?long }
                OPTIONAL {
                    ?id rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }
                    BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }
                OPTIONAL {
                    ?id rs:jenisRS ?jn .
                    OPTIONAL { ?jn rdfs:label ?lj }
                    BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS)
                }
                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_layanan; separator="|") AS ?layanan)
                    WHERE {
                        ?id rs:menyediakanLayanan ?v_layanan .
                        OPTIONAL { ?v_layanan rdfs:label ?l_layanan }
                        BIND(COALESCE(STR(?l_layanan), REPLACE(STR(?v_layanan), "^.*[/#]", "")) AS ?lbl_layanan)
                    }
                    GROUP BY ?id
                }
                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_asuransi; separator="|") AS ?asuransi)
                    WHERE {
                        ?id rs:asuransiRekanan ?v_asuransi .
                        OPTIONAL { ?v_asuransi rdfs:label ?l_asuransi }
                        BIND(COALESCE(STR(?l_asuransi), REPLACE(STR(?v_asuransi), "^.*[/#]", "")) AS ?lbl_asuransi)
                    }
                    GROUP BY ?id
                }
            }
            ORDER BY ?nama ?id';
    }

    private function queryPencarianStatis(string $kataAwal): string
    {
        $aman = $this->lit($this->normTeks($kataAwal));

        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota ?jenisRS ?menerimaBPJS ?lat ?long ?layanan ?asuransi
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:kecamatan ?kecamatan }
                OPTIONAL { ?id rs:kelurahan ?kelurahan }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id geo:lat ?lat }
                OPTIONAL { ?id geo:long ?long }
                OPTIONAL {
                    ?id rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }
                    BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }
                OPTIONAL {
                    ?id rs:jenisRS ?jn .
                    OPTIONAL { ?jn rdfs:label ?lj }
                    BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS)
                }
                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_layanan; separator="|") AS ?layanan)
                    WHERE {
                        ?id rs:menyediakanLayanan ?v_layanan .
                        OPTIONAL { ?v_layanan rdfs:label ?l_layanan }
                        BIND(COALESCE(STR(?l_layanan), REPLACE(STR(?v_layanan), "^.*[/#]", "")) AS ?lbl_layanan)
                    }
                    GROUP BY ?id
                }
                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_asuransi; separator="|") AS ?asuransi)
                    WHERE {
                        ?id rs:asuransiRekanan ?v_asuransi .
                        OPTIONAL { ?v_asuransi rdfs:label ?l_asuransi }
                        BIND(COALESCE(STR(?l_asuransi), REPLACE(STR(?v_asuransi), "^.*[/#]", "")) AS ?lbl_asuransi)
                    }
                    GROUP BY ?id
                }

                FILTER(
                    ' . ($aman === '""' ? 'true' : '
                    REGEX(LCASE(STR(?nama)), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?alamat), "")), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?kabKota), "")), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?kecamatan), "")), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?asuransi), "")), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?layanan), "")), ' . $aman . ', "i")') . '
                )
            }
            ORDER BY ?nama ?id';
    }

    private function queryPencarianHitungStatis(string $kataAwal): string
    {
        $aman = $this->lit($this->normTeks($kataAwal));

        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL {
                    ?id rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?lk }
                    BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }

                FILTER(
                    ' . ($aman === '""' ? 'true' : '
                    REGEX(LCASE(STR(?nama)), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?alamat), "")), ' . $aman . ', "i") ||
                    REGEX(LCASE(COALESCE(STR(?kabKota), "")), ' . $aman . ', "i")') . '
                )
            }';
    }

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

                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_layanan; separator="|") AS ?layanan)
                    WHERE {
                        ?id rs:menyediakanLayanan ?v_layanan .
                        OPTIONAL { ?v_layanan rdfs:label ?l_layanan }
                        BIND(COALESCE(STR(?l_layanan), REPLACE(STR(?v_layanan), "^.*[/#]", "")) AS ?lbl_layanan)
                    }
                    GROUP BY ?id
                }

                OPTIONAL {
                    SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_asuransi; separator="|") AS ?asuransi)
                    WHERE {
                        ?id rs:asuransiRekanan ?v_asuransi .
                        OPTIONAL { ?v_asuransi rdfs:label ?l_asuransi }
                        BIND(COALESCE(STR(?l_asuransi), REPLACE(STR(?v_asuransi), "^.*[/#]", "")) AS ?lbl_asuransi)
                    }
                    GROUP BY ?id
                }
            }';
    }

    private function queryPeta(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?lat ?long
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama ;
                    geo:lat ?lat ;
                    geo:long ?long .
                OPTIONAL { ?id schema:streetAddress ?alamat }
            }
            ORDER BY ?nama';
    }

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

    private function queryOpsiLayanan(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?nilai
            WHERE {
                ?id a rs:RumahSakit ;
                    rs:menyediakanLayanan ?v .
                OPTIONAL { ?v rdfs:label ?vl }
                BIND(COALESCE(?vl, REPLACE(STR(?v), "^.*[/#]", "")) AS ?nilai)
                FILTER(STRLEN(STR(?nilai)) > 0)
            }
            ORDER BY ?nilai';
    }

    private function queryOpsiAsuransi(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?nilai
            WHERE {
                ?id a rs:RumahSakit ;
                    rs:asuransiRekanan ?v .
                OPTIONAL { ?v rdfs:label ?vl }
                BIND(COALESCE(?vl, REPLACE(STR(?v), "^.*[/#]", "")) AS ?nilai)
                FILTER(STRLEN(STR(?nilai)) > 0)
            }
            ORDER BY ?nilai';
    }

    private function ambilOpsi(string $query): array
    {
        $nilai = array_map(fn ($row) => $this->rapikan($row['nilai']['value'] ?? ''), $this->jalankan($query));
        $nilai = array_values(array_unique(array_filter($nilai)));
        natcasesort($nilai);
        return array_values($nilai);
    }

    // =====================================================================
    // FILTER, SINONIM, SKOR & TYPO RINGAN
    // =====================================================================

    private function cocokFilter(array $rs, array $filter): bool
    {
        if (!empty($filter['lokasi']) && mb_strtolower($this->rapikan((string) ($rs['lokasi'] ?? ''))) !== mb_strtolower($this->rapikan((string) $filter['lokasi']))) {
            return false;
        }
        if (!empty($filter['jenis']) && mb_strtolower($this->rapikan((string) ($rs['jenisRS'] ?? ''))) !== mb_strtolower($this->rapikan((string) $filter['jenis']))) {
            return false;
        }
        if (!empty($filter['bpjs'])) {
            $adaBpjs = ($rs['menerimaBPJS'] ?? false) === true;
            if (!$adaBpjs) {
                foreach ((array) ($rs['asuransi'] ?? []) as $item) {
                    if (str_contains(mb_strtolower((string) $item), 'bpjs kesehatan')) { $adaBpjs = true; break; }
                }
            }
            if (!$adaBpjs) return false;
        }
        if (!empty($filter['layanan'])) {
            $cari = mb_strtolower($this->rapikan((string) $filter['layanan']));
            $ada = false;
            foreach ((array) ($rs['layanan'] ?? []) as $item) {
                if (str_contains(mb_strtolower((string) $item), $cari)) { $ada = true; break; }
            }
            if (!$ada) return false;
        }
        if (!empty($filter['asuransi'])) {
            $cari = mb_strtolower($this->rapikan((string) $filter['asuransi']));
            $ada = false;
            foreach ((array) ($rs['asuransi'] ?? []) as $item) {
                if (str_contains(mb_strtolower((string) $item), $cari)) { $ada = true; break; }
            }
            if (!$ada) return false;
        }
        return true;
    }

    private function cocokKata(array $rs, array $kelompokKata): bool
    {
        $teks = $this->normTeks(implode(' ', [
            (string) ($rs['nama'] ?? ''),
            (string) ($rs['alamat'] ?? ''),
            (string) ($rs['lokasi'] ?? ''),
            (string) ($rs['jenisRS'] ?? ''),
            implode(' ', (array) ($rs['layanan'] ?? [])),
            implode(' ', (array) ($rs['asuransi'] ?? [])),
        ]));
        $tanpaSpasi = str_replace(' ', '', $teks);

        $gabungUtama = implode('', array_keys($kelompokKata));
        if ($gabungUtama !== '' && str_contains($tanpaSpasi, $gabungUtama)) {
            return true;
        }

        foreach ($kelompokKata as $varian) {
            $cocokVarian = false;
            foreach ($varian as $v) {
                $vKompak = str_replace(' ', '', $v);
                if ($v !== '' && (str_contains($teks, $v) || ($vKompak !== '' && str_contains($tanpaSpasi, $vKompak)))) {
                    $cocokVarian = true;
                    break;
                }
            }
            if (!$cocokVarian) return false;
        }
        return true;
    }

    private function cariTypoRingan(array $kandidat, array $filter, array $tokens): array
    {
        $cocok = [];
        $gabungTokens = implode('', $tokens);

        foreach ($kandidat as $rs) {
            if (!$this->cocokFilter($rs, $filter)) continue;
            $kataNama = array_values(array_filter(explode(' ', $this->normTeks((string) ($rs['nama'] ?? '')))));
            $namaGabung = implode('', $kataNama);

            $adaCocok = false;

            if (strlen($gabungTokens) >= 4 && $namaGabung !== '' &&
                (str_contains($namaGabung, $gabungTokens) || levenshtein($gabungTokens, $namaGabung) <= 3)) {
                $adaCocok = true;
            }

            if (!$adaCocok) {
                foreach ($tokens as $tok) {
                    if (strlen($tok) < 3) continue;
                    foreach ($kataNama as $bagian) {
                        if (str_contains($bagian, $tok) || levenshtein($tok, $bagian) <= 2) {
                            $adaCocok = true;
                            break 2;
                        }
                    }
                }
            }

            if ($adaCocok) {
                $rs['skor'] = 1;
                $cocok[] = $rs;
            }
        }
        return $cocok;
    }

    private function hitungSkor(array $rs, array $tokens, string $fraseNorm): int
    {
        $nama = $this->normTeks((string) ($rs['nama'] ?? ''));
        $namaGabung = str_replace(' ', '', $nama);
        $fraseGabung = str_replace(' ', '', $fraseNorm);

        if ($fraseGabung !== '' && str_contains($namaGabung, $fraseGabung)) {
            return 100;
        }

        $cocok = 0;
        foreach ($tokens as $tok) {
            if (str_contains($nama, $tok) || str_contains($namaGabung, $tok)) {
                $cocok++;
            }
        }
        return $cocok === count($tokens) ? 60 : ($cocok * 20);
    }

    private function normTeks(string $teks): string
    {
        $teks = mb_strtolower($teks);
        $teks = (string) preg_replace('/[^a-z0-9\s]/', ' ', $teks);
        $teks = (string) preg_replace('/\s+/', ' ', trim($teks));
        return (string) preg_replace('/([a-z])\1+/', '$1', $teks);
    }

    private function pecahKata(string $q): array
    {
        $q = mb_strtolower($q);
        foreach (self::PRA_FRASA as $dari => $ke) {
            $q = str_replace($dari, $ke, $q);
        }

        $norm = $this->normTeks($q);
        if ($norm === '') return [];

        $stop = array_map(fn ($s) => $this->normTeks($s), self::STOPWORD);
        $kata = array_values(array_filter(explode(' ', $norm), fn ($k) => $k !== '' && !in_array($k, $stop, true)));

        $hasil = [];
        foreach ($kata as $k) {
            $varian = array_merge([$k], self::SINONIM[$k] ?? []);
            $hasil[$k] = array_values(array_unique(array_filter(array_map(fn ($v) => $this->normTeks($v), $varian))));
        }
        return $hasil;
    }

    // =====================================================================
    // UTILITAS
    // =====================================================================

    private function prefixes(): string
    {
        $ns = config('services.jena.ontology_ns', 'https://XtraHealth.id/rs-sumut/ontology#');
        return "PREFIX rs: <$ns>\nPREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
            . "PREFIX schema: <https://schema.org/>\nPREFIX geo: <http://www.w3.org/2003/01/geo/wgs84_pos#>\n";
    }

    private function lit(string $s): string
    {
        return '"' . strtr($s, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']) . '"';
    }

    private function rapikan(string $t): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    private function koordinatDekat(array $filter): ?array
    {
        $d = $filter['dekat'] ?? null;
        if (is_array($d) && count($d) === 2 && is_numeric($d[0]) && is_numeric($d[1])
            && abs((float) $d[0]) <= 90 && abs((float) $d[1]) <= 180) {
            return [(float) $d[0], (float) $d[1]];
        }
        return null;
    }

    private function jarakKm(float $aLat, float $aLon, ?float $bLat, ?float $bLon): ?float
    {
        if ($bLat === null || $bLon === null || !is_finite($bLat) || !is_finite($bLon)
            || abs($bLat) > 90 || abs($bLon) > 180) return null;
        $r = 6371.0088;
        $dLat = deg2rad($bLat - $aLat);
        $dLon = deg2rad($bLon - $aLon);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($aLat)) * cos(deg2rad($bLat)) * sin($dLon / 2) ** 2;
        return round(2 * $r * asin(min(1, sqrt(max(0, $h)))), 2);
    }

    private function jalankan(string $query): array
    {
        $endpoint = config('services.jena.sparql_endpoint');
        $ambil = fn () => Http::timeout(15)->asForm()->accept('application/sparql-results+json')
            ->post($endpoint, ['query' => $query])->throw()->json('results.bindings', []);
        $menit = (int) config('services.jena.cache_menit', 30);
        return $menit > 0 ? Cache::remember('sparql:' . md5($query), now()->addMinutes($menit), $ambil) : $ambil();
    }

    private function petakan(array $bindings): array
    {
        return collect($bindings)->map(function (array $row) {
            $v = fn (string $key) => $row[$key]['value'] ?? null;
            $list = fn (string $key) => array_values(array_unique(array_filter(
                array_map(fn ($x) => $this->rapikan($x), explode('|', (string) $v($key)))
            )));
            $bpjs = $v('menerimaBPJS');
            $uri = $v('id') ?? '';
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
                'lat'          => $v('lat') !== null ? (float) $v('lat') : null,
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