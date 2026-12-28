<?php

namespace App\Services\Campanha;

use App\Enums\AlvoModoCampanha;
use App\Models\Campanha;
use App\Models\DeviceToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Aparelhos que recebem uma campanha no canal "notificações no app" (#102, ADR 0023).
 * Uma query só alimenta a contagem da confirmação, o envio e os testes.
 */
class CampanhaPublico
{
    public static function query(Campanha $campanha): Builder
    {
        $query = DeviceToken::query()->select('device_tokens.*');

        match ($campanha->alvo_modo) {
            AlvoModoCampanha::Global => null,
            // Aparelho sem login nunca entra por segmento.
            AlvoModoCampanha::Segmento => $query->whereIn(
                'device_tokens.usuario_id',
                self::membrosDeSegmentoAtivo()->whereIn('segmentos.id', $campanha->alvo_segmentos ?? [])
            ),
            // Sem login, ou fora de qualquer segmento ativo (quem só está em inativo conta como fora).
            AlvoModoCampanha::ForaDeSegmento => $query->where(fn ($q) => $q
                ->whereNull('device_tokens.usuario_id')
                ->orWhereNotIn('device_tokens.usuario_id', self::membrosDeSegmentoAtivo())),
        };

        return self::comAceite($query);
    }

    /** Aparelhos de um Cliente (envio de teste). */
    public static function doCliente(int $usuarioId): Builder
    {
        return self::comAceite(DeviceToken::query()->where('device_tokens.usuario_id', $usuarioId));
    }

    public static function recebeOfertas(int $deviceTokenId): bool
    {
        return self::comAceite(DeviceToken::query()->where('device_tokens.id', $deviceTokenId))->exists();
    }

    /** Segmento inativo ou apagado não conta (ADR 0015). */
    private static function membrosDeSegmentoAtivo()
    {
        return DB::table('segmento_usuario')
            ->join('segmentos', 'segmentos.id', '=', 'segmento_usuario.segmento_id')
            ->where('segmentos.ativo', true)
            ->whereNull('segmentos.deleted_at')
            ->select('segmento_usuario.usuario_id');
    }

    /** Só aparelho que aceitou ofertas, e fora quem tem como ÚLTIMO consentimento de `notificacoes` um optout (MySQL 5.7: sem window function). */
    private static function comAceite(Builder $query): Builder
    {
        return $query->whereNotNull('device_tokens.aceite_ofertas_em')->whereNotExists(fn ($q) => $q
            ->from('consentimentos as c')
            ->whereColumn('c.usuario_id', 'device_tokens.usuario_id')
            ->where('c.canal', 'notificacoes')
            ->where('c.acao', 'optout')
            ->whereRaw("c.id = (select max(c2.id) from consentimentos c2 where c2.usuario_id = c.usuario_id and c2.canal = 'notificacoes')"));
    }
}
