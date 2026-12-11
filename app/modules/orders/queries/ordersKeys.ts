export const ordersKeys = {
  all: ['pedidos'] as const,
  list: ['pedidos', 'list'] as const,
  detail: (id: number) => ['pedidos', 'detail', id] as const,
};
