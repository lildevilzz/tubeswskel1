<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Mengambil info wilayah (deskripsi singkat, populasi) dari SPARQL endpoint
 * eksternal Wikidata: https://query.wikidata.org/sparql
 *
 * Bentuk hasil sengaja sama dengan DBpediaService (uri, abstrak, populasi)
 * sehingga view tidak perlu diubah selain teks sumbernya.
 */
class WikidataService
{
    private const ENDPOINT = 'https://query.wikidata.org/sparql';

    public function infoWilayah(string $lokasi): ?array
    {
        // hasil kosong ([]) juga di-cache supaya wilayah yang tidak ketemu
        // tidak memanggil endpoint berulang-ulang.
        // Kalau ubah logika di sini, jalankan: php artisan cache:clear
        $hasil = Cache::remember('wikidata_v1_' . md5($lokasi), now()->addDays(30), function () use ($lokasi) {
            $values = implode(' ', $this->kandidatLabel($lokasi));

            $query = '
                PREFIX wd:     <http://www.wikidata.org/entity/>
                PREFIX wdt:    <http://www.wikidata.org/prop/direct/>
                PREFIX schema: <http://schema.org/>
                PREFIX rdfs:   <http://www.w3.org/2000/01/rdf-schema#>

                SELECT ?item ?descId ?descEn ?pop WHERE {
                    VALUES ?label { ' . $values . ' }
                    ?item rdfs:label ?label ;
                          wdt:P17 wd:Q252 .
                    OPTIONAL { ?item schema:description ?descId . FILTER(lang(?descId) = "id") }
                    OPTIONAL { ?item schema:description ?descEn . FILTER(lang(?descEn) = "en") }
                    OPTIONAL { ?item wdt:P1082 ?pop }
                }
                ORDER BY DESC(?pop)
                LIMIT 1';

            // Wikimedia mewajibkan User-Agent yang jelas. Isi dengan emailmu.
            $response = Http::connectTimeout(8)
                ->timeout(20)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->withHeaders(['User-Agent' => 'SUMUTCARE/1.0 (tugas kuliah web semantik; shereenshasmeen@gmail.com)'])
                ->accept('application/sparql-results+json')
                ->get(self::ENDPOINT, ['query' => $query, 'format' => 'json']);

            $response->throw();

            $row = $response->json('results.bindings.0');
            if (!$row) {
                return [];
            }

            return [
                'uri'      => $row['item']['value'],
                'abstrak'  => $row['descId']['value'] ?? $row['descEn']['value'] ?? null,
                'populasi' => isset($row['pop']) ? (int) $row['pop']['value'] : null,
            ];
        });

        return $hasil ?: null;
    }

    /**
     * "Kota Binjai"       -> "Binjai"@en, "Binjai City"@en, "Kota Binjai"@id, "Binjai"@id
     * "Kab. Deli Serdang" -> "Deli Serdang Regency"@en, "Deli Serdang"@en,
     *                        "Kabupaten Deli Serdang"@id, "Deli Serdang"@id
     */
    private function kandidatLabel(string $lokasi): array
    {
        $nama  = trim(preg_replace('/^(Kota|Kab\.?|Kabupaten)\s+/i', '', $lokasi));
        $isKab = (bool) preg_match('/^(Kab\.?|Kabupaten)\s+/i', $lokasi);

        $daftar = $isKab
            ? [[$nama . ' Regency', 'en'], [$nama, 'en'], ['Kabupaten ' . $nama, 'id'], [$nama, 'id']]
            : [[$nama, 'en'], [$nama . ' City', 'en'], ['Kota ' . $nama, 'id'], [$nama, 'id']];

        return array_map(
            fn ($p) => '"' . addslashes($p[0]) . '"@' . $p[1],
            $daftar
        );
    }
}