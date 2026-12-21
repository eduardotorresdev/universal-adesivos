import type { LoginSocialInput } from '@/types/auth';

/**
 * Login social com e-mail sem Cliente (cadastro_necessario): a credencial do provedor fica só na memória
 * até o cadastro da loja usá-la (nunca em params de rota nem no storage). O token vence rápido (Apple ~10 min).
 */
export type IdentidadeSocial = LoginSocialInput & { email: string; nome: string };

let pendente: IdentidadeSocial | null = null;

export function guardarIdentidadeSocial(identidade: IdentidadeSocial | null) {
  pendente = identidade;
}

export function identidadeSocialPendente() {
  return pendente;
}
