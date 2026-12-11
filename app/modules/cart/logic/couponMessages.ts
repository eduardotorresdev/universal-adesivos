/**
 * Mapa PT-BR dos códigos de erro de cupom → texto para o usuário. **Fonte única**:
 * usado tanto pelo 422 do fluxo logado (`POST /carrinhos/cupons`) quanto pelo
 * `cupom_erro` do preview do convidado (`POST /carrinhos/validacoes`). Puro e
 * testável. Os 7 códigos espelham `App\Services\Cupom\CupomResolver` (ver ADR 0010).
 */
const COUPON_MESSAGES: Record<string, string> = {
  CUPOM_NAO_ENCONTRADO: 'Cupom não encontrado. Confira o código e tente novamente.',
  CUPOM_INATIVO: 'Este cupom não está mais ativo.',
  CUPOM_EXPIRADO: 'Este cupom expirou.',
  CUPOM_ABAIXO_MINIMO: 'Seu pedido ainda não atingiu o valor mínimo deste cupom.',
  CUPOM_LIMITE_GLOBAL: 'Este cupom esgotou o número de usos.',
  CUPOM_LIMITE_CLIENTE: 'Você já atingiu o limite de usos deste cupom.',
  CUPOM_EXIGE_LOGIN: 'Faça login para usar este cupom.',
};

const FALLBACK = 'Não foi possível aplicar o cupom. Tente outro código.';

export function couponMessage(code?: string | null): string {
  return (code && COUPON_MESSAGES[code]) || FALLBACK;
}
