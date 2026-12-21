<?php

namespace App\Support;

use App\Models\Usuario;

/**
 * Quem vê preço (e compra) com a trava `aprovacao.preco` ligada: admin e cliente aprovado. Desligada, todos.
 * `VisibilidadePreco` define o visitante da request; o JSON dos preços (`QuantidadeProduto`) e a ordenação por
 * preço consultam `oculto()`. Fora de request (fila, comando, e-mail interno) nada é ocultado.
 */
final class Preco
{
    private static bool $oculto = false;

    public static function vePreco(?Usuario $usuario): bool
    {
        return ! config('aprovacao.preco')
            || ($usuario && ((int) $usuario->tipo_id === Usuario::TIPO_ADMIN || $usuario->aprovacao === Usuario::APROVACAO_APROVADO));
    }

    public static function ocultarPara(?Usuario $usuario): void
    {
        self::$oculto = ! self::vePreco($usuario);
    }

    public static function mostrar(): void
    {
        self::$oculto = false;
    }

    public static function oculto(): bool
    {
        return self::$oculto;
    }
}
