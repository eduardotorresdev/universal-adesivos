/**
 * Chaves React Query do carrinho. `scope` separa o carrinho do **convidado**
 * (buffer local) do carrinho do **Cliente** (servidor) — ao logar/deslogar a key
 * muda e o React Query troca a fonte sozinho. O prefixo comum `['carrinho']`
 * permite invalidar/remover ambos de uma vez (ver `hooks/useAuth`).
 */
export const cartKeys = {
  all: ['carrinho'] as const,
  scope: (authed: boolean) => ['carrinho', authed ? 'me' : 'guest'] as const,
};
