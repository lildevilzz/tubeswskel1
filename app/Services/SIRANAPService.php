<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\ConnectionException;
use DOMDocument;
use DOMXPath;

class SIRANAPService
{
    private string $baseUrl =
        'https://keslan.kemkes.go.id/app/siranap/tempat_tidur';

    public function ambilKetersediaan(string $kodeRS): array
    {
        return Cache::remember(
            'siranap_kamar_' . $kodeRS,
            now()->addMinute(),
            function () use ($kodeRS) {

                try {
                    $response = Http::connectTimeout(3)
                        ->timeout(5)
                        ->withHeaders([
                            'User-Agent' => 'Mozilla/5.0',
                            'Accept' => 'text/html',
                        ])
                        ->get($this->baseUrl, [
                            'jenis' => 2,
                            'kabkota' => '',
                            'kode_rs' => $kodeRS,
                            'propinsi' => '12prop',
                        ]);

                    // Server SIRANAP sedang bermasalah.
                    // Jangan sampai halaman detail ikut error.
                    if (!$response->successful()) {
                        return [];
                    }

                    return $this->parseHTML($response->body());

                } catch (ConnectionException $e) {
                    // Koneksi eksternal gagal.
                    return [];
                }
            }
        );
    }

    private function parseHTML(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument();

        $previous = libxml_use_internal_errors(true);

        $loaded = $dom->loadHTML(
            '<?xml encoding="UTF-8">' . $html
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return [];
        }

        $xpath = new DOMXPath($dom);

        $cards = $xpath->query(
            '//div[contains(
                concat(" ", normalize-space(@class), " "),
                " card "
            )]'
        );

        $hasil = [];

        foreach ($cards as $card) {

            $p = $xpath->query('.//p', $card)->item(0);

            if (!$p) {
                continue;
            }

            $teks = preg_replace(
                '/\s+/u',
                ' ',
                trim($p->textContent)
            );

            preg_match(
                '/Update\s+(.+)$/iu',
                $teks,
                $updateMatch
            );

            $update = $updateMatch[1] ?? null;

            $kategori = trim(
                preg_replace(
                    '/Update\s+.+$/iu',
                    '',
                    $teks
                )
            );

            $angka = $xpath->query(
                './/div[contains(@style, "font-size:20px")]',
                $card
            );

            if (!$angka || $angka->length < 2) {
                continue;
            }

            $total = (int) trim(
                $angka->item(0)->textContent
            );

            $kosong = (int) trim(
                $angka->item(1)->textContent
            );

            if ($total < 0 || $kosong < 0) {
                continue;
            }

            $kosong = min($kosong, $total);

            $hasil[] = [
                'kategori' => $kategori,
                'update' => $update,
                'total' => $total,
                'kosong' => $kosong,
                'terisi' => $total - $kosong,
            ];
        }

        return $hasil;
    }
}
