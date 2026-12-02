<?php

namespace App\Http\Controllers;

use App\Services\ChatbotService;
use App\Services\RSSemantic;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class ChatbotController extends Controller
{
    private const MAX_CARDS = 4;

public function __invoke(
        Request $request,
        ChatbotService $chatbot,
        RSSemantic $rsService
    ): JsonResponse {
        $validated = $request->validate([
            'message' => 'required|string|min:2|max:1000',
        ]);

        $key = 'xtrabot:' . $request->ip();

if (RateLimiter::tooManyAttempts($key, 12)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak pesan. Coba kembali sebentar.',
            ], 429);
        }

        RateLimiter::hit($key, 60);

try {
            $message = trim($validated['message']);

// Memori filter pencarian, terpisah untuk tiap sesi.
            $previous = $request->session()->get(
                'xtrabot.filter',
                []
            );

if (preg_match(
                '/^(hai|hi|halo|hello|hei|pagi|selamat pagi|makasih|terima kasih)[!.\s]*$/iu',
                $message
            )) {
                return $this->balasan(
                    'Halo! 💙 Aku XtraBot, asisten XtraHealth. '
                    . 'Mau mencari rumah sakit, dokter, atau jadwal praktik?'
                );
            }

// Prioritaskan pencarian nama yang eksplisit.
            // Ini juga menangani contoh Lintong Nainggolan
            // tanpa harus menunggu interpretasi Groq.
            $darurat = preg_match('/\b(igd|ugd|gawat darurat|emergency)\b/iu', $message);
            $peringatan = $darurat ? "Jika kondisi berat atau mengancam nyawa, segera hubungi 119 atau menuju IGD terdekat. Jangan menunggu hasil chatbot.\n\n" : '';
            $nama = $this->namaDokterEksplisit($message);

if ($darurat) {
                $filter = ['type' => 'rumah_sakit', 'layanan' => 'IGD', 'hitung' => false];
                $text = $this->normal($message);
                if (preg_match('/\b(usu|universitas sumatera utara)\b/u', $text)) {
                    $filter['lokasi'] = 'Medan';
                    $filter['landmark'] = 'USU';
                }
                foreach (($rsService->opsiFilter()['lokasi'] ?? []) as $label) {
                    $n = preg_replace('/^(kota|kabupaten|kab)\s+/u', '', $this->normal($label));
                    if ($n && preg_match('/\b'.preg_quote($n, '/').'\b/u', $text)) {
                        $filter['lokasi'] = $label;
                        break;
                    }
                }
                $filter['jam24'] = (bool) preg_match('/\b24\s*jam\b/u', $text);
                if (preg_match('/\bbpjs\b/u', $text)) $filter['bpjs'] = true;
            } elseif ($nama !== null) {
                $filter = [
                    'type' => 'dokter',
                    'nama_dokter' => $nama,
                    'hitung' => false,
                ];
            } else {
                try {
                    $filter = $this->filterCadangan($message, $rsService)
                        ?? $chatbot->pahami($message, $previous);
                } catch (Throwable $e) {
                    $filter = $this->filterCadangan($message, $rsService);
                    if ($filter === null) {
                        return $this->balasan('Aku belum bisa memahami pertanyaan itu. Coba tulis nama dokter, spesialisasi, atau rumah sakit dan kotanya.');
                    }
                }
            }

if ($filter['type'] === 'chat') {
                try {
                    $answer = $chatbot->generate($message);
                } catch (Throwable $e) {
                    $answer = 'Aku bisa membantu mencari informasi '
                        . 'rumah sakit, dokter, layanan kesehatan, '
                        . 'jadwal praktik, dan BPJS di Sumatera Utara.';
                }

return $this->balasan($answer);
            }

$filter['lokasi'] = $this->cocokkanLokasi(
                $this->lokasiEksplisit($message, $rsService) ?? ($filter['lokasi'] ?? null),
                $rsService
            );

$request->session()->put(
                'xtrabot.filter',
                $filter
            );

$hasil = $filter['type'] === 'dokter'
                ? $this->cariDokter($filter, $rsService)
                : $this->cariRumahSakit($filter, $rsService);

$items = $hasil['items'];
            $total = $hasil['total'];
            $catatan = $hasil['catatan'] ?? null;

$jenis = $filter['type'] === 'dokter'
                ? 'dokter'
                : 'rumah sakit';

if ($total === 0) {
                $answer = 'Maaf, aku belum menemukan '
                    . $jenis
                    . ' yang sesuai dengan kriteria tersebut '
                    . 'di database XtraHealth. '
                    . 'Coba periksa nama atau ubah kriterianya.';

if ($catatan) {
                    $answer .= "\n\n" . $catatan;
                }

return $this->balasan(
                    $peringatan . $answer,
                    $filter['type']
                );
            }

// Pertanyaan jumlah dijawab langsung dari data,
            // bukan dari tebakan model AI.
            if (!empty($filter['hitung'])) {
                $answer = "Berdasarkan pencarian XtraHealth, "
                    . "terdapat {$total} {$jenis} yang sesuai "
                    . "dengan kriteria tersebut.";

if ($catatan) {
                    $answer .= "\n\n" . $catatan;
                }

return $this->balasan(
                    $peringatan . $answer,
                    $filter['type'],
                    [],
                    $total
                );
            }

// Jawaban cadangan tetap menggunakan fakta RDF.
            // Jika Groq mengalami gangguan, kartu tidak hilang.
            $answer = $this->jawabanCadangan(
                $jenis,
                $items,
                $total
            );



if ($catatan) {
                $answer .= "\n\n" . $catatan;
            }

return $this->balasan(
                $peringatan . $answer,
                $filter['type'],
                $items,
                $total
            );

} catch (Throwable $e) {
            Log::warning('XtraBot search failed', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

$message = str_starts_with(
                $e->getMessage(),
                'XTRABOT_'
            )
                ? preg_replace(
                    '/^XTRABOT_[A-Z]+:\s*/',
                    '',
                    $e->getMessage()
                )
                : 'Pencarian sedang mengalami kendala. '
                    . 'Silakan coba kembali.';

return response()->json([
                'success' => false,
                'message' => ($peringatan ?? '') . $message,
            ], 503);
        }
    }

    private function filterCadangan(string $message, RSSemantic $service): ?array
    {
        $text = $this->normal($message);
        // Jalur lokal untuk pertanyaan sederhana, tanpa panggilan Groq.
        if (!preg_match('/^(?:cari|carikan|ada|mau cari|tolong cari)?\s*dokter\s+(?:spesialis\s+)?(anak|jantung|kandungan|saraf|kulit|tht|paru|ortopedi|penyakit dalam)(?:\s+di\s+([\p{L}\s]+))?$/u', $text, $m)) {
            return null;
        }
        $lokasi = isset($m[2]) ? trim($m[2]) : null;
        if ($lokasi) {
            $known = false;
            foreach (($service->opsiFilter()['lokasi'] ?? []) as $label) {
                $n = $this->normal($label);
                if ($lokasi === $n || $lokasi === preg_replace('/^(kota|kabupaten|kab)\s+/u', '', $n)) {
                    $known = true;
                    break;
                }
            }
            if (!$known) return null;
        }
        return ['type' => 'dokter', 'spesialisasi' => $m[1], 'lokasi' => $lokasi, 'hitung' => false];
    }

private function namaDokterEksplisit(
        string $message
    ): ?string {
        if (!preg_match(
            '/^\s*(?:dr\.?\s+|dokter\s+)(.+?)\s+'
            . '(?:bertugas|bekerja|praktik|praktek)\b/iu',
            $message,
            $match
        )) {
            return null;
        }

        $nama = trim($match[1]);

// Jangan memakai jalur cepat jika pertanyaan
        // mengandung filter tambahan.
        if (preg_match(
            '/\b(bpjs|senin|selasa|rabu|kamis|jumat|'
            . 'sabtu|minggu|jam|pukul|spesialis)\b/iu',
            $message
        )) {
            return null;
        }

if (!preg_match(
            '/^(?:dr\.?\s+|dokter\s+).+?\s+'
            . '(?:bertugas|bekerja|praktik|praktek)\s+'
            . '(?:di\s*mana|dimana|di\s+rumah\s+sakit\s+mana)'
            . '(?:\s+(?:aja|saja|ya|kah))?[?.!\s]*$/iu',
            $message
        )) {
            return null;
        }

return mb_substr($nama, 0, 120);
    }

private function cocokkanLokasi(
        ?string $lokasi,
        RSSemantic $service
    ): ?string {
        if (!$lokasi) {
            return null;
        }

        $target = $this->kunciLokasi($lokasi);

if ($target === 'siantar') {
            $target = 'pematangsiantar';
        }

foreach (($service->opsiFilter()['lokasi'] ?? []) as $label) {
            $normal = $this->normal($label);

$ringkas = preg_replace(
                '/^(kota|kabupaten|kab)\s+/u',
                '',
                $normal
            );

if ($target === $this->kunciLokasi($label)) {
                return $label;
            }
        }

// Jangan menghilangkan filter lokasi yang
        // belum ditemukan karena dapat menghasilkan
        // rekomendasi dari kota yang salah.
        return $lokasi;
    }

    private function kunciLokasi(string $value): string
    {
        $value = preg_replace('/^(kota|kabupaten|kab)\s+/u', '', $this->normal($value));
        $value = str_replace(' ', '', $value);
        return $value === 'siantar' ? 'pematangsiantar' : $value;
    }

    private function lokasiEksplisit(string $message, RSSemantic $service): ?string
    {
        $text = $this->normal($message);
        if (preg_match('/\b(pematang\s*siantar|siantar)\b/u', $text)) {
            return 'Pematangsiantar';
        }
        $labels = $service->opsiFilter()['lokasi'] ?? [];
        usort($labels, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($labels as $label) {
            $name = preg_replace('/^(kota|kabupaten|kab)\s+/u', '', $this->normal($label));
            if ($name && preg_match('/\b' . preg_quote($name, '/') . '\b/u', $text)) return $label;
        }
        return null;
    }

private function cariRumahSakit(
        array $filter,
        RSSemantic $service
    ): array {
        $f = [];

if (!empty($filter['lokasi'])) {
            $f['lokasi'] = $filter['lokasi'];
        }

if (!empty($filter['nama_rs'])) {
            $f['q'] = $filter['nama_rs'];
        }

if (!empty($filter['layanan']) && $filter['layanan'] !== 'IGD') {
            $f['layanan'] = $filter['layanan'];
        }

if (!empty($filter['asuransi'])) {
            $f['asuransi'] = $filter['asuransi'];
        }

if (($filter['bpjs'] ?? null) === true) {
            $f['bpjs'] = true;
        }

// Ambil daftar lengkap untuk penyaringan
        // sebelum membatasi kartu yang ditampilkan.
        $hasil = $service->cariHalaman($f, 1, 1000);
        $rows = $hasil['data'] ?? [];
        if (!empty($filter['lokasi'])) {
            $rows = array_values(array_filter($rows, fn ($rs) =>
                $this->kunciLokasi($rs['lokasi'] ?? '') === $this->kunciLokasi($filter['lokasi'])
            ));
        }
        if (($filter['layanan'] ?? null) === 'IGD') {
            $rows = array_values(array_filter($rows, function ($rs) {
                foreach ($rs['layanan'] ?? [] as $value) {
                    if (preg_match('/\b(igd|ugd|gawat darurat|emergency)\b/u', $this->normal($value))) return true;
                }
                return false;
            }));
        }

if (($filter['bpjs'] ?? null) !== null) {
            $rows = array_values(array_filter(
                $rows,
                fn ($rs) => $this->statusBPJS($rs)
                    === $filter['bpjs']
            ));
        }

        $catatan = null;

if (!empty($filter['landmark'])) {
            $catatan = 'Jarak dari '
                . $filter['landmark']
                . ' belum dihitung. Hasil ini belum dapat '
                . 'dipastikan sebagai rumah sakit terdekat.';
        }

// Jika fisioterapi tidak tercatat secara eksplisit,
        // jangan menganggap rehabilitasi medik pasti sama.
        if (!$rows && !empty($filter['layanan'])) {
            $catatan = 'Layanan yang diminta belum ditemukan '
                . 'secara eksplisit pada data XtraHealth.'
                . ($catatan ? ' ' . $catatan : '');
        }

        if (!empty($filter['jam24'])) {
            $catatan = trim(($catatan ?? '') . ' Jam operasional 24 jam belum terverifikasi. Hubungi rumah sakit untuk memastikan ketersediaan layanan.');
        }
        $items = [];

foreach (array_slice(
            $rows,
            0,
            self::MAX_CARDS
        ) as $rs) {
            if (!empty($filter['hitung'])) {
                break;
            }

            $detail = $rs;

try {
                $detail = array_replace(
                    $rs,
                    $service->temukan($rs['id']) ?? []
                );
            } catch (Throwable $e) {
                // Data index masih dapat ditampilkan.
            }

$items[] = $this->kartuRS(
                $detail,
                $filter['layanan'] ?? null
            );
        }

return [
            'items' => $items,
            'total' => count($rows),
            'catatan' => $catatan,
        ];
    }

private function cariDokter(
array $filter,
RSSemantic $service
): array {
$ns = config(
'services.jena.ontology_ns',
'https://XtraHealth.id/rs-sumut/ontology#'
);

// Dua namespace digunakan karena versi data
// sebelumnya menggunakan example.org.
$legacy = 'https://example.org/rs-sumut/ontology#';

        $conditions = [];

        $nama = $filter['nama_dokter'] ?? null;

if ($nama) {
            $tokens = preg_split(
                '/\s+/u',
                $this->normal($nama),
                -1,
                PREG_SPLIT_NO_EMPTY
            );

foreach ($tokens as $token) {
                if (in_array(
                    $token,
                    ['dr', 'dokter'],
                    true
                )) {
                    continue;
                }

$conditions[] = 'FILTER(CONTAINS('
                    . 'LCASE(STR(?nama)), '
                    . $this->literal($token)
                    . '))';
            }
        }

        $spesialisasi = $filter['spesialisasi'] ?? null;

if ($spesialisasi) {
            $variants = $this->varianSpesialisasi(
                $spesialisasi
            );

            $checks = [];

foreach ($variants as $value) {
                $checks[] = 'CONTAINS('
                    . 'LCASE(COALESCE(STR(?spesialisasi), "")), '
                    . $this->literal(mb_strtolower($value))
                    . ')';
            }

$conditions[] = 'FILTER('
                . implode(' || ', $checks)
                . ')';
        }

        $where = implode("\n", $conditions);

$query = <<<SPARQL
PREFIX rs: <{$ns}>
PREFIX old: <{$legacy}>
PREFIX schema: <https://schema.org/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>

SELECT DISTINCT ?id ?nama ?spesialisasi ?rsRef
                ?jadwal ?sumber
WHERE {
    ?id a ?kelas ;
        schema:name ?nama .

    VALUES ?kelas { rs:Dokter old:Dokter }

    FILTER(STR(?nama) != "" && STR(?nama) != "-")

FILTER NOT EXISTS {
        ?id (rs:isDummyData|old:isDummyData) ?dummy .
        FILTER(LCASE(STR(?dummy)) IN ("true", "1"))
    }

OPTIONAL {
        ?id (rs:spesialisasi|old:spesialisasi) ?sp .
        OPTIONAL { ?sp rdfs:label ?label }
        BIND(
            COALESCE(
                STR(?label),
                REPLACE(STR(?sp), "^.*[/#]", "")
            ) AS ?spesialisasi
        )
    }

OPTIONAL {
        ?id (rs:bekerjaDi|old:bekerjaDi) ?rsRef .
    }

OPTIONAL {
        ?id (rs:jadwalText|old:jadwalText) ?jadwal .
    }

OPTIONAL {
        ?id (rs:sumberUrl|old:sumberUrl) ?sumber .
    }

$where
}
ORDER BY ?nama ?id ?rsRef
SPARQL;

$bindings = Http::connectTimeout(4)
            ->timeout(10)
            ->asForm()
            ->accept('application/sparql-results+json')
            ->post(
                config('services.jena.sparql_endpoint'),
                ['query' => $query]
            )
            ->throw()
            ->json('results.bindings', []);

// Index RS dari RDF, bukan dari hasil tebakan Groq.
        $semuaRS = $service->cariHalaman([], 1, 1000);

        $indexRS = [];

foreach ($semuaRS['data'] ?? [] as $rs) {
            $indexRS[$rs['id']] = $rs;
        }

$rows = [];
        $dokterUnik = [];

foreach ($bindings as $row) {
            $v = fn ($key) => $row[$key]['value'] ?? null;

            $uri = $v('id');

if (!$uri) {
                continue;
            }

$id = basename($uri);
            $rsId = $v('rsRef')
                ? basename($v('rsRef'))
                : null;

            $rs = $indexRS[$rsId] ?? [];

if (!empty($filter['lokasi'])) {
                if ($this->kunciLokasi($rs['lokasi'] ?? '')
                    !== $this->kunciLokasi($filter['lokasi'])) {
                    continue;
                }
            }

if (!empty($filter['nama_rs'])) {
                if (!str_contains(
                    $this->normal($rs['nama'] ?? ''),
                    $this->normal($filter['nama_rs'])
                )) {
                    continue;
                }
            }

if (($filter['bpjs'] ?? null) !== null) {
                if ($this->statusBPJS($rs)
                    !== $filter['bpjs']) {
                    continue;
                }
            }

if (!empty($filter['asuransi'])) {
                $asuransiCocok = false;

foreach ($rs['asuransi'] ?? [] as $asuransi) {
                    if (str_contains(
                        $this->normal($asuransi),
                        $this->normal($filter['asuransi'])
                    )) {
                        $asuransiCocok = true;
                        break;
                    }
                }

if (!$asuransiCocok) {
                    continue;
                }
            }

            $jadwal = $v('jadwal');

if (!$this->cocokJadwal(
                $jadwal,
                $filter['hari'] ?? null,
                $filter['jam'] ?? null
            )) {
                continue;
            }

            $key = $uri . '|' . ($rsId ?? '');

$item = [
                'id' => $id,
                'nama' => $v('nama'),
                'spesialisasi' => $v('spesialisasi'),
                'rumahSakit' => $rs['nama'] ?? null,
                'rsId' => $rsId,
                'lokasi' => $rs['lokasi'] ?? null,
                'alamat' => $rs['alamat'] ?? null,
                'jadwal' => $jadwal,
                'menerimaBPJS' => $this->statusBPJS($rs),
                'lat' => $rs['lat'] ?? null,
                'lon' => $rs['lon'] ?? null,
                'sumberUrl' => $this->urlAman($v('sumber')),
                'detailUrl' => route('dokter.show', $id),
                'rsUrl' => isset($rs['id'])
                    ? route('rumah-sakit.show', $rs['id'])
                    : null,
            ];

if (isset($rows[$key])) {
                foreach (
                    ['jadwal', 'spesialisasi'] as $field
                ) {
                    $old = $rows[$key][$field] ?? '';

if ($item[$field]
                        && !str_contains(
                            $old,
                            $item[$field]
                        )) {
                        $rows[$key][$field] = trim(
                            $old . ' | ' . $item[$field],
                            ' |'
                        );
                    }
                }
            } else {
                $rows[$key] = $item;
            }

$dokterUnik[$uri] = true;
        }

        $catatan = null;

if (!empty($filter['landmark'])) {
            $catatan = 'Jarak dari '
                . $filter['landmark']
                . ' belum dapat dipastikan.';
        }

return [
            'items' => array_slice(
                array_values($rows),
                0,
                self::MAX_CARDS
            ),
            'total' => count($dokterUnik),
            'catatan' => $catatan,
        ];
    }

private function varianSpesialisasi(
        string $value
    ): array {
        $value = $this->normal($value);

$aliases = [
            'kandungan' => [
                'kandungan', 'obgyn',
                'obstetri', 'ginekologi', 'kebidanan'
            ],
            'jantung' => ['jantung', 'kardiologi'],
            'anak' => ['anak', 'pediatri'],
            'saraf' => ['saraf', 'neurologi'],
            'kulit' => ['kulit', 'dermatologi'],
            'tht' => ['tht', 'telinga hidung tenggorok'],
            'paru' => ['paru', 'pulmonologi'],
            'ortopedi' => ['ortopedi', 'orthopedi'],
            'penyakit dalam' => [
                'penyakit dalam',
                'penyakit-dalam',
                'internal medicine'
            ],
        ];

return $aliases[$value] ?? [$value];
    }

private function cocokJadwal(
        ?string $jadwal,
        ?string $hari,
        ?string $jam
    ): bool {
        if (!$hari && !$jam) {
            return true;
        }

if (!$jadwal) {
            return false;
        }

$target = $jam
            ? $this->menit($jam)
            : null;

if ($jam && $target === null) {
            return false;
        }

$segments = preg_split(
            '/[|\n;]+/u',
            $jadwal
        );

foreach ($segments as $segment) {
            if ($hari && !preg_match(
                '/\b' . preg_quote($hari, '/') . '\b/iu',
                $segment
            )) {
                continue;
            }

if (!$jam) {
                return true;
            }

preg_match_all(
                '/(\d{1,2}[:.]\d{2})\s*'
                . '[-–—]\s*(\d{1,2}[:.]\d{2})/u',
                $segment,
                $matches,
                PREG_SET_ORDER
            );

foreach ($matches as $match) {
                $start = $this->menit($match[1]);
                $end = $this->menit($match[2]);

if ($start !== null
                    && $end !== null
                    && $target >= $start
                    && $target < $end) {
                    return true;
                }
            }
        }

return false;
    }

private function menit(string $value): ?int
{
    if (!preg_match(
        '/^(\d{1,2})[:.](\d{2})$/',
        trim($value),
        $m
    )) {
        return null;
    }

    $h = (int) $m[1];
    $i = (int) $m[2];

    return $h <= 23 && $i <= 59
        ? $h * 60 + $i
        : null;
}

private function kartuRS(
        array $rs,
        ?string $layanan
    ): array {
        $cocok = [];

foreach ($rs['layanan'] ?? [] as $value) {
            if ($layanan && str_contains(
                $this->normal($value),
                $this->normal($layanan)
            )) {
                $cocok[] = $value;
            }
        }

return [
            'id' => $rs['id'],
            'nama' => $rs['nama'] ?? null,
            'jenisRS' => $rs['jenisRS'] ?? null,
            'tipeRS' => $rs['tipeRS'] ?? null,
            'lokasi' => $rs['lokasi'] ?? null,
            'alamat' => $rs['alamat'] ?? null,
            'telepon' => $rs['telepon'] ?? null,
            'email' => $rs['email'] ?? null,
            'website' => $this->urlAman(
                $rs['website'] ?? null
            ),
            'menerimaBPJS' => $this->statusBPJS($rs),
            'layanan' => array_values(
                $rs['layanan'] ?? []
            ),
            'layananCocok' => $cocok,
            'asuransi' => array_values(
                $rs['asuransi'] ?? []
            ),
            'lat' => $rs['lat'] ?? null,
            'lon' => $rs['lon'] ?? null,
            'detailUrl' => route(
                'rumah-sakit.show',
                $rs['id']
            ),
        ];
    }

private function statusBPJS(array $rs): ?bool
    {
        $status = $rs['menerimaBPJS'] ?? null;

        $asuransiBPJS = false;

foreach ($rs['asuransi'] ?? [] as $value) {
            if (str_contains(
                $this->normal($value),
                'bpjs kesehatan'
            )) {
                $asuransiBPJS = true;
                break;
            }
        }

if ($status === false && $asuransiBPJS) {
            // Data RDF bertentangan.
            return null;
        }

if ($status === true || $asuransiBPJS) {
            return true;
        }

return $status === false ? false : null;
    }

private function normal(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');

return trim(preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            $text
        ));
    }

private function literal(string $value): string
    {
        return '"' . strtr($value, [
            '\\' => '\\\\',
            '"' => '\\"',
            "\n" => '\\n',
            "\r" => '\\r',
            "\t" => '\\t',
        ]) . '"';
    }

private function urlAman(
        ?string $url
    ): ?string {
        if (!$url || !filter_var(
            $url,
            FILTER_VALIDATE_URL
        )) {
            return null;
        }

return in_array(
            strtolower(parse_url($url, PHP_URL_SCHEME)),
            ['http', 'https'],
            true
        ) ? $url : null;
    }

private function jawabanCadangan(
        string $jenis,
        array $items,
        int $total
    ): string {
        if ($total === 1 && count($items) === 1) {
            $item = $items[0];

$answer = 'Aku menemukan '
                . $item['nama'] . '.';

if (!empty($item['rumahSakit'])) {
                $answer .= ' Dokter ini tercatat berpraktik di '
                    . $item['rumahSakit'] . '.';
            }

return $answer
                . "\n\nInformasi selengkapnya "
                . 'tersedia pada kartu di bawah.';
        }

return "Aku menemukan {$total} {$jenis} "
            . "yang sesuai dengan pencarianmu. 💙\n\n"
            . 'Silakan lihat informasi pada kartu berikut.';
    }

private function balasan(
        string $answer,
        string $type = 'chat',
        array $items = [],
        int $total = 0
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'answer' => $answer,
            'result_type' => $type,
            'results' => $items,
            'total' => $total,
        ]);
    }
}