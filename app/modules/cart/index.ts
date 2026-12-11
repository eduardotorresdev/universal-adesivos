/**
 * API pública do módulo carrinho: a logic `useCart` (presenters) e os helpers de
 * merge no login (consumidos por `hooks/useAuth`). Services/queries são internos.
 */
export { useCart } from './logic/useCart';
export type { ReplaceCartLine } from './logic/useCart';
export { bufferToSyncItens } from './logic/mapper';
export { couponMessage } from './logic/couponMessages';
export { cartKeys } from './queries/cartKeys';
export { syncCart } from './services/cart';
export type { AddToCartInput, CartBrindeView, CartCupom, CartLineView, CartTotais, CartView } from './types';
