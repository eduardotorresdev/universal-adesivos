<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Produtos com `oculto_ios` não existem para o app do iPhone (o site e o Android mostram tudo).
 * `CatalogoDoIphone` liga o corte pelo User-Agent da request; o escopo global de `Produto` aplica.
 * Fora de request da API (site, CMS no navegador, fila, comando) nada é filtrado.
 */
final class CatalogoIos
{
    private static bool $ativo = false;

    public static function detectar(?string $userAgent): void
    {
        // App no iPhone/iPad: `UniversalAdesivos/10 CFNetwork/… Darwin/…`. Safari manda `Mozilla/…`, Android `okhttp/…`.
        self::$ativo = str_starts_with((string) $userAgent, 'UniversalAdesivos/') && str_contains((string) $userAgent, 'CFNetwork');
    }

    public static function limpar(): void
    {
        self::$ativo = false;
    }

    public static function ativo(): bool
    {
        return self::$ativo;
    }

    /**
     * Dos ids dados, os escondidos nesta request (vazio fora do app do iPhone).
     *
     * @return array<int>
     */
    public static function ocultosEntre(iterable $ids): array
    {
        if (! self::$ativo) {
            return [];
        }

        return DB::table('produtos')->where('oculto_ios', true)->whereIn('id', collect($ids)->filter()->unique()->values())
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Histórico: o item do pedido fica (título e preço), sem a foto do produto escondido. */
    public static function semFotosOcultas(iterable $itens): void
    {
        $itens = collect($itens);
        $ocultos = self::ocultosEntre($itens->pluck('original_id'));
        $itens->whereIn('original_id', $ocultos)->each(fn ($item) => $item->setRelation('Fotos', null));
    }
}
