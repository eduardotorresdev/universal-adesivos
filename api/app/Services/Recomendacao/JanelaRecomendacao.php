<?php

namespace App\Services\Recomendacao;

use App\Models\RecomendacaoEvento;
use Illuminate\Database\Eloquent\Builder;

/**
 * Escopo de janela para rotação/supressão/conversão (ADR 0012 §6-7):
 * logado = carrinho_id (carrinho aberto atual; checkout/limpar cria carrinho
 * novo → reset natural); convidado = device_id + dia-calendário.
 */
class JanelaRecomendacao
{
    private function __construct(
        public readonly ?int $carrinhoId,
        public readonly ?string $deviceId,
        private readonly string $chave,
    ) {
    }

    public static function paraCarrinho(int $carrinhoId): self
    {
        return new self($carrinhoId, null, "carrinho:{$carrinhoId}");
    }

    public static function paraConvidado(?string $deviceId): self
    {
        return new self(null, $deviceId, 'device:'.($deviceId ?? 'anon').':'.today()->toDateString());
    }

    /**
     * Seed determinístico da rotação: cart_ids ordenados + janela_key.
     * Mesmo carrinho/janela e mesmos itens → mesmo seed → mesma ordem.
     */
    public function seedPara(array $produtoIds): string
    {
        $ordenados = collect($produtoIds)
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->implode(',');

        return sha1($ordenados.'|'.$this->chave);
    }

    public function eventosQuery(): Builder
    {
        if ($this->carrinhoId !== null) {
            return RecomendacaoEvento::query()->where('carrinho_id', $this->carrinhoId);
        }

        return RecomendacaoEvento::query()
            ->where('device_id', $this->deviceId)
            ->whereDate('created_at', today());
    }
}
