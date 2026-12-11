/** Monta o body de `POST /api/carrinhos/recomendacoes` a partir dos ids do carrinho. */
export function buildConsultaPayload(
  produtoIds: number[],
  deviceId: string,
): { produtos: { id: number }[]; device_id: string } {
  return {
    produtos: produtoIds.map((id) => ({ id })),
    device_id: deviceId,
  };
}
