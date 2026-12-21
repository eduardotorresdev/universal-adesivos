import { useSyncExternalStore } from 'react';

/**
 * Cadastro com aprovação antes do preço: a API diz em toda resposta (`X-Preco-Visivel`) se o preço sai
 * para quem pediu (trava ligada + visitante/pendente = 0). Daqui saem a franja de cadastro, o preço e o
 * "Adicionar". Sem o header (servidor antigo), nada muda: preço visível.
 */
let visivel = true;
const ouvintes = new Set<() => void>();

export function getPrecoVisivel() {
  return visivel;
}

export function setPrecoVisivel(v: boolean) {
  if (v === visivel) return;
  visivel = v;
  ouvintes.forEach((f) => f());
}

/** Lê o header de uma resposta da API (axios devolve os nomes em minúsculas). */
export function lerHeaderPreco(headers: unknown) {
  const h = (headers as Record<string, unknown> | undefined)?.['x-preco-visivel'];
  if (h === '0' || h === '1') setPrecoVisivel(h === '1');
}

export function onPrecoVisivelChange(f: () => void) {
  ouvintes.add(f);
  return () => {
    ouvintes.delete(f);
  };
}

export function usePrecoVisivel() {
  return useSyncExternalStore(onPrecoVisivelChange, getPrecoVisivel, getPrecoVisivel);
}
