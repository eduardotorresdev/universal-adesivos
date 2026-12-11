/**
 * Builders puros de deep link por canal de atendimento. O `destino` já vem
 * normalizado do backend (WhatsApp/telefone só dígitos com DDI; e-mail é o
 * próprio endereço) — aqui só montamos o esquema de URL.
 */
import { CanalAtendimento, CanalTipo } from '../types';

export function waMeUrl(destino: string): string {
  return `https://wa.me/${destino}`;
}

export function telUrl(destino: string): string {
  return `tel:${destino}`;
}

export function mailtoUrl(destino: string): string {
  return `mailto:${destino}`;
}

const BUILDERS: Record<CanalTipo, (destino: string) => string> = {
  whatsapp: waMeUrl,
  telefone: telUrl,
  email: mailtoUrl,
};

/** URL de deep link do canal (null se o tipo for desconhecido). */
export function canalUrl(canal: Pick<CanalAtendimento, 'tipo' | 'destino'>): string | null {
  const builder = BUILDERS[canal.tipo];
  return builder ? builder(canal.destino) : null;
}
