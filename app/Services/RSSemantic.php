<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RSSemantic
{
    /**
     * Predikat multi-nilai sesuai ontologi (nilai = resource, label dari rdfs:label).
     */
    private const P_LAYANAN  = 'rs:menyediakanLayanan';
    private const P_ASURANSI = 'rs:asuransiRekanan';

    /** Ambil semua RS (di-cache supaya index & show tidak query berulang). */
    public function semua(): array
    {
        return Cache::remember('rs_sumut_semua', now()->addMinutes(10), fn () => $this->ambilDariFuseki());
    }

    /**
     * @param array $filter keys: q, nama, lokasi, jenis, tipe, kepemilikan, layanan, asuransi, bpjs
     */
    public function cari(array $filter = []): array
    {
        // kompatibel dgn pemanggilan lama: cari('keyword')
        $data = collect($this->semua());

        $q = trim((string) ($filter['q'] ?? ''));
        if ($q !== '') {
            $data = $data->filter(function ($rs) use ($q) {
                $teks = implode(' ', [
                    $rs['nama'], $rs['alamat'], $rs['lokasi'], $rs['kecamatan'],
                    $rs['kelurahan'], $rs['jenisRS'], $rs['tipeRS'], $rs['kepemilikan'],
                    implode(' ', $rs['layanan']),
                    implode(' ', $rs['asuransi']),
                ]);

                return mb_stripos($teks, $q) !== false;
            });
        }

        // filter satu-nilai (exact, tidak peka huruf besar/kecil)
        foreach (['lokasi' => 'lokasi', 'nama' => 'nama', 'jenis' => 'jenisRS', 'tipe' => 'tipeRS', 'kepemilikan' => 'kepemilikan'] as $param => $kolom) {
            if (!empty($filter[$param])) {
                $cari = mb_strtolower($filter[$param]);
                $data = $data->filter(fn ($rs) => mb_strtolower((string) $rs[$kolom]) === $cari);
            }
        }

        // asuransi: exact
        if (!empty($filter['asuransi'])) {
            $cari = mb_strtolower($filter['asuransi']);
            $data = $data->filter(fn ($rs) => collect($rs['asuransi'])
                ->contains(fn ($v) => mb_strtolower($v) === $cari));
        }

        // layanan: mengandung kata (boleh ketik sebagian, mis. "jantung")
        if (!empty($filter['layanan'])) {
            $cari = $this->rapikan($filter['layanan']);
            $data = $data->filter(fn ($rs) => collect($rs['layanan'])
                ->contains(fn ($v) => mb_stripos($v, $cari) !== false));
        }

        // BPJS: flag menerimaBPJS ATAU "BPJS Kesehatan" ada di asuransi rekanan
        if (!empty($filter['bpjs'])) {
            $data = $data->filter(fn ($rs) => $rs['menerimaBPJS'] === true
                || collect($rs['asuransi'])->contains(fn ($v) => mb_stripos($v, 'BPJS Kesehatan') !== false));
        }

        return $data->values()->all();
    }

    public function temukan(string $id): ?array
    {
        return collect($this->semua())->firstWhere('id', $id);
    }

    /** Opsi dropdown, diambil dari data yang ada. */
    public function opsiFilter(): array
    {
        $data = collect($this->semua());

        $unik = fn ($items) => $items->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return [
            'lokasi'      => $unik($data->pluck('lokasi')),
            'nama'        => $unik($data->pluck('nama')),
            'jenis'       => $unik($data->pluck('jenisRS')),
            'tipe'        => $unik($data->pluck('tipeRS')),
            'kepemilikan' => $unik($data->pluck('kepemilikan')),
            'asuransi'    => $unik($data->pluck('asuransi')->flatten()),
            'layanan'     => $unik($data->pluck('layanan')->flatten()),
        ];
    }

    /** Rapikan spasi ganda (ada di data, mis. "Psikiatri/  Psikogeriatri"). */
    private function rapikan(string $t): string
    {
        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    // ------------------------------------------------------------------

    /** Sub-select multi-nilai -> 1 kolom, dipisah "|" (hindari baris dobel). */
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

    private function ambilDariFuseki(): array
    {
        $endpoint = config('services.jena.sparql_endpoint');

        $query = '
            PREFIX rs: <https://example.org/rs-sumut/ontology#>
            PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
            PREFIX schema: <https://schema.org/>

            SELECT DISTINCT
                ?id ?nama ?alamat ?telepon ?email
                ?website ?kecamatan ?kelurahan
                ?kabKota ?kepemilikan ?jenisRS ?tipeRS
                ?mapsUrl ?menerimaBPJS
                ?layanan ?asuransi
            WHERE {
                ?id a rs:RumahSakit ;
                    schema:name ?nama .

                OPTIONAL { ?id schema:streetAddress ?alamat }
                OPTIONAL { ?id schema:telephone ?telepon }
                OPTIONAL { ?id schema:email ?email }
                OPTIONAL { ?id rs:website ?website }
                OPTIONAL { ?id rs:kecamatan ?kecamatan }
                OPTIONAL { ?id rs:kelurahan ?kelurahan }

                OPTIONAL {
                    ?id rs:kabKota ?kota .
                    OPTIONAL { ?kota rdfs:label ?labelKota }
                    BIND(COALESCE(?labelKota, REPLACE(STR(?kota), "^.*/", "")) AS ?kabKota)
                }
                OPTIONAL {
                    ?id rs:kepemilikan ?pemilik .
                    OPTIONAL { ?pemilik rdfs:label ?labelPemilik }
                    BIND(COALESCE(?labelPemilik, REPLACE(STR(?pemilik), "^.*/", "")) AS ?kepemilikan)
                }
                OPTIONAL {
                    ?id rs:jenisRS ?jenis .
                    OPTIONAL { ?jenis rdfs:label ?labelJenis }
                    BIND(COALESCE(?labelJenis, REPLACE(STR(?jenis), "^.*/", "")) AS ?jenisRS)
                }
                OPTIONAL {
                    ?id rs:tipeRS ?tipe .
                    OPTIONAL { ?tipe rdfs:label ?labelTipe }
                    BIND(COALESCE(?labelTipe, REPLACE(STR(?tipe), "^.*/", "")) AS ?tipeRS)
                }

                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
                ' . $this->multi(self::P_LAYANAN, 'layanan')

                  . $this->multi(self::P_ASURANSI, 'asuransi') . '
            }
            ORDER BY ?nama
        ';

        $response = Http::timeout(15)
            ->accept('application/sparql-results+json')
            ->get($endpoint, ['query' => $query]);

        $response->throw();

        return collect($response->json('results.bindings', []))
            ->map(function (array $row) {
                $value = fn (string $key) => $row[$key]['value'] ?? null;
                $list  = fn (string $key) => array_values(array_unique(array_filter(
                    array_map(fn ($x) => $this->rapikan($x), explode('|', (string) $value($key)))
                )));

                $uri = $value('id') ?? '';
                $bpjs = $value('menerimaBPJS');

                return [
                    'id'           => basename(parse_url($uri, PHP_URL_PATH) ?: $uri),
                    'uri'          => $uri,
                    'nama'         => $value('nama') ?? '',
                    'alamat'       => $value('alamat'),
                    'telepon'      => $value('telepon'),
                    'email'        => $value('email'),
                    'website'      => $value('website'),
                    'lokasi'       => $value('kabKota'),
                    'kecamatan'    => $value('kecamatan'),
                    'kelurahan'    => $value('kelurahan'),
                    'kepemilikan'  => $value('kepemilikan'),
                    'jenisRS'      => $value('jenisRS'),
                    'tipeRS'       => $value('tipeRS'),
                    'mapsUrl'      => $value('mapsUrl'),
                    'menerimaBPJS' => $bpjs === null ? null : in_array(strtolower($bpjs), ['true', '1', 'ya', 'yes'], true),
                    'layanan'      => $list('layanan'),
                    'asuransi'     => $list('asuransi'),
                    'foto'         => null,
                    'deskripsi'    => null,
                ];
            })
            ->unique('id')   // satu RS bisa muncul >1 baris kalau punya >1 jenis/tipe/kota
            ->values()
            ->all();
    }
}