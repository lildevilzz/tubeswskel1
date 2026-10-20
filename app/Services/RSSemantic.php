<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class RSSemantic
{
    public function cari(string $q = ''): array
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
                    BIND(
                        COALESCE(
                            ?labelKota,
                            REPLACE(STR(?kota), "^.*/", "")
                        ) AS ?kabKota
                    )
                }

                OPTIONAL {
                    ?id rs:kepemilikan ?pemilik .
                    OPTIONAL { ?pemilik rdfs:label ?labelPemilik }
                    BIND(
                        COALESCE(
                            ?labelPemilik,
                            REPLACE(STR(?pemilik), "^.*/", "")
                        ) AS ?kepemilikan
                    )
                }

                OPTIONAL {
                    ?id rs:jenisRS ?jenis .
                    OPTIONAL { ?jenis rdfs:label ?labelJenis }
                    BIND(
                        COALESCE(
                            ?labelJenis,
                            REPLACE(STR(?jenis), "^.*/", "")
                        ) AS ?jenisRS
                    )
                }

                OPTIONAL {
                    ?id rs:tipeRS ?tipe .
                    OPTIONAL { ?tipe rdfs:label ?labelTipe }
                    BIND(
                        COALESCE(
                            ?labelTipe,
                            REPLACE(STR(?tipe), "^.*/", "")
                        ) AS ?tipeRS
                    )
                }

                OPTIONAL { ?id rs:mapsUrl ?mapsUrl }
                OPTIONAL { ?id rs:menerimaBPJS ?menerimaBPJS }
            }
            ORDER BY ?nama
        ';

        $response = Http::timeout(15)
            ->accept('application/sparql-results+json')
            ->get($endpoint, ['query' => $query]);

        $response->throw();

        $data = collect(
            $response->json('results.bindings', [])
        )->map(function (array $row) {
            $value = fn (string $key) =>
                $row[$key]['value'] ?? null;

            $uri = $value('id') ?? '';

            return [
                'id' => basename(
                    parse_url($uri, PHP_URL_PATH) ?: $uri
                ),
                'uri' => $uri,
                'nama' => $value('nama') ?? '',
                'alamat' => $value('alamat'),
                'telepon' => $value('telepon'),
                'email' => $value('email'),
                'website' => $value('website'),
                'lokasi' => $value('kabKota'),
                'kecamatan' => $value('kecamatan'),
                'kelurahan' => $value('kelurahan'),
                'kepemilikan' => $value('kepemilikan'),
                'jenisRS' => $value('jenisRS'),
                'tipeRS' => $value('tipeRS'),
                'mapsUrl' => $value('mapsUrl'),
                'menerimaBPJS' => $value('menerimaBPJS'),
                'foto' => null,
                'deskripsi' => null,
            ];
        });

        // Pencarian nama, alamat, kota, dan kecamatan.
        $q = trim($q);

        if ($q !== '') {
            $data = $data->filter(function ($rs) use ($q) {
                $teks = implode(' ', [
                    $rs['nama'] ?? '',
                    $rs['alamat'] ?? '',
                    $rs['lokasi'] ?? '',
                    $rs['kecamatan'] ?? '',
                ]);

                return mb_stripos($teks, $q) !== false;
            });
        }

        return $data->values()->all();
    }
}
