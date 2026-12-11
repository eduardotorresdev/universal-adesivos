/**
 * Lógica pura da confirmação "Excluir conta" (issue #167). Sem senha — quem entra só
 * com Google pode não ter uma —, então a confirmação é digitar a palavra abaixo,
 * a mesma da página do site (#154). Ignora espaços nas pontas e caixa.
 */
export const CONFIRMACAO_EXCLUSAO = 'EXCLUIR';

export function isConfirmacaoExclusaoValida(texto: string): boolean {
  return texto.trim().toUpperCase() === CONFIRMACAO_EXCLUSAO;
}

/** O que a exclusão apaga e o que fica guardado — exibido antes de confirmar. */
export const EXCLUSAO_APAGADO = [
  'Seus dados pessoais, contato e endereço',
  'Carrinho, favoritos e notificações',
  'O acesso com e-mail/senha e com Google, em todos os aparelhos',
];

export const EXCLUSAO_MANTIDO = [
  'Seus pedidos, sem seu nome, telefone e observações, pelo prazo exigido pela legislação fiscal',
  'O registro dos consentimentos que você deu, exigido pela LGPD',
];
