<?php
namespace App\Http\Controllers;

use App\Services\RSSemantic;
use Illuminate\Http\JsonResponse;
use Throwable;

class MapController extends Controller
{
    public function dataRumahSakit(RSSemantic $semantic): JsonResponse
    {
        try {
            $data = $semantic->semuaUntukPeta();

            return response()->json([
                'status' => 'success',
                'total' => count($data),
                'data' => $data
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'status' => 'error',
                'message' => 'Data rumah sakit gagal dimuat.'
            ], 500);
        }
    }
}
