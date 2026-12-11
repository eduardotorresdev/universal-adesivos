/**
 * Links legais exibidos em Minha conta (também para convidado): as lojas exigem
 * acesso à Política de Privacidade dentro do app. As páginas vivem no site
 * (Laravel, mesma origem da API) e abrem no navegador in-app.
 */
import { baseURL } from '@/services/api';
import { IconName } from '@/components/ui/icons';

export type LegalDoc = 'privacidade' | 'termos';

export type LegalLink = {
  doc: LegalDoc;
  label: string;
  descricao: string;
  icon: IconName;
};

export const LEGAL_LINKS: LegalLink[] = [
  { doc: 'privacidade', label: 'Política de privacidade', descricao: 'Como tratamos seus dados', icon: 'lock' },
  { doc: 'termos', label: 'Termos de uso', descricao: 'Regras de uso da loja', icon: 'fileText' },
];

/** URL pública do documento no site (`/privacidade`, `/termos`). */
export function legalUrl(doc: LegalDoc, base: string = baseURL): string {
  return `${base.replace(/\/+$/, '')}/${doc}`;
}
