<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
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

                $response = Http::timeout(30)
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

                $response->throw();

                return $this->parseHTML($response->body());
            }
        );
    }

    private function parseHTML(string $html): array
    {
        $dom = new DOMDocument();

        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);

        $cards = $xpath->query(
            '//div[contains(concat(" ", normalize-space(@class), " "), " card ")]'
        );

        $hasil = [];

        foreach ($cards as $card) {

            // Ambil informasi kategori dan waktu update
            $p = $xpath->query('.//p', $card)->item(0);

            if (!$p) {
                continue;
            }

            $teks = preg_replace(
                '/\s+/',
                ' ',
                trim($p->textContent)
            );

            preg_match(
                '/Update\s+(.+)$/i',
                $teks,
                $updateMatch
            );

            $update = $updateMatch[1] ?? null;

            $kategori = preg_replace(
                '/Update\s+.+$/i',
                '',
                $teks
            );

            $kategori = trim($kategori);

            // Ambil angka total dan kosong
            $angka = $xpath->query(
                './/div[contains(@style, "font-size:20px")]',
                $card
            );

            if ($angka->length < 2) {
                continue;
            }

            $total = (int) trim($angka->item(0)->textContent);
            $kosong = (int) trim($angka->item(1)->textContent);

            $hasil[] = [
                'kategori' => $kategori,
                'update' => $update,
                'total' => $total,
                'kosong' => $kosong,
                'terisi' => max(0, $total - $kosong),
            ];
        }

        return $hasil;
    }
}
