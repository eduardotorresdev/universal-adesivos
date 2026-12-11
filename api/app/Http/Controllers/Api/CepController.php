<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cidade;
use App\Models\Estado;
use App\Rules\Cep;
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

        $response = Http::get("https://viacep.com.br/ws/$cep/json/");
        $endereco = $response->json();
        $estado = Estado::where('uf', $endereco['uf'])->first();
        $cidade = Cidade::where('nome', $endereco['localidade'])->first();
        $endereco['estado_id'] = $estado->id;
        $endereco['cidade_id'] = $cidade->id;
        Cache::add("cep[$cep]", json_encode($endereco), now()->addMonth());

        return response()->json($endereco);
    }
}
