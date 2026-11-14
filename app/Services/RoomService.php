<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class RoomService
{
    public function ambil(string $kodeRS): array
    {
        // Endpoint dan autentikasi harus mengikuti
        // API pembacaan SIRANAP yang sudah diverifikasi.

        $endpoint = config('services.siranap.endpoint');

        if (!$endpoint) {
            return [];
        }

        $response = Http::timeout(15)
            ->acceptJson()
            ->get($endpoint, [
                'kode_rs' => $kodeRS,
            ]);

        $response->throw();

        // Mapping disesuaikan dengan format JSON API asli.
        return $response->json();
    }
}
