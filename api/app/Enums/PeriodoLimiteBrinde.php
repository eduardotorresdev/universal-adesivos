<?php

namespace App\Enums;

/** Janela do `limite_por_cliente` (#154): a vida toda ou o mês corrente (calendário de Brasília). */
enum PeriodoLimiteBrinde: string
{
    case Sempre = 'sempre';
    case Mes = 'mes';
}
