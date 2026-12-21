<?php

return [
    /*
     * Trava "cadastro com aprovação antes do preço": ligada, visitante e cliente não aprovado não recebem
     * preço (API e site) nem compram. Desligada (padrão), tudo como antes. Ordem e como ligar: docs/deploy-prod.md.
     */
    'preco' => (bool) env('APROVACAO_PRECO', false),
];
