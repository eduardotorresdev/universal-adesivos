<?php

/**
 * /mais-vendidos apontava para ProdutosController::maisVendidos, que nunca
 * existiu — respondia 500 em produção. A rota saiu; nenhuma rota do site pode
 * apontar para um método inexistente.
 */
it('toda rota web aponta para um método de controller existente', function () {
    $quebradas = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn ($rota) => is_string($rota->getAction('uses')) && str_contains($rota->getAction('uses'), '@'))
        ->reject(function ($rota) {
            [$classe, $metodo] = explode('@', $rota->getAction('uses'));

            return method_exists($classe, $metodo);
        })
        ->map(fn ($rota) => $rota->uri().' -> '.$rota->getAction('uses'))
        ->values()
        ->all();

    expect($quebradas)->toBe([]);
});
