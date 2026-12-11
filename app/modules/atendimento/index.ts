export type { CanalAtendimento, CanalTipo } from './types';
export { waMeUrl, telUrl, mailtoUrl, canalUrl } from './logic/deepLinks';
export { getCanaisAtendimento } from './services/atendimento';
export { useCanaisAtendimento, atendimentoKeys } from './queries/canais';
