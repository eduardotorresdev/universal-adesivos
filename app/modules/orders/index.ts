/**
 * API pública do módulo pedidos: as logic (presenters) e `ordersKeys`, consumida
 * por `hooks/useAuth` e `modules/checkout` para invalidar/limpar a lista no
 * login/logout e após criar um pedido (espelha `modules/cart`).
 */
export { useOrdersList } from './logic/useOrdersList';
export { useOrdersEmAndamento } from './logic/useOrdersEmAndamento';
export { useOrderDetail } from './logic/useOrderDetail';
export { useRepeatOrder } from './logic/useRepeatOrder';
export { ordersKeys } from './queries/ordersKeys';
export type { OrderCardView, OrderDetailItemView, OrderDetailView } from './logic/mapPedido';
export type { PipelineView } from './logic/pipeline';
export type { RepeatCartActions, RepeatOrderResult } from './logic/useRepeatOrder';
