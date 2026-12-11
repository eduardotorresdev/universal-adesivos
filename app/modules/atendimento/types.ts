export type CanalTipo = 'whatsapp' | 'telefone' | 'email';

export type CanalAtendimento = {
  tipo: CanalTipo;
  label: string;
  /** Valor exibido (com máscara/formatação). */
  valor: string;
  /** Valor normalizado para o deep link (dígitos com DDI, ou o próprio e-mail). */
  destino: string;
  badge?: string | null;
};
