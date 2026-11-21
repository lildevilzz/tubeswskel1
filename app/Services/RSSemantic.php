<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pemulihan gabungan: basis fitur RS Ratu dengan kompatibilitas pencarian Ren.
 * Filter tetap dieksekusi lewat Fuseki, GPS mengurutkan sebelum pagination.
 */
class RSSemantic
{
    private const P_LAYANAN = 'rs:menyediakanLayanan';
    private const P_ASURANSI = 'rs:asuransiRekanan';
    private const STOPWORD = ['rumah','sakit','rs','di','yang','dan','dengan','untuk','kota','kab','kabupaten','kec','kecamatan','cari'];
    private const PRA_FRASA = [
        'bpjs ketenagakerjaan' => 'bpjsketenagakerjaan',
        'bpjs tenaga kerja' => 'bpjsketenagakerjaan',
        'bpjs tk' => 'bpjsketenagakerjaan',
        'cuci darah' => 'hemodialisa',
        'unit gawat darurat' => 'gawat darurat',
        'rsud' => 'umum daerah',
    ];
    private const SINONIM = [
        'igd'=>['gawat darurat'], 'ugd'=>['gawat darurat'],
        'kandungan'=>['obstetri','ginekologi'], 'bersalin'=>['obstetri','kia'],
        'kanker'=>['onkologi','radioterapi'], 'tht'=>['telinga hidung tenggorok'],
        'icu'=>['intensif'], 'psikiatri'=>['jiwa'], 'hemodialisa'=>['dialisis'],
        'bpjsketenagakerjan'=>['bpjs ketenagakerjaan', 'ketenagakerjaan', 'tenaga kerja'],
    ];

    public ?string $queryCari = null;
    public ?string $queryHitung = null;

    public function semuaUntukPeta(): array
    {
        $query = $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?lat ?long ?mapsUrl WHERE {
                ?id a rs:RumahSakit ; schema:name ?nama ; geo:lat ?lat ; geo:long ?long .
                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
            } ORDER BY ?nama';
        return array_values(array_filter($this->petakan($this->jalankan($query)), fn ($rs) =>
            $rs['lat'] !== null && $rs['lon'] !== null &&
            is_finite($rs['lat']) && is_finite($rs['lon']) &&
            abs($rs['lat']) <= 90 && abs($rs['lon']) <= 180
        ));
    }

    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);
        $k = $this->kondisi($filter);
        $this->queryHitung = $this->queryHitung($k);
        $total = (int) ($this->jalankan($this->queryHitung)[0]['total']['value'] ?? 0);
        // Fallback typo hanya jika keyword diisi dan pencarian tepat tidak menemukan hasil.
        // Filter medis, wilayah, jadwal, BPJS dan asuransi tetap diterapkan di Fuseki.
        if ($total === 0 && trim((string) ($filter['q'] ?? '')) !== '') {
            $fuzzy = $this->cariFuzzy($filter, $halaman, $perHalaman);
            if ($fuzzy !== null) {
                return $fuzzy;
            }
        }

        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman = min(max(1, $halaman), $terakhir);

        $dekat = $filter['dekat'] ?? null;
        $urutTerdekat = is_array($dekat) && count($dekat) === 2 &&
            is_numeric($dekat[0]) && is_numeric($dekat[1]) &&
            abs((float) $dekat[0]) <= 90 && abs((float) $dekat[1]) <= 180;

        if ($urutTerdekat && $total > 0) {
            // Urutkan SEMUA hasil sebelum pagination, bukan hanya 12 hasil di halaman saat ini.
            $this->queryCari = $this->queryDaftar($k, '');
            $semua = $this->petakan($this->jalankan($this->queryCari));
            foreach ($semua as &$rs) {
                $rs['jarak_km'] = $this->jarakKm((float) $dekat[0], (float) $dekat[1], $rs['lat'], $rs['lon']);
            }
            unset($rs);
            usort($semua, fn ($a, $b) => ($a['jarak_km'] ?? INF) <=> ($b['jarak_km'] ?? INF)
                ?: strcmp($a['nama'], $b['nama']));
            $data = array_slice($semua, ($halaman - 1) * $perHalaman, $perHalaman);
        } else {
            $this->queryCari = $this->queryDaftar($k, 'LIMIT ' . $perHalaman . ' OFFSET ' . (($halaman - 1) * $perHalaman));
            $data = $total > 0 ? $this->petakan($this->jalankan($this->queryCari)) : [];
        }

        return ['data'=>$data, 'total'=>$total, 'halaman'=>$halaman,
            'perHalaman'=>$perHalaman, 'halamanTerakhir'=>$terakhir];
    }

    /**
     * Cadangan fuzzy untuk typo pada NAMA RS saja. Jangan melonggarkan filter medis.
     * Mengambil kandidat dari Fuseki setelah semua filter selain q diterapkan.
     */
    private function cariFuzzy(array $filter, int $halaman, int $perHalaman): ?array
    {
        $kata = $this->parseQuery((string) ($filter['q'] ?? ''));
        $tokens = array_values(array_filter(array_map(
            fn (array $varian) => $varian[0] ?? '', $kata
        ), fn (string $token) => $token !== '' && $token !== 'bpjs'));
        if (!$tokens) return null;

        $kandidatFilter = $filter;
        $kandidatFilter['q'] = '';
        // Keyword "bpjs" pada pencarian biasa tetap menjadi syarat BPJS.
        if (count($tokens) < count($kata)) $kandidatFilter['bpjs'] = true;

        $k = $this->kondisi($kandidatFilter);
        $queryKandidat = $this->queryDaftar($k, '');
        $semua = $this->petakan($this->jalankan($queryKandidat));
        $cocok = [];
        foreach ($semua as $rs) {
            $skor = $this->skorFuzzyNama($tokens, (string) ($rs['nama'] ?? ''));
            if ($skor !== null) {
                $rs['skor'] = $skor;
                $cocok[] = $rs;
            }
        }
        if (!$cocok) return null;

        $dekat = $filter['dekat'] ?? null;
        $urutTerdekat = is_array($dekat) && count($dekat) === 2 &&
            is_numeric($dekat[0]) && is_numeric($dekat[1]) &&
            abs((float) $dekat[0]) <= 90 && abs((float) $dekat[1]) <= 180;
        if ($urutTerdekat) {
            foreach ($cocok as &$rs) {
                $rs['jarak_km'] = $this->jarakKm((float) $dekat[0], (float) $dekat[1], $rs['lat'], $rs['lon']);
            }
            unset($rs);
            usort($cocok, fn ($a, $b) => ($a['jarak_km'] ?? INF) <=> ($b['jarak_km'] ?? INF)
                ?: ($b['skor'] <=> $a['skor']) ?: strcmp($a['nama'], $b['nama']));
        } else {
            usort($cocok, fn ($a, $b) => ($b['skor'] <=> $a['skor']) ?: strcmp($a['nama'], $b['nama']));
        }

        $total = count($cocok);
        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman = min(max(1, $halaman), $terakhir);
        $this->queryHitung = $this->queryHitung($k);
        $this->queryCari = $queryKandidat;
        return [
            'data' => array_slice($cocok, ($halaman - 1) * $perHalaman, $perHalaman),
            'total' => $total,
            'halaman' => $halaman,
            'perHalaman' => $perHalaman,
            'halamanTerakhir' => $terakhir,
        ];
    }

    /**
     * Fuzzy untuk SEMUA nama rumah sakit, tanpa daftar nama hardcoded.
     * Gabungkan edit distance dan Jaro-Winkler untuk variasi ejaan,
     * substitusi vokal, dan huruf yang tertukar/tidak bersebelahan.
     */
    private function skorFuzzyNama(array $tokens, string $nama): ?float
    {
        $namaNorm = $this->normKeyword($nama);
        $kataNama = array_values(array_filter(explode(' ', $namaNorm),
            fn (string $t) => $t !== '' && !in_array($t, self::STOPWORD, true)));
        if (!$kataNama) return null;

        $totalSkor = 0.0;
        foreach ($tokens as $token) {
            $terbaik = 0.0;
            foreach ($kataNama as $target) {
                if ($token === $target) { $terbaik = 1.0; break; }
                $panjang = max(strlen($token), strlen($target));
                if ($panjang < 3 || abs(strlen($token) - strlen($target)) > 3) continue;

                if (strlen($token) >= 4 && str_contains($target, $token)) {
                    $terbaik = max($terbaik, 0.96);
                    continue;
                }

                $jarak = min(
                    $this->jarakDamerau($token, $target),
                    $this->jarakDamerau($this->normFonetik($token), $this->normFonetik($target))
                );
                $editScore = 1 - $jarak / $panjang;
                $jaro = max(
                    $this->jaroWinkler($token, $target),
                    $this->jaroWinkler($this->normFonetik($token), $this->normFonetik($target))
                );

                // Kata pendek harus sangat dekat; kata panjang boleh punya
                // beberapa perubahan, selama urutan huruf masih cukup mirip.
                $batasEdit = $panjang <= 4 ? 1 : ($panjang <= 6 ? 2 : ($panjang <= 10 ? 3 : 4));
                $lolosEdit = $jarak <= $batasEdit && $editScore >= ($panjang <= 4 ? 0.75 : 0.58);
                $lolosJaro = $panjang >= 6 && $jaro >= 0.82;
                if ($lolosEdit || $lolosJaro) {
                    $terbaik = max($terbaik, $editScore, $jaro);
                }
            }
            if ($terbaik <= 0) return null;
            $totalSkor += $terbaik;
        }
        return round($totalSkor / count($tokens), 4);
    }

    /** Similarity 0..1, memperhitungkan karakter sama meski posisinya bergeser. */
    private function jaroWinkler(string $a, string $b): float
    {
        if ($a === $b) return 1.0;
        $n = strlen($a); $m = strlen($b);
        if ($n === 0 || $m === 0) return 0.0;
        $rentang = max(0, intdiv(max($n, $m), 2) - 1);
        $matchA = array_fill(0, $n, false);
        $matchB = array_fill(0, $m, false);
        $matches = 0;
        for ($i = 0; $i < $n; $i++) {
            for ($j = max(0, $i - $rentang); $j < min($m, $i + $rentang + 1); $j++) {
                if (!$matchB[$j] && $a[$i] === $b[$j]) {
                    $matchA[$i] = true;
                    $matchB[$j] = true;
                    $matches++;
                    break;
                }
            }
        }
        if ($matches === 0) return 0.0;
        $transpositions = 0;
        $j = 0;
        for ($i = 0; $i < $n; $i++) {
            if (!$matchA[$i]) continue;
            while (!$matchB[$j]) $j++;
            if ($a[$i] !== $b[$j]) $transpositions++;
            $j++;
        }
        $jaro = ($matches / $n + $matches / $m +
            ($matches - $transpositions / 2) / $matches) / 3;
        $prefix = 0;
        while ($prefix < min(4, $n, $m) && $a[$prefix] === $b[$prefix]) $prefix++;
        return $jaro >= 0.7 ? $jaro + $prefix * 0.1 * (1 - $jaro) : $jaro;
    }

    /** Normalisasi fonetik terbatas untuk variasi C/K di awal nama. */
    private function normFonetik(string $kata): string
    {
        return preg_replace('/^c(?=[aou])/', 'k', $kata);
    }

    /** Optimal String Alignment distance: edit, hapus, tambah, dan tukar huruf bersebelahan. */
    private function jarakDamerau(string $a, string $b): int
    {
        $n = strlen($a);
        $m = strlen($b);
        $d = [];
        for ($i = 0; $i <= $n; $i++) $d[$i] = [$i];
        for ($j = 0; $j <= $m; $j++) $d[0][$j] = $j;

        for ($i = 1; $i <= $n; $i++) {
            for ($j = 1; $j <= $m; $j++) {
                $biaya = $a[$i - 1] === $b[$j - 1] ? 0 : 1;
                $d[$i][$j] = min(
                    $d[$i - 1][$j] + 1,
                    $d[$i][$j - 1] + 1,
                    $d[$i - 1][$j - 1] + $biaya
                );
                if ($i > 1 && $j > 1 && $a[$i - 1] === $b[$j - 2]
                    && $a[$i - 2] === $b[$j - 1]) {
                    $d[$i][$j] = min($d[$i][$j], $d[$i - 2][$j - 2] + 1);
                }
            }
        }
        return $d[$n][$m];
    }

    public function temukan(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) return null;
        $ns = rtrim(config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'), '/');
        return $this->petakan($this->jalankan($this->queryDetail('<' . $ns . '/' . $id . '>')))[0] ?? null;
    }

    public function opsiFilter(): array
    {
        $query = $this->prefixes() . '
            SELECT DISTINCT ?kunci ?nilai WHERE {
                { ?s a rs:KabKota ; rdfs:label ?nilai . BIND("lokasi" AS ?kunci) }
                UNION { ?s a rs:JenisRS ; rdfs:label ?nilai . BIND("jenis" AS ?kunci) }
                UNION { ?id a rs:RumahSakit ; rs:menyediakanLayanan ?v .
                        OPTIONAL { ?v rdfs:label ?vl }
                        BIND(COALESCE(?vl, REPLACE(STR(?v), "^.*[/#]", "")) AS ?nilai)
                        BIND("layanan" AS ?kunci) }
                UNION { ?id a rs:RumahSakit ; rs:asuransiRekanan ?v .
                        OPTIONAL { ?v rdfs:label ?vl }
                        BIND(COALESCE(?vl, REPLACE(STR(?v), "^.*[/#]", "")) AS ?nilai)
                        BIND("asuransi" AS ?kunci) }
            }';
        $opsi = ['lokasi'=>[], 'jenis'=>[], 'tipe'=>[], 'kepemilikan'=>[], 'layanan'=>[], 'asuransi'=>[]];
        foreach ($this->jalankan($query) as $row) {
            $key = $row['kunci']['value'] ?? '';
            if (array_key_exists($key, $opsi)) $opsi[$key][] = $this->rapikan($row['nilai']['value'] ?? '');
        }
        foreach ($opsi as $key => $values) {
            $values = array_values(array_unique(array_filter($values)));
            natcasesort($values);
            $opsi[$key] = array_values($values);
        }
        return $opsi;
    }

    /** Kompatibilitas dengan pemanggil dari versi main sebelumnya. */
    public function opsiLokasi(): array
    {
        return $this->opsiFilter()['lokasi'];
    }

    public function opsiJenis(): array
    {
        return $this->opsiFilter()['jenis'];
    }

    private function prefixes(): string
    {
        $ns = config('services.jena.ontology_ns', 'https://XtraHealth.id/rs-sumut/ontology#');
        return "PREFIX rs: <$ns>\nPREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
            . "PREFIX schema: <https://schema.org/>\nPREFIX geo: <http://www.w3.org/2003/01/geo/wgs84_pos#>\n";
    }

    private function kondisi(array $filter): array
    {
        $binds = []; $filters = []; $order = 'ORDER BY ?nama ?id';
        $bpjs = !empty($filter['bpjs']);
        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $tokenFilters = [];
            foreach ($this->parseQuery($q) as $varian) {
                if ($varian[0] === 'bpjs') { $bpjs = true; continue; }
                $tokenFilters[] = $this->filterToken($varian);
            }
            if ($tokenFilters) {
                $binds = $this->bindNorm();
                $filters[] = '(' . implode(' && ', $tokenFilters) . ')';
            }
        }
        foreach (['lokasi'=>'?kabKota', 'jenis'=>'?jenisRS', 'tipe'=>'?tipeRS', 'kepemilikan'=>'?kepemilikan'] as $param=>$var) {
            if (!empty($filter[$param])) {
                $filters[] = $this->norm($var) . ' = ' . $this->lit(mb_strtolower($this->rapikan($filter[$param])));
            }
        }
        if (!empty($filter['nama'])) {
            $filters[] = 'CONTAINS(LCASE(STR(?nama)), ' . $this->lit(mb_strtolower($filter['nama'])) . ')';
        }
        if (!empty($filter['layanan'])) {
            $filters[] = $this->adaLabel(self::P_LAYANAN,
                'CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['layanan'])) . ')');
        }
        if (!empty($filter['asuransi'])) {
            $filters[] = $this->adaLabel(self::P_ASURANSI,
                'CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['asuransi'])) . ')');
        }
        if ($bpjs) {
            $filters[] = '(COALESCE(?menerimaBPJS, false) = true || '
                . $this->adaLabel(self::P_ASURANSI, 'CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")') . ')';
        }
        // Spesialis + hari harus cocok pada dokter yang SAMA.
        // Nama predicate disetel lewat config/services.php atau env agar sesuai ontologi RDF aktual.
        $spesialis = trim((string) ($filter['spesialis'] ?? ''));
        $hari = trim((string) ($filter['hari'] ?? ''));
        if ($spesialis !== '' || $hari !== '') {
            $dokterPredicate = $this->iriConfig('sumutcare.rdf.dokter');
            $spesialisPredicate = $this->iriConfig('sumutcare.rdf.spesialis');
            $jadwalPredicate = $this->iriConfig('sumutcare.rdf.jadwal');
            $hariPredicate = $this->iriConfig('sumutcare.rdf.hari');
            if ($dokterPredicate && (!$spesialis || $spesialisPredicate) && (!$hari || ($jadwalPredicate && $hariPredicate))) {
                $exists = '?id <' . $dokterPredicate . '> ?dokter . ';
                if ($spesialis !== '') {
                    $exists .= '?dokter <' . $spesialisPredicate . '> ?sp . '
                        . 'OPTIONAL { ?sp rdfs:label ?spLabel } '
                        . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?spLabel, ?sp))), '
                        . $this->lit(mb_strtolower($spesialis)) . ')) ';
                }
                if ($hari !== '') {
                    $exists .= '?dokter <' . $jadwalPredicate . '> ?jadwal . '
                        . '?jadwal <' . $hariPredicate . '> ?hariPraktik . '
                        . 'OPTIONAL { ?hariPraktik rdfs:label ?hariLabel } '
                        . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?hariLabel, ?hariPraktik))), '
                        . $this->lit(mb_strtolower($hari)) . ')) ';
                }
                $filters[] = 'EXISTS { ' . $exists . ' }';
            } else {
                // Fail closed: jangan tampilkan RS yang tidak terbukti memenuhi syarat.
                $filters[] = 'false';
            }
        }
        return ['binds'=>$binds, 'filters'=>$filters, 'extra'=>'', 'order'=>$order];
    }

    private function iriConfig(string $key): ?string
    {
        $iri = trim((string) config($key, ''));
        return preg_match('~^https?://[^<>"\s]+$~', $iri) ? $iri : null;
    }

    private function bindNorm(): array
    {
        return [
            'BIND(' . $this->normSparql('COALESCE(STR(?nama), "")') . ' AS ?nama_norm)',
            'BIND(' . $this->normSparql('COALESCE(STR(?alamat), "")') . ' AS ?alamat_norm)',
            'BIND(' . $this->normSparql($this->teks(['?kabKota','?kecamatan','?kelurahan'])) . ' AS ?lokasi_norm)',
            'BIND(' . $this->normSparql($this->teks(['?jenisRS','?tipeRS','?kepemilikan'])) . ' AS ?profil_norm)',
        ];
    }

    private function filterToken(array $varian): string
    {
        $atau = [];
        foreach ($varian as $v) {
            $p = $this->lit($v);
            foreach (['?alamat_norm','?lokasi_norm','?nama_norm','?profil_norm'] as $bidang) {
                $atau[] = "REGEX($bidang, $p, \"i\")";
            }

            // Pencarian dari Ren: ejaan tanpa spasi juga tetap ditemukan.
            // Contoh: bpjsketenagakerjaan => label 'BPJS Ketenagakerjaan'.
            $tanpaSpasi = preg_replace('/[^a-z0-9]/', '', $v);
            if ($tanpaSpasi !== '') {
                $kompak = $this->lit($tanpaSpasi);
                foreach (['?nama_norm', '?profil_norm'] as $bidang) {
                    $atau[] = 'REGEX(REPLACE(' . $bidang . ', " ", ""), ' . $kompak . ', "i")';
                }
            }

            $labelNorm = $this->normSparql('STR(?lb)');
            $atau[] = $this->adaLabel(self::P_LAYANAN, "REGEX($labelNorm, $p, \"i\")");
            $atau[] = $this->adaLabel(self::P_ASURANSI, "REGEX($labelNorm, $p, \"i\")");
            if ($tanpaSpasi !== '') {
                $kompak = $this->lit($tanpaSpasi);
                $labelKompak = 'REPLACE(LCASE(STR(?lb)), "[^a-z0-9]", "")';
                $atau[] = $this->adaLabel(self::P_ASURANSI, 'REGEX(' . $labelKompak . ', ' . $kompak . ', "i")');
            }
        }
        return '(' . implode(' || ', $atau) . ')';
    }

    private function polaDasar(): string
    {
        return '
            ?id a rs:RumahSakit ; schema:name ?nama .
            OPTIONAL { ?id schema:streetAddress ?alamat }
            OPTIONAL { ?id rs:kecamatan ?kecamatan }
            OPTIONAL { ?id rs:kelurahan ?kelurahan }
            OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
            OPTIONAL { ?id geo:lat ?lat }
            OPTIONAL { ?id geo:long ?long }
            OPTIONAL { ?id rs:kabKota ?kota . OPTIONAL { ?kota rdfs:label ?lk }
                BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota) }
            OPTIONAL { ?id rs:kepemilikan ?pm . OPTIONAL { ?pm rdfs:label ?lp }
                BIND(COALESCE(?lp, REPLACE(STR(?pm), "^.*/", "")) AS ?kepemilikan) }
            OPTIONAL { ?id rs:jenisRS ?jn . OPTIONAL { ?jn rdfs:label ?lj }
                BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }
            OPTIONAL { ?id rs:tipeRS ?tp . OPTIONAL { ?tp rdfs:label ?lt }
                BIND(COALESCE(?lt, REPLACE(STR(?tp), "^.*/", "")) AS ?tipeRS) }';
    }

    private function queryDaftar(array $k, string $limit): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota
                ?kepemilikan ?jenisRS ?tipeRS ?menerimaBPJS ?lat ?long ' . $k['extra'] . '
            WHERE {' . $this->polaDasar() . '
                ' . implode("\n", $k['binds']) . '
                ' . implode("\n", array_map(fn ($f) => "FILTER($f)", $k['filters'])) . '
            } ' . $k['order'] . ' ' . $limit;
    }

    private function queryHitung(array $k): string
    {
        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total) WHERE {' . $this->polaDasar() . '
                ' . implode("\n", $k['binds']) . '
                ' . implode("\n", array_map(fn ($f) => "FILTER($f)", $k['filters'])) . '
            }';
    }

    private function queryDetail(string $iri): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?telepon ?email ?website ?kecamatan ?kelurahan
                ?kabKota ?kepemilikan ?jenisRS ?tipeRS ?mapsUrl ?lat ?long
                ?menerimaBPJS ?kodeSarana ?layanan ?asuransi WHERE {
                VALUES ?id { ' . $iri . ' }' . $this->polaDasar() . '
                OPTIONAL { ?id schema:telephone ?telepon }
                OPTIONAL { ?id schema:email ?email }
                OPTIONAL { ?id rs:website ?website }
                OPTIONAL { ?id rs:kodeSarana ?kodeSarana }
                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
                ' . $this->multi(self::P_LAYANAN, 'layanan')
                . $this->multi(self::P_ASURANSI, 'asuransi') . '
            }';
    }

    private function multi(string $predikat, string $var): string
    {
        return " OPTIONAL { SELECT ?id (GROUP_CONCAT(DISTINCT ?lbl_$var; separator=\"|\") AS ?$var)
            WHERE { ?id $predikat ?v_$var . OPTIONAL { ?v_$var rdfs:label ?l_$var }
                BIND(COALESCE(STR(?l_$var), REPLACE(STR(?v_$var), \"^.*[/#]\", \"\")) AS ?lbl_$var) }
            GROUP BY ?id } ";
    }

    private function normKeyword(string $t): string
    {
        $t = mb_strtolower($t);
        $t = preg_replace('/[^a-z0-9\s]/', ' ', $t);
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = preg_replace('/\b(jl|jln)\b/', 'jalan', $t);
        return preg_replace('/([a-z])\1+/', '$1', $t);
    }

    private function normSparql(string $ekspresi): string
    {
        return 'REPLACE(REPLACE(REPLACE(REPLACE(LCASE(' . $ekspresi . '), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1")';
    }

    private function parseQuery(string $q): array
    {
        $q = mb_strtolower($q);
        foreach (self::PRA_FRASA as $dari=>$ke) $q = str_replace($dari, $ke, $q);
        $q = $this->normKeyword($q);
        $stop = array_map(fn ($s) => $this->normKeyword($s), self::STOPWORD);
        $kata = array_diff(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY), $stop);
        return array_map(function ($k) {
            $varian = array_merge([$k], self::SINONIM[$k] ?? []);
            return array_values(array_unique(array_map(fn ($v) => $this->normKeyword($v), $varian)));
        }, array_values($kata));
    }

    private function teks(array $vars): string
    {
        return 'LCASE(CONCAT(' . implode(', " ", ', array_map(fn ($v) => "COALESCE(STR($v), \"\")", $vars)) . '))';
    }

    private function adaLabel(string $predikat, string $kondisi): string
    {
        return "EXISTS { ?id $predikat ?r . OPTIONAL { ?r rdfs:label ?label } "
            . "BIND(COALESCE(STR(?label), REPLACE(STR(?r), \"^.*[/#]\", \"\")) AS ?lb) FILTER($kondisi) }";
    }

    private function norm(string $v): string
    {
        return "LCASE(REPLACE(STR($v), \"\\\\s+\", \" \"))";
    }

    private function lit(string $s): string
    {
        return '"' . strtr($s, ['\\'=>'\\\\', '"'=>'\\"', "\n"=>'\\n', "\r"=>'\\r', "\t"=>'\\t']) . '"';
    }

    private function rapikan(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', $t));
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
            ->post($endpoint, ['query'=>$query])->throw()->json('results.bindings', []);
        $menit = (int) config('services.jena.cache_menit', 10);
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
                'id'=>basename(parse_url($uri, PHP_URL_PATH) ?: $uri), 'uri'=>$uri,
                'kodeSarana'=>$v('kodeSarana'), 'nama'=>$v('nama') ?? '', 'alamat'=>$v('alamat'),
                'telepon'=>$v('telepon'), 'email'=>$v('email'), 'website'=>$v('website'),
                'lokasi'=>$v('kabKota'), 'kecamatan'=>$v('kecamatan'), 'kelurahan'=>$v('kelurahan'),
                'kepemilikan'=>$v('kepemilikan'), 'jenisRS'=>$v('jenisRS'), 'tipeRS'=>$v('tipeRS'),
                'mapsUrl'=>$v('mapsUrl'),
                'lat'=>$v('lat') !== null ? (float) $v('lat') : null,
                'lon'=>$v('long') !== null ? (float) $v('long') : null,
                'skor'=>null,
                'menerimaBPJS'=>$bpjs === null ? null : in_array(strtolower($bpjs), ['true','1','ya','yes'], true),
                'layanan'=>$list('layanan'), 'asuransi'=>$list('asuransi'),
                'foto'=>null, 'deskripsi'=>null,
            ];
        })->unique('id')->values()->all();
    }
}
