/** Pipeline de status do pedido — portado de `OrderPipeline` (screens-c.jsx). */
import React from 'react';
import { View } from 'react-native';
import { colors } from '@/theme';
import { Text } from './Text';
import { Icon } from './Icon';

// Passos do pipeline de pedido — labels/ícones são constantes de UI. `key`
// usa os mesmos valores de `PIPELINE` (modules/orders/logic/pipeline) — a
// correspondência entre os dois arrays é só posicional (índice `i`), então as
// chaves espelhadas servem de documentação viva e são cobertas em
// __tests__/OrderPipeline-test.tsx.
export const pipelineSteps = [
  // "confirmado" já nasce com icon:'check' — coincide com o padrão de passo
  // concluído (done → 'check', ver render abaixo), não depende dele.
  { key: 'confirmado', label: 'Pedido confirmado', icon: 'check', desc: 'Recebemos seu pedido' },
  { key: 'em_separacao', label: 'Em separação', icon: 'clock', desc: 'Estamos preparando seus itens' },
  { key: 'separado', label: 'Separado', icon: 'package', desc: 'Pronto para envio' },
  { key: 'entregue', label: 'Entregue', icon: 'truck', desc: 'Pedido a caminho de você' },
] as const;

export function OrderPipeline({
  active,
  delivered,
  times,
}: {
  active: number;
  delivered?: boolean;
  times?: Record<number, string>;
}) {
  return (
    <View>
      {pipelineSteps.map((step, i) => {
        const done = i < active || (delivered && i <= active);
        const current = i === active && !delivered;
        const reached = done || current;
        // Só o passo em que o pedido está agora (concluído ou não) ganha subtítulo —
        // passos já ultrapassados e os que ainda não chegaram ficam só com o label.
        const isCurrentStep = i === active;
        const isLast = i === pipelineSteps.length - 1;

        return (
          <View key={step.key} style={{ flexDirection: 'row', gap: 14 }}>
            {/* Coluna do indicador */}
            <View style={{ alignItems: 'center' }}>
              <View
                style={{
                  width: 30,
                  height: 30,
                  borderRadius: 15,
                  alignItems: 'center',
                  justifyContent: 'center',
                  backgroundColor: reached ? colors.primary : colors.surface,
                  borderWidth: reached ? 0 : 1.5,
                  borderColor: colors.border,
                  ...(current
                    ? {
                        shadowColor: colors.primary,
                        shadowOpacity: 0.25,
                        shadowRadius: 5,
                        shadowOffset: { width: 0, height: 0 },
                      }
                    : null),
                }}
              >
                <Icon
                  // Passo já concluído padroniza pro check (igual "Pedido confirmado");
                  // o passo atual e os ainda não alcançados mantêm o ícone próprio.
                  name={done ? 'check' : step.icon}
                  size={16}
                  color={reached ? '#fff' : colors.fgSubtle}
                />
              </View>
              {!isLast ? (
                <View
                  style={{
                    width: 2.5,
                    flex: 1,
                    minHeight: 30,
                    borderRadius: 2,
                    backgroundColor: done ? colors.primary : colors.border,
                  }}
                />
              ) : null}
            </View>

            {/* Texto */}
            <View style={{ flex: 1, paddingTop: 4, paddingBottom: isLast ? 0 : 14 }}>
              <Text size="base" weight={reached ? 'bold' : 'medium'} color={reached ? colors.fg : colors.fgMuted}>
                {step.label}
              </Text>
              {isCurrentStep ? (
                <Text size="xs" color={colors.fgMuted} style={{ marginTop: 2 }}>
                  {times?.[i] ?? step.desc}
                </Text>
              ) : null}
            </View>
          </View>
        );
      })}
    </View>
  );
}

export default OrderPipeline;
