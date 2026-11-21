<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pencarian rumah sakit di SPARQL (Apache Jena Fuseki).
 *
 * Setiap query ditulis utuh di method-nya sendiri (tidak ada template/body bersama),
 * satu-satunya yang dipakai bersama hanya prefixes().
 *
 *   1. queryIndex / queryIndexHitung            -> halaman index (tanpa kata kunci)
 *   2. queryPencarian / queryPencarianHitung    -> halaman index (dengan kata kunci, REGEX)
 *   3. queryDetail                              -> halaman show
 *   4. queryOpsiLokasi                          -> dropdown lokasi
 *   5. queryOpsiJenis                           -> dropdown jenis RS
 */
class RSSemantic
{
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
        'bpjsketenagakerjaan' => ['bpjs ketenagakerjaan', 'ketenagakerjaan', 'tenaga kerja'],
    ];

    public ?string $queryCari   = null;
    public ?string $queryHitung = null;

    // =====================================================================
    // API PUBLIK
    // =====================================================================

    public function cariHalaman(array $filter = [], int $halaman = 1, int $perHalaman = 12): array
    {
        $perHalaman = max(1, $perHalaman);

        $kata = [];
        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            foreach ($this->parseQuery($q) as $varian) {
                $isBpjsTk = count(array_filter(
                    $varian,
                    fn ($k) => str_contains($k, 'ketenagakerjaan') || str_contains($k, 'tenaga kerja') 
                )) > 0;

                if ($varian[0] === 'bpjs' && !$isBpjsTk) {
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

    public function temukan(string $id): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }
        $ns = rtrim(config('services.jena.data_ns', 'https://XtraHealth.id/rs-sumut/data/'), '/');

        $hasil = $this->petakan($this->jalankan($this->queryDetail("<$ns/$id>")));
        return $hasil[0] ?? null;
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
        return ['lokasi' => $this->opsiLokasi(), 'jenis' => $this->opsiJenis()];
    }

    // =====================================================================
    // QUERY 1a — INDEX, DATA (tanpa kata kunci)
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
        if (!empty($filter['tipe'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?tipeRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['tipe']))) . ")\n";
        }
        if (!empty($filter['kepemilikan'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kepemilikan), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['kepemilikan']))) . ")\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . ?r rdfs:label ?lb .
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan"))
                   })' . "\n";
        }

        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota
                            ?kepemilikan ?jenisRS ?tipeRS ?menerimaBPJS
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

                ' . $f . '
            }
            ORDER BY ?nama ?id ' . $limit;
    }

    // =====================================================================
    // QUERY 1b — INDEX, COUNT (tanpa kata kunci)
    // =====================================================================

    private function queryIndexHitung(array $filter): string
    {
        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['tipe'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?tipeRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['tipe']))) . ")\n";
        }
        if (!empty($filter['kepemilikan'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kepemilikan), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['kepemilikan']))) . ")\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . ?r rdfs:label ?lb .
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan"))
                   })' . "\n";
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
                OPTIONAL { ?id rs:kepemilikan ?pm .
                           OPTIONAL { ?pm rdfs:label ?lp }
                           BIND(COALESCE(?lp, REPLACE(STR(?pm), "^.*/", "")) AS ?kepemilikan) }
                OPTIONAL { ?id rs:jenisRS ?jn .
                           OPTIONAL { ?jn rdfs:label ?lj }
                           BIND(COALESCE(?lj, REPLACE(STR(?jn), "^.*/", "")) AS ?jenisRS) }
                OPTIONAL { ?id rs:tipeRS ?tp .
                           OPTIONAL { ?tp rdfs:label ?lt }
                           BIND(COALESCE(?lt, REPLACE(STR(?tp), "^.*/", "")) AS ?tipeRS) }

                ' . $f . '
            }';
    }

    // =====================================================================
    // QUERY 2a — PENCARIAN, DATA (dengan kata kunci, REGEX)
    // =====================================================================

    private function queryPencarian(array $kata, array $filter, string $limit): string
    {
        // FILTER REGEX: OR antar bidang & sinonim, AND antar kata
        $regex = [];
        foreach ($kata as $varian) {
            $atau = [];
            foreach ($varian as $v) {
                $p = $this->lit($v);
                $atau[] = "REGEX(?alamat_norm, $p, \"i\")";
                $atau[] = "REGEX(?lokasi_norm, $p, \"i\")";
                $atau[] = "REGEX(?nama_norm, $p, \"i\")";
                $atau[] = "REGEX(?profil_norm, $p, \"i\")";
                $atau[] = "REGEX(REPLACE(?nama_norm, \" \", \"\"), $p, \"i\")";
                $atau[] = "REGEX(REPLACE(?profil_norm, \" \", \"\"), $p, \"i\")";
                $atau[] = 'EXISTS { ?id rs:menyediakanLayanan ?r . ?r rdfs:label ?lb .
                            FILTER(REGEX(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(STR(?lb)), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1"), ' . $p . ', "i")) }';
                $atau[] = 'EXISTS { ?id rs:asuransiRekanan ?r . ?r rdfs:label ?lb .
                FILTER(
                    REGEX(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(STR(?lb)), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1"), ' . $p . ', "i") ||
                    REGEX(REPLACE(LCASE(STR(?lb)), "[^a-z0-9]", ""), ' . $p . ', "i")
                ) }';
            }
            $regex[] = '(' . implode(' || ', $atau) . ')';
        }

        // FILTER dropdown
        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['tipe'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?tipeRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['tipe']))) . ")\n";
        }
        if (!empty($filter['kepemilikan'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kepemilikan), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['kepemilikan']))) . ")\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . ?r rdfs:label ?lb .
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan"))
                   })' . "\n";
        }

        return $this->prefixes() . '
            SELECT DISTINCT ?id ?nama ?alamat ?kecamatan ?kelurahan ?kabKota
                            ?kepemilikan ?jenisRS ?tipeRS ?menerimaBPJS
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

                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?nama), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?nama_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?alamat), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?alamat_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?kabKota), ""), " ", COALESCE(STR(?kecamatan), ""), " ", COALESCE(STR(?kelurahan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?lokasi_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?jenisRS), ""), " ", COALESCE(STR(?tipeRS), ""), " ", COALESCE(STR(?kepemilikan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?profil_norm)

                FILTER(' . implode(' && ', $regex) . ')
                ' . $f . '
            }
            ORDER BY ?nama ?id ' . $limit;
    }

    // =====================================================================
    // QUERY 2b — PENCARIAN, COUNT (dengan kata kunci, REGEX)
    // =====================================================================

    private function queryPencarianHitung(array $kata, array $filter): string
    {
        $regex = [];
        foreach ($kata as $varian) {
            $atau = [];
            foreach ($varian as $v) {
                $p = $this->lit($v);
                $atau[] = "REGEX(?alamat_norm, $p, \"i\")";
                $atau[] = "REGEX(?lokasi_norm, $p, \"i\")";
                $atau[] = "REGEX(?nama_norm, $p, \"i\")";
                $atau[] = "REGEX(?profil_norm, $p, \"i\")";
                $atau[] = "REGEX(REPLACE(?nama_norm, \" \", \"\"), $p, \"i\")";
                $atau[] = "REGEX(REPLACE(?profil_norm, \" \", \"\"), $p, \"i\")";
                $atau[] = 'EXISTS { ?id rs:menyediakanLayanan ?r . ?r rdfs:label ?lb .
                            FILTER(REGEX(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(STR(?lb)), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1"), ' . $p . ', "i")) }';
                $atau[] = 'EXISTS { ?id rs:asuransiRekanan ?r . ?r rdfs:label ?lb .
                FILTER(
                    REGEX(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(STR(?lb)), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1"), ' . $p . ', "i") ||
                    REGEX(REPLACE(LCASE(STR(?lb)), "[^a-z0-9]", ""), ' . $p . ', "i")
                ) }';
            }
            $regex[] = '(' . implode(' || ', $atau) . ')';
        }

        $f = '';
        if (!empty($filter['lokasi'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kabKota), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['lokasi']))) . ")\n";
        }
        if (!empty($filter['jenis'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?jenisRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['jenis']))) . ")\n";
        }
        if (!empty($filter['tipe'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?tipeRS), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['tipe']))) . ")\n";
        }
        if (!empty($filter['kepemilikan'])) {
            $f .= 'FILTER(LCASE(REPLACE(STR(?kepemilikan), "\\\\s+", " ")) = '
                . $this->lit(mb_strtolower($this->rapikan($filter['kepemilikan']))) . ")\n";
        }
        if (!empty($filter['bpjs'])) {
            $f .= 'FILTER(COALESCE(?menerimaBPJS, false) = true || EXISTS {
                        ?id rs:asuransiRekanan ?r . ?r rdfs:label ?lb .
                        FILTER(CONTAINS(LCASE(STR(?lb)), "bpjs kesehatan"))
                   })' . "\n";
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

                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?nama), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?nama_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(COALESCE(STR(?alamat), "")), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?alamat_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?kabKota), ""), " ", COALESCE(STR(?kecamatan), ""), " ", COALESCE(STR(?kelurahan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?lokasi_norm)
                BIND(REPLACE(REPLACE(REPLACE(REPLACE(LCASE(CONCAT(COALESCE(STR(?jenisRS), ""), " ", COALESCE(STR(?tipeRS), ""), " ", COALESCE(STR(?kepemilikan), ""))), "[^a-z0-9 ]", " "), "\\\\s+", " "), "\\\\b(jl|jln)\\\\b", "jalan"), "([a-z])\\\\1{2,}", "$1$1") AS ?profil_norm)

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

    // =====================================================================
    // QUERY 4 — DROPDOWN LOKASI
    // =====================================================================

    private function queryOpsiLokasi(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?hasil
            WHERE {
                ?s a rs:KabKota ;
                   rdfs:label ?hasil .
                FILTER(STRLEN(STR(?hasil)) > 0)
            }
            ORDER BY ?hasil';
    }

    // =====================================================================
    // QUERY 5 — DROPDOWN JENIS RS
    // =====================================================================

    private function queryOpsiJenis(): string
    {
        return $this->prefixes() . '
            SELECT DISTINCT ?hasil
            WHERE {
                ?s a rs:JenisRS ;
                   rdfs:label ?hasil .
                FILTER(STRLEN(STR(?hasil)) > 0)
            }
            ORDER BY ?hasil';
    }

    private function ambilOpsi(string $query): array
    {
        $nilai = array_map(
            fn ($row) => $this->rapikan($row['hasil']['value'] ?? ''),
            $this->jalankan($query)
        );

        $nilai = array_values(array_unique(array_filter($nilai)));
        natcasesort($nilai);

        return array_values($nilai);
    }

    // =====================================================================
    // NORMALISASI KEYWORD (PHP, sejajar dengan BIND *_norm di query pencarian)
    // =====================================================================

    private function normKeyword(string $t): string
    {
        $t = mb_strtolower($t);
        $t = preg_replace('/[^a-z0-9\s]/', ' ', $t);
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = preg_replace('/\b(jl|jln)\b/', 'jalan', $t);

        return preg_replace('/([a-z])\1{2,}/', '$1$1', $t);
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

    private function lit(string $s): string
    {
        return '"' . strtr($s, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']) . '"';
    }

    private function regexLit(string $pattern): string
    {
        $escaped = preg_replace('/([\\\\.^$*+?()[\]{}|])/', '\\\\$1', $pattern);
        return $this->lit($escaped);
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