/**
 * `OrderPipeline` — cobre a lógica derivada de render (check nos concluídos,
 * subtítulo só no atual) e a correspondência posicional com `PIPELINE`
 * (modules/orders/logic/pipeline), que documenta a ordem canônica dos status.
 */
import React from 'react';
import { render } from '@testing-library/react-native';

import { OrderPipeline, pipelineSteps } from '@/components/ui/OrderPipeline';
import { PIPELINE } from '@/modules/orders/logic/pipeline';

jest.mock('@/components/ui/Icon', () => {
  const { Text: RNText } = require('react-native');
  return { Icon: ({ name }: { name: string }) => <RNText>{name}</RNText> };
});

describe('pipelineSteps × PIPELINE (alinhamento posicional)', () => {
  it('pipelineSteps_tem_a_mesma_ordem_e_identidade_do_PIPELINE_da_logic', () => {
    expect(pipelineSteps.map((s) => s.key)).toEqual(PIPELINE);
  });
});

describe('OrderPipeline — render', () => {
  it('passo_concluido_padroniza_icone_para_check_passo_atual_e_futuro_mantem_o_proprio', () => {
    const { getAllByText } = render(<OrderPipeline active={2} delivered={false} />);
    expect(getAllByText('check')).toHaveLength(2); // confirmado + em_separacao (concluídos)
    expect(getAllByText('package')).toHaveLength(1); // separado (atual)
    expect(getAllByText('truck')).toHaveLength(1); // entregue (futuro)
  });

  it('subtitulo_aparece_so_no_passo_atual', () => {
    const { getByText, queryByText } = render(<OrderPipeline active={2} delivered={false} />);
    expect(getByText('Pronto para envio')).toBeTruthy(); // desc do passo atual
    expect(queryByText('Recebemos seu pedido')).toBeNull(); // concluído não mostra desc
    expect(queryByText('Pedido a caminho de você')).toBeNull(); // futuro não mostra desc
  });

  it('pedido_entregue_padroniza_todos_os_passos_para_check', () => {
    const { getAllByText } = render(
      <OrderPipeline active={3} delivered times={{ 3: '22/06/2023 · 12:05' }} />,
    );
    expect(getAllByText('check')).toHaveLength(4);
  });

  it('pedido_entregue_mostra_subtitulo_so_no_passo_entregue', () => {
    const { getByText, queryByText } = render(
      <OrderPipeline active={3} delivered times={{ 3: '22/06/2023 · 12:05' }} />,
    );
    expect(getByText('22/06/2023 · 12:05')).toBeTruthy();
    expect(queryByText('Recebemos seu pedido')).toBeNull();
    expect(queryByText('Pronto para envio')).toBeNull();
  });
});
