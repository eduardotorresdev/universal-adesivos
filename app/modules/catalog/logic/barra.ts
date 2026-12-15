/**
 * Barra Marca › Modelo › Ano (categorização v2, ADR 0022) — funções puras.
 *
 * A seleção continua sendo o `filtros` do catálogo; a barra só troca um nível e limpa os de baixo. As abas e as
 * contagens vêm de `GET /api/categorias/barras`, na mesma regra da listagem por filtros.
 */
import type { FiltrosDraft } from './filtros';

/** Facetas da barra (fora do drawer de filtros), na ordem dos níveis. */
export const BARRA = ['marca_moto', 'modelo_moto', 'ano'] as const;

/** O que depende de cada nível (CategoriaArvoreService::FACETAS): trocar a marca limpa modelo, cilindrada e ano. */
const ABAIXO: Record<string, string[]> = {
  marca_moto: ['modelo_moto', 'cilindrada', 'ano'],
  modelo_moto: ['cilindrada', 'ano'],
  ano: [],
};

/** Escolhe (ou limpa, com `null` = "Todas/Todos") um nível da barra. */
export function escolherNaBarra(filtros: FiltrosDraft, faceta: string, slug: string | null): FiltrosDraft {
  const resto = { ...filtros };
  for (const k of [faceta, ...(ABAIXO[faceta] ?? [])]) delete resto[k];
  return slug ? { ...resto, [faceta]: [slug] } : resto;
}

/** Trocar de tipo zera a barra (a marca pode nem existir no novo tipo). */
export function semBarra(filtros: FiltrosDraft): FiltrosDraft {
  return escolherNaBarra(filtros, 'marca_moto', null);
}

export const daBarra = (faceta: string) => (BARRA as readonly string[]).includes(faceta);

/**
 * Quantas opções estão marcadas fora das barras (o badge do botão Filtros): marca, modelo e ano estão na barra, e um
 * tipo só está na barra de categorias. Vários tipos (escolhidos no drawer) contam.
 */
export function contarFiltrosDoDrawer(filtros: FiltrosDraft): number {
  return Object.entries(filtros).reduce((n, [f, v]) => n + (daBarra(f) || (f === 'tipo_produto' && v.length === 1) ? 0 : v.length), 0);
}
