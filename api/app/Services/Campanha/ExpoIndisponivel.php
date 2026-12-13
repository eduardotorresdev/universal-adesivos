<?php

namespace App\Services\Campanha;

use RuntimeException;

/** A Expo não aceitou o lote (timeout, 429, 5xx...): nada foi entregue, dá para tentar de novo. */
class ExpoIndisponivel extends RuntimeException
{
}
