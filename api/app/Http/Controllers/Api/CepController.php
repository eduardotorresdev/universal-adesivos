<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cidade;
use App\Models\Estado;
use App\Rules\Cep;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class CepController extends Controller
{
    public function show($cep)
    {
        Validator::make(['cep' => $cep], [
            'cep' => ['required', new Cep()],
        ])->validate();

        $cached = Cache::get("cep[$cep]");

        if ($cached) {
            $dados = json_decode($cached);

            return response()->json($dados);
        }

        try {
            $response = Http::timeout(5)->get("https://viacep.com.br/ws/$cep/json/");
        } catch (ConnectionException) {
            $response = null;
        }

        // Fora do ar/timeout: o checkout segue com o endereço preenchido à mão (#78).
        if (! $response?->successful() || ! is_array($endereco = $response->json())) {
            return response()->json(['message' => 'Não foi possível consultar o CEP agora'], 503);
        }

        // ViaCEP responde 200 com {"erro": true} para CEP bem formado mas inexistente.
        if (! empty($endereco['erro']) || empty($endereco['uf'])) {
            return response()->json(['message' => 'CEP não encontrado'], 404);
        }

        $estado = Estado::where('uf', $endereco['uf'])->first();
        $endereco['estado_id'] = $estado?->id;
        $endereco['cidade_id'] = $estado
            ? Cidade::where('estado_id', $estado->id)->where('nome', $endereco['localidade'] ?? '')->value('id')
            : null;
        Cache::add("cep[$cep]", json_encode($endereco), now()->addMonth());

        return response()->json($endereco);
    }
}
