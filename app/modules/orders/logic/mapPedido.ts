import type { VariacaoLinha } from '@/lib/variacoes';
import type { ImageSourcePropType } from 'react-native';

import type { Product } from '@/mocks/products';
import { brl } from '@/mocks/products';
import type { Foto } from '@/types/catalog';
import type { ApiPedidoDetalhe, ApiPedidoItem, ApiPedidoResumo } from '../types';
import { formatShortDate } from './format';
import { derivePipeline, toneFromStatus, type PipelineView } from './pipeline';

export type OrderCardView = {
  id: number;
  statusLabel: string;
  tone: ReturnType<typeof toneFromStatus>;
  date: string;
  thumbs: Array<ImageSourcePropType | undefined>;
  count: number;
  total: number;
};

export type OrderDetailItemView = {
  id: number;
  product: Product;
  qty: number;
  pkgIndex: number;
  brinde: boolean;
  /** Variações congeladas no pedido (#180). */
  variacoes: VariacaoLinha[] | null;
};

export type OrderDetailView = {
  id: number;
  items: OrderDetailItemView[];
  resumo: {
    numero: string;
    realizadoEm: string;
    entregue: string;
    economia: string | null;
    /** Só quando houve cupom: subtotal + linha do cupom antes do total. */
    subtotal: string | null;
    cupom: { label: string; valor: string } | null;
    total: string;
  };
  pipeline: PipelineView;
};

function fotoSource(foto?: Foto | null): ImageSourcePropType | undefined {
  const uri = foto?.thumb_url ?? foto?.url;
  return uri ? { uri } : undefined;
}

/** Total cobrado (com cupom); `valor` é o subtotal antes do desconto. */
function totalCobrado(p: ApiPedidoResumo): number {
  return p.total ?? p.valor;
}

function descontoCupom(p: ApiPedidoResumo): number {
  return Number(p.desconto ?? 0) || 0;
}

export function mapResumoToCard(p: ApiPedidoResumo, refYear: number): OrderCardView {
  return {
    id: p.id,
    statusLabel: p.status_label,
    tone: toneFromStatus(p.status),
    date: formatShortDate(p.created_at, refYear),
    thumbs: (p.produtos ?? []).slice(0, 3).map((item) => fotoSource(item.fotos)),
    // Linhas distintas, igual ao detalhe ("N itens") e ao carrinho — não `volumes`
    // (soma das quantidades), que fazia o mesmo pedido mostrar 126 aqui e 15 no detalhe.
    count: (p.produtos ?? []).length,
    total: totalCobrado(p),
  };
}

function mapItemToReviewRowProps(item: ApiPedidoItem): OrderDetailItemView {
  // Preço unitário congelado: vem direto da embalagem gravada no pedido (não do
  // catálogo vivo). Fallback divide o total só se a relação vier ausente.
  const unitPrice = item.quantidades?.price ?? (item.quantidade > 0 ? item.price / item.quantidade : item.price);

  const product: Product = {
    id: item.id,
    title: item.title,
    tag: item.categoria?.title ?? '',
    img: fotoSource(item.fotos),
    pkgs: [{ id: item.quantidades?.id, label: item.quantidades?.label ?? '', price: unitPrice }],
  };

  return { id: item.id, product, qty: item.quantidade, pkgIndex: 0, brinde: item.brinde === true, variacoes: item.variacoes ?? null };
}

export function mapDetalhe(p: ApiPedidoDetalhe, refYear: number): OrderDetailView {
  const desconto = descontoCupom(p);
  const entregueEvento = p.status_eventos.find((e) => e.para === 'entregue');

  return {
    id: p.id,
    items: p.produtos.map(mapItemToReviewRowProps),
    resumo: {
      numero: `#${p.id}`,
      realizadoEm: formatShortDate(p.created_at, refYear),
      entregue: entregueEvento ? formatShortDate(entregueEvento.created_at, refYear) : '—',
      economia: p.economia > 0 ? `−R$ ${brl(p.economia)}` : null,
      subtotal: desconto > 0 ? `R$ ${brl(p.valor)}` : null,
      cupom:
        desconto > 0
          ? { label: p.cupom_codigo ? `Cupom ${p.cupom_codigo}` : 'Cupom', valor: `−R$ ${brl(desconto)}` }
          : null,
      total: `R$ ${brl(totalCobrado(p))}`,
    },
    pipeline: derivePipeline(p.status, p.status_eventos, refYear),
  };
}
