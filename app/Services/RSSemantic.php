<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pencarian rumah sakit di SPARQL (Apache Jena Fuseki).
 *
 * Setiap query ditulis UTUH di method-nya sendiri (tidak ada polaDasar / body bersama).
 * Satu-satunya potongan SPARQL yang dipakai bersama hanya prefixes().
 *
 *   1. queryIndex / queryIndexHitung          -> halaman index tanpa kata kunci
 *   2. queryPencarian / queryPencarianHitung  -> halaman index dengan kata kunci (REGEX)
 *   3. queryDetail                            -> halaman show
 *   4. queryPeta                              -> peta (semua RS yang punya koordinat)
 *   5. queryOpsiLokasi / queryOpsiJenis / queryOpsiLayanan / queryOpsiAsuransi -> dropdown
 *
 * PERHATIAN: pasangan data/COUNT (1a-1b dan 2a-2b) HARUS selalu sama OPTIONAL dan FILTER-nya.
 */
class RSSemantic
{
    private const STOPWORD = ['rumah','sakit','rs','di','yang','dan','dengan','untuk','kota','kab','kabupaten','kec','kecamatan','cari'];
    private const PRA_FRASA = [
        'bpjs ketenagakerjaan' => 'bpjsketenagakerjaan',
        'bpjs tenaga kerja' => 'bpjsketenagakerjaan',
        'bpjs tk' => 'bpjsketenagakerjaan',
        'cuci darah' => 'hemodialisa',
        'unit gawat darurat' => 'gawat darurat',
        'rsud' => 'umum daerah',
        'rsia' => 'ibu dan anak', 'rsib' => 'ibu anak', 'rsia &amp; anak' => 'ibu anak',
    ];
    // Kunci 'bpjsketenagakerjan' (satu 'a') SENGAJA: normKeyword() memadatkan huruf berulang.
    private const SINONIM = [
        'igd'=>['gawat darurat'], 'ugd'=>['gawat darurat'],
        'kandungan'=>['obstetri','ginekologi'], 'bersalin'=>['obstetri','kia'],
        'kanker'=>['onkologi','radioterapi'], 'tht'=>['telinga hidung tenggorok'],
        'icu'=>['intensif'], 'psikiatri'=>['jiwa'], 'hemodialisa'=>['dialisis'],
        'bpjsketenagakerjan'=>['bpjs ketenagakerjaan', 'ketenagakerjaan', 'tenaga kerja'],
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

        // Fallback typo pada NAMA RS, hanya jika kata kunci tidak menemukan hasil.
        if ($total === 0 && $pakaiRegex) {
            $fuzzy = $this->cariFuzzy($kata, $filter, $halaman, $perHalaman);
            if ($fuzzy !== null) {
                return $fuzzy;
            }
        }

        $terakhir = max(1, (int) ceil($total / $perHalaman));
        $halaman = min(max(1, $halaman), $terakhir);
        $dekat = $this->koordinatDekat($filter);

        // Urut terdekat: ambil SEMUA hasil dulu (tanpa LIMIT), urutkan di PHP, baru dipotong.
        $limit = $dekat ? '' : 'LIMIT ' . $perHalaman . ' OFFSET ' . (($halaman - 1) * $perHalaman);

        $this->queryCari = $pakaiRegex
            ? $this->queryPencarian($kata, $filter, $limit)
            : $this->queryIndex($filter, $limit);

        $data = $total > 0 ? $this->petakan($this->jalankan($this->queryCari)) : [];

        if ($pakaiRegex && $data) {
            foreach ($data as &$rs) {
                $rs['_relevansi'] = $this->skorRelevansiNama($kata, (string) ($rs['nama'] ?? ''));
                if ($dekat) {
                    $rs['jarak_km'] = $this->jarakKm($dekat[0], $dekat[1], $rs['lat'], $rs['lon']);
                }
            }
            unset($rs);

            usort($data, function ($a, $b) use ($dekat) {
                // Kalau pakai "Terdekat", tetap prioritaskan jarak; kalau tidak, prioritaskan relevansi nama dulu
                if ($dekat) {
                    $cmpJarak = ($a['jarak_km'] ?? INF) <=> ($b['jarak_km'] ?? INF);
                    if ($cmpJarak !== 0) return $cmpJarak;
                }
                return ($b['_relevansi'] ?? 0) <=> ($a['_relevansi'] ?? 0)
                    ?: strcmp($a['nama'], $b['nama']);
            });

            if ($dekat) {
                $data = array_slice($data, ($halaman - 1) * $perHalaman, $perHalaman);
            }

            foreach ($data as &$rs) {
                unset($rs['_relevansi']);
            }
            unset($rs);
        } elseif ($dekat && $data) {
            foreach ($data as &$rs) {
                $rs['jarak_km'] = $this->jarakKm($dekat[0], $dekat[1], $rs['lat'], $rs['lon']);
            }
            unset($rs);
            usort($data, fn ($a, $b) => ($a['jarak_km'] ?? INF) <=> ($b['jarak_km'] ?? INF)
                ?: strcmp($a['nama'], $b['nama']));
            $data = array_slice($data, ($halaman - 1) * $perHalaman, $perHalaman);
        }

        return ['data' => $data, 'total' => $total, 'halaman' => $halaman,
                'perHalaman' => $perHalaman, 'halamanTerakhir' => $terakhir];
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
            'lokasi'      => $this->opsiLokasi(),
            'jenis'       => $this->opsiJenis(),
            'tipe'        => [],
            'kepemilikan' => [],
            'layanan'     => $this->ambilOpsi($this->queryOpsiLayanan()),
            'asuransi'    => $this->ambilOpsi($this->queryOpsiAsuransi()),
        ];
    }

    /** Koordinat pengguna [lat, lon] jika valid, selain itu null. */
    private function koordinatDekat(array $filter): ?array
    {
        $d = $filter['dekat'] ?? null;
        if (is_array($d) && count($d) === 2 && is_numeric($d[0]) && is_numeric($d[1])
            && abs((float) $d[0]) <= 90 && abs((float) $d[1]) <= 180) {
            return [(float) $d[0], (float) $d[1]];
        }
        return null;
    }

    /** Fuzzy untuk typo pada NAMA RS. Kandidat diambil dari queryIndex (filter dropdown tetap berlaku). */
    private function cariFuzzy(array $kata, array $filter, int $halaman, int $perHalaman): ?array
    {
        $tokens = array_values(array_filter(array_map(fn (array $v) => $v[0] ?? '', $kata),
            fn (string $t) => $t !== ''));
        if (!$tokens) return null;

        $this->queryCari = $this->queryIndex($filter, '');
        $semua = $this->petakan($this->jalankan($this->queryCari));
        $cocok = [];
        foreach ($semua as $rs) {
            $skor = $this->skorFuzzyNama($tokens, (string) ($rs['nama'] ?? ''));
            if ($skor !== null) {
                $rs['skor'] = $skor;
                $cocok[] = $rs;
            }
        }
        if (!$cocok) return null;

        $dekat = $this->koordinatDekat($filter);
        if ($dekat) {
            foreach ($cocok as &$rs) {
                $rs['jarak_km'] = $this->jarakKm($dekat[0], $dekat[1], $rs['lat'], $rs['lon']);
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
        $this->queryHitung = $this->queryIndexHitung($filter);
        return [
            'data' => array_slice($cocok, ($halaman - 1) * $perHalaman, $perHalaman),
            'total' => $total, 'halaman' => $halaman,
            'perHalaman' => $perHalaman, 'halamanTerakhir' => $terakhir,
        ];
    }

    // =====================================================================
    // QUERY 1a — INDEX, DATA (tanpa kata kunci)
    // Hanya mengambil yang dipakai card: nama, alamat, kota, BPJS, koordinat (urut terdekat).
    // =====================================================================

    private function queryIndex(array $filter, string $limit): string
    {
        // FILTER dropdown (hanya muncul jika diisi)
        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['layanan'])) {
            $f .= 'FILTER(EXISTS { ?id rs:menyediakanLayanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['layanan'])) . ')) })' . "\n";
        }
        if (!empty($filter['asuransi'])) {
            $f .= 'FILTER(EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['asuransi'])) . ')) })' . "\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")) })' . "\n";
        }
        // Spesialis + hari harus cocok pada dokter yang SAMA (predikat diatur di config/services.php).
        $spesialis = trim((string) ($filter['spesialis'] ?? ''));
        $hari = trim((string) ($filter['hari'] ?? ''));
        if ($spesialis !== '' || $hari !== '') {
            $pDokter = $this->iriConfig('sumutcare.rdf.dokter');
            $pSpesialis = $this->iriConfig('sumutcare.rdf.spesialis');
            $pJadwal = $this->iriConfig('sumutcare.rdf.jadwal');
            $pHari = $this->iriConfig('sumutcare.rdf.hari');
            if ($pDokter && (!$spesialis || $pSpesialis) && (!$hari || ($pJadwal && $pHari))) {
                $ada = '?id <' . $pDokter . '> ?dokter . ';
                if ($spesialis !== '') {
                    $ada .= '?dokter <' . $pSpesialis . '> ?sp . OPTIONAL { ?sp rdfs:label ?spLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?spLabel, ?sp))), ' . $this->lit(mb_strtolower($spesialis)) . ')) ';
                }
                if ($hari !== '') {
                    $ada .= '?dokter <' . $pJadwal . '> ?jadwal . ?jadwal <' . $pHari . '> ?hariPraktik . '
                          . 'OPTIONAL { ?hariPraktik rdfs:label ?hariLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?hariLabel, ?hariPraktik))), ' . $this->lit(mb_strtolower($hari)) . ')) ';
                }
                $f .= 'FILTER(EXISTS { ' . $ada . '})' . "\n";
            } else {
                $f .= "FILTER(false)\n"; // jangan tampilkan RS yang tidak terbukti memenuhi syarat
            }
        }


        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kabKota ?menerimaBPJS ?lat ?long
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id geo:lat ?lat }
                OPTIONAL { ?id geo:long ?long }
                OPTIONAL { ?id rs:kabKota ?kota .
                           OPTIONAL { ?kota rdfs:label ?lk }
                           BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota) }
                OPTIONAL { ?id rs:jenisRS ?jn .
                           OPTIONAL { ?jn rdfs:label ?lj }
                           BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }

                ' . $f . '
            }
            ORDER BY ?nama ?id ' . $limit;
    }

    // =====================================================================
    // QUERY 1b — INDEX, COUNT (HARUS sama OPTIONAL & FILTER-nya dengan 1a)
    // =====================================================================

    private function queryIndexHitung(array $filter): string
    {
        // FILTER dropdown (hanya muncul jika diisi)
        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['layanan'])) {
            $f .= 'FILTER(EXISTS { ?id rs:menyediakanLayanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['layanan'])) . ')) })' . "\n";
        }
        if (!empty($filter['asuransi'])) {
            $f .= 'FILTER(EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['asuransi'])) . ')) })' . "\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")) })' . "\n";
        }
        // Spesialis + hari harus cocok pada dokter yang SAMA (predikat diatur di config/services.php).
        $spesialis = trim((string) ($filter['spesialis'] ?? ''));
        $hari = trim((string) ($filter['hari'] ?? ''));
        if ($spesialis !== '' || $hari !== '') {
            $pDokter = $this->iriConfig('sumutcare.rdf.dokter');
            $pSpesialis = $this->iriConfig('sumutcare.rdf.spesialis');
            $pJadwal = $this->iriConfig('sumutcare.rdf.jadwal');
            $pHari = $this->iriConfig('sumutcare.rdf.hari');
            if ($pDokter && (!$spesialis || $pSpesialis) && (!$hari || ($pJadwal && $pHari))) {
                $ada = '?id <' . $pDokter . '> ?dokter . ';
                if ($spesialis !== '') {
                    $ada .= '?dokter <' . $pSpesialis . '> ?sp . OPTIONAL { ?sp rdfs:label ?spLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?spLabel, ?sp))), ' . $this->lit(mb_strtolower($spesialis)) . ')) ';
                }
                if ($hari !== '') {
                    $ada .= '?dokter <' . $pJadwal . '> ?jadwal . ?jadwal <' . $pHari . '> ?hariPraktik . '
                          . 'OPTIONAL { ?hariPraktik rdfs:label ?hariLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?hariLabel, ?hariPraktik))), ' . $this->lit(mb_strtolower($hari)) . ')) ';
                }
                $f .= 'FILTER(EXISTS { ' . $ada . '})' . "\n";
            } else {
                $f .= "FILTER(false)\n"; // jangan tampilkan RS yang tidak terbukti memenuhi syarat
            }
        }


        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                OPTIONAL { ?id rs:kabKota ?kota .
                           OPTIONAL { ?kota rdfs:label ?lk }
                           BIND(COALESCE(?lk, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota) }
                OPTIONAL { ?id rs:jenisRS ?jn .
                           OPTIONAL { ?jn rdfs:label ?lj }
                           BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }

                ' . $f . '
            }';
    }

    // =====================================================================
    // QUERY 2a — PENCARIAN, DATA (dengan kata kunci, REGEX)
    // =====================================================================

    private function queryPencarian(array $kata, array $filter, string $limit): string
    {
        // FILTER REGEX: OR antar bidang & sinonim, AND antar kata
        $normLb = 'REPLACE(REPLACE(REPLACE(REPLACE(LCASE(STR(?lb)), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1")';
        $regex = [];
        foreach ($kata as $varian) {
            $atau = [];
            foreach ($varian as $v) {
                $p = $this->lit($v);
                $atau[] = "REGEX(?alamat_norm, $p, \"i\")";
                $atau[] = "REGEX(?lokasi_norm, $p, \"i\")";
                $atau[] = "REGEX(?nama_norm, $p, \"i\")";
                $atau[] = "REGEX(?profil_norm, $p, \"i\")";

                // ejaan tanpa spasi juga ketemu (bpjsketenagakerjaan => "BPJS Ketenagakerjaan")
                $kompak = preg_replace('/[^a-z0-9]/', '', $v);
                if ($kompak !== '') {
                    $k = $this->lit($kompak);
                    $atau[] = 'REGEX(REPLACE(?nama_norm, " ", ""), ' . $k . ', "i")';
                    $atau[] = 'REGEX(REPLACE(?profil_norm, " ", ""), ' . $k . ', "i")';
                    $atau[] = 'EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                                BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                                FILTER(REGEX(REPLACE(LCASE(STR(?lb)), "[^a-z0-9]", ""), ' . $k . ', "i")) }';
                }
                $atau[] = 'EXISTS { ?id rs:menyediakanLayanan ?r . OPTIONAL { ?r rdfs:label ?label }
                            BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                            FILTER(REGEX(' . $normLb . ', ' . $p . ', "i")) }';
                $atau[] = 'EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                            BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                            FILTER(REGEX(' . $normLb . ', ' . $p . ', "i")) }';
            }
            $regex[] = '(' . implode(' || ', $atau) . ')';
        }

        // FILTER dropdown (hanya muncul jika diisi)
        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['layanan'])) {
            $f .= 'FILTER(EXISTS { ?id rs:menyediakanLayanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['layanan'])) . ')) })' . "\n";
        }
        if (!empty($filter['asuransi'])) {
            $f .= 'FILTER(EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['asuransi'])) . ')) })' . "\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")) })' . "\n";
        }
        // Spesialis + hari harus cocok pada dokter yang SAMA (predikat diatur di config/services.php).
        $spesialis = trim((string) ($filter['spesialis'] ?? ''));
        $hari = trim((string) ($filter['hari'] ?? ''));
        if ($spesialis !== '' || $hari !== '') {
            $pDokter = $this->iriConfig('sumutcare.rdf.dokter');
            $pSpesialis = $this->iriConfig('sumutcare.rdf.spesialis');
            $pJadwal = $this->iriConfig('sumutcare.rdf.jadwal');
            $pHari = $this->iriConfig('sumutcare.rdf.hari');
            if ($pDokter && (!$spesialis || $pSpesialis) && (!$hari || ($pJadwal && $pHari))) {
                $ada = '?id <' . $pDokter . '> ?dokter . ';
                if ($spesialis !== '') {
                    $ada .= '?dokter <' . $pSpesialis . '> ?sp . OPTIONAL { ?sp rdfs:label ?spLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?spLabel, ?sp))), ' . $this->lit(mb_strtolower($spesialis)) . ')) ';
                }
                if ($hari !== '') {
                    $ada .= '?dokter <' . $pJadwal . '> ?jadwal . ?jadwal <' . $pHari . '> ?hariPraktik . '
                          . 'OPTIONAL { ?hariPraktik rdfs:label ?hariLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?hariLabel, ?hariPraktik))), ' . $this->lit(mb_strtolower($hari)) . ')) ';
                }
                $f .= 'FILTER(EXISTS { ' . $ada . '})' . "\n";
            } else {
                $f .= "FILTER(false)\n"; // jangan tampilkan RS yang tidak terbukti memenuhi syarat
            }
        }


        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kabKota ?menerimaBPJS ?lat ?long
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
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

                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?nama), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?nama_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?alamat), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?alamat_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?kabKota), ""), " ", COALESCE(STR(?kecamatan), ""), " ", COALESCE(STR(?kelurahan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?lokasi_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?jenisRS), ""), " ", COALESCE(STR(?tipeRS), ""), " ", COALESCE(STR(?kepemilikan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?profil_norm)

                FILTER(' . implode(' && ', $regex) . ')
                ' . $f . '
            }
            ORDER BY ?nama ?id ' . $limit;
    }

    // =====================================================================
    // QUERY 2b — PENCARIAN, COUNT (HARUS sama OPTIONAL, BIND & FILTER-nya dengan 2a)
    // =====================================================================

    private function queryPencarianHitung(array $kata, array $filter): string
    {
        // FILTER REGEX: OR antar bidang & sinonim, AND antar kata
        $normLb = 'REPLACE(REPLACE(REPLACE(REPLACE(LCASE(STR(?lb)), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1")';
        $regex = [];
        foreach ($kata as $varian) {
            $atau = [];
            foreach ($varian as $v) {
                $p = $this->lit($v);
                $atau[] = "REGEX(?alamat_norm, $p, \"i\")";
                $atau[] = "REGEX(?lokasi_norm, $p, \"i\")";
                $atau[] = "REGEX(?nama_norm, $p, \"i\")";
                $atau[] = "REGEX(?profil_norm, $p, \"i\")";

                // ejaan tanpa spasi juga ketemu (bpjsketenagakerjaan => "BPJS Ketenagakerjaan")
                $kompak = preg_replace('/[^a-z0-9]/', '', $v);
                if ($kompak !== '') {
                    $k = $this->lit($kompak);
                    $atau[] = 'REGEX(REPLACE(?nama_norm, " ", ""), ' . $k . ', "i")';
                    $atau[] = 'REGEX(REPLACE(?profil_norm, " ", ""), ' . $k . ', "i")';
                    $atau[] = 'EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                                BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                                FILTER(REGEX(REPLACE(LCASE(STR(?lb)), "[^a-z0-9]", ""), ' . $k . ', "i")) }';
                }
                $atau[] = 'EXISTS { ?id rs:menyediakanLayanan ?r . OPTIONAL { ?r rdfs:label ?label }
                            BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                            FILTER(REGEX(' . $normLb . ', ' . $p . ', "i")) }';
                $atau[] = 'EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                            BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                            FILTER(REGEX(' . $normLb . ', ' . $p . ', "i")) }';
            }
            $regex[] = '(' . implode(' || ', $atau) . ')';
        }

        // FILTER dropdown (hanya muncul jika diisi)
        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['layanan'])) {
            $f .= 'FILTER(EXISTS { ?id rs:menyediakanLayanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['layanan'])) . ')) })' . "\n";
        }
        if (!empty($filter['asuransi'])) {
            $f .= 'FILTER(EXISTS { ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), ' . $this->lit(mb_strtolower($filter['asuransi'])) . ')) })' . "\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . OPTIONAL { ?r rdfs:label ?label }
                        BIND(COALESCE(STR(?label), REPLACE(STR(?r), "^.*[/#]", "")) AS ?lb)
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan")) })' . "\n";
        }
        // Spesialis + hari harus cocok pada dokter yang SAMA (predikat diatur di config/services.php).
        $spesialis = trim((string) ($filter['spesialis'] ?? ''));
        $hari = trim((string) ($filter['hari'] ?? ''));
        if ($spesialis !== '' || $hari !== '') {
            $pDokter = $this->iriConfig('sumutcare.rdf.dokter');
            $pSpesialis = $this->iriConfig('sumutcare.rdf.spesialis');
            $pJadwal = $this->iriConfig('sumutcare.rdf.jadwal');
            $pHari = $this->iriConfig('sumutcare.rdf.hari');
            if ($pDokter && (!$spesialis || $pSpesialis) && (!$hari || ($pJadwal && $pHari))) {
                $ada = '?id <' . $pDokter . '> ?dokter . ';
                if ($spesialis !== '') {
                    $ada .= '?dokter <' . $pSpesialis . '> ?sp . OPTIONAL { ?sp rdfs:label ?spLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?spLabel, ?sp))), ' . $this->lit(mb_strtolower($spesialis)) . ')) ';
                }
                if ($hari !== '') {
                    $ada .= '?dokter <' . $pJadwal . '> ?jadwal . ?jadwal <' . $pHari . '> ?hariPraktik . '
                          . 'OPTIONAL { ?hariPraktik rdfs:label ?hariLabel } '
                          . 'FILTER(CONTAINS(LCASE(STR(COALESCE(?hariLabel, ?hariPraktik))), ' . $this->lit(mb_strtolower($hari)) . ')) ';
                }
                $f .= 'FILTER(EXISTS { ' . $ada . '})' . "\n";
            } else {
                $f .= "FILTER(false)\n"; // jangan tampilkan RS yang tidak terbukti memenuhi syarat
            }
        }


        return $this->prefixes() . '
            SELECT (COUNT(DISTINCT ?id) AS ?total)
            WHERE {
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

                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?nama), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?nama_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?alamat), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?alamat_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?kabKota), ""), " ", COALESCE(STR(?kecamatan), ""), " ", COALESCE(STR(?kelurahan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?lokasi_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?jenisRS), ""), " ", COALESCE(STR(?tipeRS), ""), " ", COALESCE(STR(?kepemilikan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1+", "$1") AS ?profil_norm)

                FILTER(' . implode(' && ', $regex) . ')
                ' . $f . '
            }';
    }

    // =====================================================================
    // QUERY 3 — SHOW (detail satu RS)
    // =====================================================================

    private function queryDetail(string $iri): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?telepon ?email ?website ?kecamatan ?kelurahan
                            ?kabKota ?kepemilikan ?jenisRS ?tipeRS ?mapsUrl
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
                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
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

    // =====================================================================
    // QUERY 4 — PETA (semua RS yang punya koordinat)
    // =====================================================================

    private function queryPeta(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?lat ?long ?mapsUrl
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama ;
                    geo:lat ?lat ;
                    geo:long ?long .
                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
            }
            ORDER BY ?nama';
    }

    // =====================================================================
    // QUERY 5 — DROPDOWN (masing-masing query sendiri)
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
    // FUZZY NAMA (PHP, bukan SPARQL)
    // =====================================================================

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

    // =====================================================================
    // UTILITAS
    // =====================================================================

    private function prefixes(): string
    {
        $ns = config('services.jena.ontology_ns', 'https://XtraHealth.id/rs-sumut/ontology#');
        return "PREFIX rs: <$ns>\nPREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>\n"
            . "PREFIX schema: <https://schema.org/>\nPREFIX geo: <http://www.w3.org/2003/01/geo/wgs84_pos#>\n";
    }

    private function iriConfig(string $key): ?string
    {
        $iri = trim((string) config($key, ''));
        return preg_match('~^https?://[^<>"\s]+$~', $iri) ? $iri : null;
    }

    private function normKeyword(string $t): string
    {
        $t = mb_strtolower($t);
        $t = preg_replace('/[^a-z0-9\s]/', ' ', $t);
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = preg_replace('/\b(jl|jln)\b/', 'jalan', $t);
        return preg_replace('/([a-z])\1+/', '$1', $t);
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

    private function skorRelevansiNama(array $kata, string $nama): int
    {
        if (!$kata) return 0;

        $namaNorm = $this->normKeyword($nama);
        $namaKompak = str_replace(' ', '', $namaNorm);

        // Frasa utuh (mis. "metta medika" / "metamedika") cocok di nama RS -> tertinggi
        $frasa = implode(' ', array_map(fn (array $v) => $v[0] ?? '', $kata));
        $frasa = trim($frasa);
        if ($frasa !== '' && (str_contains($namaNorm, $frasa) || str_contains($namaKompak, str_replace(' ', '', $frasa)))) {
            return 300;
        }

        // Hitung berapa token pencarian yang muncul di nama RS
        $cocokNama = 0;
        foreach ($kata as $varian) {
            $ketemu = false;
            foreach ($varian as $v) {
                if ($v === '') continue;
                $kompak = preg_replace('/[^a-z0-9]/', '', $v);
                if (str_contains($namaNorm, $v) || ($kompak !== '' && str_contains($namaKompak, $kompak))) {
                    $ketemu = true;
                    break;
                }
            }
            if ($ketemu) $cocokNama++;
        }

        if ($cocokNama === count($kata)) return 200; // semua kata ada di nama RS
        if ($cocokNama > 0) return 100 + $cocokNama; // sebagian kata ada di nama RS
        return 0; // hanya cocok di alamat/lokasi/layanan/asuransi/profil
    }
}