/**
 * `useBrindeVista` — telemetria de vista do brinde (ADR 0011, funil #95). Fino,
 * espelha a parte de impressão de `useRecommendations`: device_id (guest+logado),
 * e `reportView(brindeId)` deduplicado por assinatura de carrinho. A barra dispara
 * `vista(proximo.brindeId)`, a linha ganha dispara `vista(ganho.brindeId)`.
 *
 * O dedupe é **compartilhado entre telas** (carrinho ↔ revisão renderizam a mesma
 * linha ganha): o `Set` de vistos mora em escopo de módulo, chaveado pela
 * assinatura da cesta — trocou de carrinho, reseta; mesma cesta em telas
 * diferentes, uma só vista por `brinde_id`. `disparo`/`servida` são derivados
 * server-side; o app só registra a impressão.
 */
import { useCallback, useEffect, useState } from 'react';

import { getDeviceId } from '@/lib/deviceId';
import { postBrindeImpressao } from '../services/brinde';

// Dedupe de vista por janela de carrinho, compartilhado entre instâncias do hook
// (as duas telas). Guarda só a assinatura corrente — trocar de cesta descarta a
// anterior (sem acúmulo eterno).
let dedupeSignature: string | null = null;
let dedupeSeen = new Set<number>();

/** Marca `brindeId` como visto na janela `signature`; `false` se já contado. */
function markVista(signature: string, brindeId: number): boolean {
  if (signature !== dedupeSignature) {
    dedupeSignature = signature;
    dedupeSeen = new Set();
  }
  if (dedupeSeen.has(brindeId)) return false;
  dedupeSeen.add(brindeId);
  return true;
}

/** Reset do dedupe compartilhado — só p/ isolar testes. */
export function __resetBrindeVista(): void {
  dedupeSignature = null;
  dedupeSeen = new Set();
}

export function useBrindeVista(signature: string) {
  const [deviceId, setDeviceId] = useState<string>();

  useEffect(() => {
    let alive = true;
    getDeviceId().then((id) => {
      if (alive) setDeviceId(id);
    });
    return () => {
      alive = false;
    };
  }, []);

  const reportView = useCallback(
    (brindeId: number) => {
      // Espera o device_id resolver antes de contar a vista: o efeito da tela
      // dispara já na montagem (o brinde vem do cache, não gated pelo device_id),
      // então sem esta guarda a 1ª (e única, por dedupe) impressão iria sem
      // device_id. Como `reportView` troca quando o device_id chega, o efeito
      // re-dispara e a vista sai com a atribuição correta.
      if (deviceId === undefined) return;
      if (!markVista(signature, brindeId)) return;
      postBrindeImpressao({ brinde_id: brindeId, device_id: deviceId });
    },
    [signature, deviceId],
  );

  return { reportView };
}
