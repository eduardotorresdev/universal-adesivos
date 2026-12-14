<?php

namespace App\Services\Cupom;

use App\Enums\TipoCupom;
use App\Models\Cupom;
use App\Models\CupomUso;
use App\Models\Usuario;

/**
 * Fonte única de validação de cupom — reutilizada por aplicar no carrinho,
 * view do carrinho (auto-cura), validacoes e checkout. Ver ADR 0010.
 */
class CupomResolver
{
    /**
     * Normaliza, busca e valida o cupom contra o subtotal e a identidade dados.
     * Lança CupomInvalidoException (422, code distinto) em qualquer falha.
     */
    public function resolve(string $codigo, float $subtotal, ?Usuario $user): ResolvedCupom
    {
        $normalizado = self::normalizarCodigo($codigo);

        $cupom = Cupom::where('codigo', $normalizado)->first();

        if (! $cupom) {
            throw new CupomInvalidoException('CUPOM_NAO_ENCONTRADO', 'Cupom não encontrado.');
        }

        if (! $cupom->ativo) {
            throw new CupomInvalidoException('CUPOM_INATIVO', 'Cupom inativo.');
        }

        if ($cupom->validade !== null && $cupom->validade->toDateString() < today('America/Sao_Paulo')->toDateString()) {
            throw new CupomInvalidoException('CUPOM_EXPIRADO', 'Cupom expirado.');
        }

        if ($cupom->valor_minimo !== null && $subtotal < (float) $cupom->valor_minimo) {
            throw new CupomInvalidoException(
                'CUPOM_ABAIXO_MINIMO',
                'O pedido não atinge o valor mínimo exigido pelo cupom.',
            );
        }

        if ($cupom->usos_totais !== null) {
            $usosGlobais = CupomUso::where('cupom_id', $cupom->id)->count();
            if ($usosGlobais >= $cupom->usos_totais) {
                throw new CupomInvalidoException('CUPOM_LIMITE_GLOBAL', 'Cupom atingiu o limite de usos.');
            }
        }

        if ($cupom->usos_por_cliente !== null) {
            if (! $user) {
                throw new CupomInvalidoException('CUPOM_EXIGE_LOGIN', 'Faça login para usar este cupom.');
            }

            $usosCliente = CupomUso::where('cupom_id', $cupom->id)->where('usuario_id', $user->id)->count();
            if ($usosCliente >= $cupom->usos_por_cliente) {
                throw new CupomInvalidoException(
                    'CUPOM_LIMITE_CLIENTE',
                    'Você já atingiu o limite de usos deste cupom.',
                );
            }
        }

        return new ResolvedCupom($cupom, self::computeDesconto($cupom, $subtotal));
    }

    /**
     * Desconto (R$) que o cupom abate do subtotal. Puro — sem I/O.
     */
    public static function computeDesconto(Cupom $cupom, float $subtotal): float
    {
        return match ($cupom->tipo) {
            TipoCupom::Percent => round($subtotal * (float) $cupom->valor / 100, 2),
            TipoCupom::Fixed => min((float) $cupom->valor, $subtotal),
        };
    }

    public static function normalizarCodigo(string $codigo): string
    {
        return strtoupper(preg_replace('/\s+/', '', $codigo));
    }
}
