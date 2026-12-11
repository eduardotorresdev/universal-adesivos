<?php

namespace App\Services\Brinde;

use App\Enums\TipoBrindeEvento;
use App\Models\Brinde;
use App\Models\BrindeEvento;
use App\Models\Carrinho;
use App\Models\Usuario;
use Illuminate\Support\Collection;

/**
 * Escreve o topo do funil do Brinde (#95, adendo ADR 0011): `disparo`/`servida` no
 * derive (superfícies que mostram o carrinho ao cliente) e `vista` no endpoint público
 * de impressão. Espelha `RecomendacaoService::gravarDisparoEServida`/`registrarImpressao`.
 * A conversão NÃO passa por aqui — vem de `brinde_resgates` na leitura de métricas.
 *
 * Sem dedupe: o derive roda a cada `GET /carrinhos`/`validacoes`, então disparo/servida
 * escalam por chamada (igual ao cross-sell). As taxas do funil são relativas.
 */
class BrindeEventoRecorder
{
    /**
     * Deriva do carrinho: 1 `disparo` por regra batida, 1 `servida` p/ a vencedora.
     *
     * @param  Collection<Brinde>  $batidas  candidatas cujo gatilho bateu (BrindeResolver::avaliar)
     */
    public function registrarDeriveDoCarrinho(
        Collection $batidas,
        ?ResolvedBrinde $ganho,
        ?Usuario $usuario,
        ?string $deviceId,
        ?int $carrinhoId,
    ): void {
        $base = [
            'usuario_id' => $usuario?->id,
            'device_id' => $deviceId,
            'carrinho_id' => $carrinhoId,
        ];

        foreach ($batidas as $brinde) {
            BrindeEvento::create(array_merge($base, [
                'tipo' => TipoBrindeEvento::Disparo,
                'brinde_id' => $brinde->id,
                'produto_brinde_id' => $brinde->brinde_produto_id,
            ]));
        }

        if ($ganho) {
            BrindeEvento::create(array_merge($base, [
                'tipo' => TipoBrindeEvento::Servida,
                'brinde_id' => $ganho->brinde->id,
                'produto_brinde_id' => $ganho->brinde->brinde_produto_id,
            ]));
        }
    }

    /**
     * `vista`: o brinde foi renderizado na barra do carrinho. Endpoint público
     * (guest+logado); resolve o `carrinho_id` do logado como o cross-sell.
     */
    public function registrarVista(int $brindeId, ?Usuario $usuario, ?string $deviceId): void
    {
        $brinde = Brinde::withTrashed()->find($brindeId);
        $carrinhoId = $usuario ? Carrinho::resolverAbertoPara($usuario->id)->id : null;

        BrindeEvento::create([
            'tipo' => TipoBrindeEvento::Vista,
            'brinde_id' => $brindeId,
            'produto_brinde_id' => $brinde?->brinde_produto_id,
            'usuario_id' => $usuario?->id,
            'device_id' => $deviceId,
            'carrinho_id' => $carrinhoId,
        ]);
    }
}
