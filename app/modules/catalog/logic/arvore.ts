/**
 * Navegação Tipo › Marca › Modelo (ADR 0022) — funções puras.
 *
 * A seleção continua sendo o `filtros` do catálogo (`tipo_produto`, `marca_moto`,
 * `modelo_moto`, mais os planos cilindrada/ano/…): a árvore só dá ids, contagens e a
 * listagem exata por nó. Sem árvore (servidor antigo) nada aqui é usado.
 */
import type { ArvoreMarca, ArvoreModelo, ArvoreTipo } from '@/types/catalog';
import type { FiltrosDraft } from './filtros';

export const MARCA = 'marca_moto';
export const MODELO = 'modelo_moto';
const TIPO = 'tipo_produto';
const CAMINHO = [TIPO, MARCA, MODELO];

const um = (f: FiltrosDraft, k: string) => (f[k]?.length === 1 ? f[k][0] : undefined);

export type Caminho = { tipo?: ArvoreTipo; marca?: ArvoreMarca; modelo?: ArvoreModelo };

/** Nós do caminho selecionado. Seleção múltipla/inconsistente com a árvore → trecho ausente. */
export function caminhoDe(filtros: FiltrosDraft, arvore: ArvoreTipo[] | null | undefined): Caminho {
  const tipo = arvore?.find((t) => t.slug === um(filtros, TIPO));
  const marca = tipo?.marcas.find((m) => m.slug === um(filtros, MARCA));
  const modelo = marca?.modelos.find((m) => m.slug === um(filtros, MODELO));
  return { tipo, marca, modelo };
}

/** Escolhe (ou limpa, com `null`) a marca: o modelo anterior deixa de valer. */
export function escolherMarca(filtros: FiltrosDraft, slug: string | null): FiltrosDraft {
  const { [MARCA]: _m, [MODELO]: _o, ...resto } = filtros;
  return slug ? { ...resto, [MARCA]: [slug] } : resto;
}

export function escolherModelo(filtros: FiltrosDraft, slug: string | null): FiltrosDraft {
  const { [MODELO]: _o, ...resto } = filtros;
  return slug ? { ...resto, [MODELO]: [slug] } : resto;
}

/** Trocar de tipo zera marca/modelo (a marca pode nem existir no novo tipo). */
export function semMarcaEModelo(filtros: FiltrosDraft): FiltrosDraft {
  const { [MARCA]: _m, [MODELO]: _o, ...resto } = filtros;
  return resto;
}

export type Listagem =
  | { kind: 'no'; id: number; tipoId?: number }
  | { kind: 'filtros' };

/**
 * Como listar: por nó da árvore (contagem exata, regra "modelo só nos modelos") quando
 * o usuário navegou só pela árvore; pelos filtros legados (que combinam cilindrada, ano,
 * ordenação) em qualquer outro caso, inclusive sem árvore.
 */
export function listagemDe(
  filtros: FiltrosDraft,
  arvore: ArvoreTipo[] | null | undefined,
  opts: { lancamentos?: boolean } = {},
): Listagem {
  const { tipo, marca, modelo } = caminhoDe(filtros, arvore);
  const planos = Object.entries(filtros).some(([k, v]) => !CAMINHO.includes(k) && v.length > 0);
  const caminhoCompleto = CAMINHO.every((k) => !filtros[k]?.length || um(filtros, k)) && (!filtros[MARCA]?.length || !!marca) && (!filtros[MODELO]?.length || !!modelo);
  if (!tipo || planos || opts.lancamentos || !caminhoCompleto) return { kind: 'filtros' };
  if (modelo || marca) return { kind: 'no', id: (modelo ?? marca)!.id, tipoId: tipo.id };
  return { kind: 'no', id: tipo.id };
}
