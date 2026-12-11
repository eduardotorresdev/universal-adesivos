<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\FiltroPreviewService;
use App\Services\FiltroService;
use Illuminate\Http\Request;

class FiltrosController extends Controller
{
    public function index(Request $request, FiltroService $service)
    {
        return response()->json([
            'data' => $service->listar(
                // `include_disabled` ignora o gate de exclusividade: só o admin pode pedir.
                $request->boolean('include_disabled') && (int) $request->user('sanctum')?->tipo_id === 1,
                $request->user('sanctum'),
            ),
        ]);
    }

    public function previews(Request $request, FiltroPreviewService $service)
    {
        return response()->json([
            'data' => $service->preview($request),
        ]);
    }
}
