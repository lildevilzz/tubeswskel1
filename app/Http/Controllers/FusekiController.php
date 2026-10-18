<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class FusekiController extends Controller
{
    public function testQuery()
    {
        $endpoint = 'http://localhost:3030/rsSumut/sparql';

        $sparqlQuery = '
            SELECT ?s ?p ?o WHERE {
                ?s ?p ?o
            } LIMIT 20
        ';

        // Tambahkan withHeaders untuk memastikan Fuseki mengembalikan format JSON yang benar
        $response = Http::withHeaders([
            'Accept' => 'application/sparql-results+json',
        ])->asForm()->post($endpoint, [
            'query' => $sparqlQuery
        ]);

        if ($response->successful()) {
            return response()->json([
                'status' => 'Berhasil terhubung ke Jena Fuseki!',
                'data' => $response->json()['results']['bindings'] ?? []
            ]);
        }

        return response()->json([
            'status' => 'Gagal terhubung',
            'error' => $response->body()
        ], 500);
    }
}