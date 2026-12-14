import React from 'react';
import { StyleSheet } from 'react-native';
import { render, fireEvent } from '@testing-library/react-native';
import { FilterChip } from '@/components/ui/Filters';

describe('FilterChip', () => {
  // #93: no web hitSlop não vale; o alvo vem do próprio tamanho do Pressable.
  it('alvo de toque de 44 px sem hitSlop, com o layout ainda de 38 px', () => {
    const onPress = jest.fn();
    const { getByRole } = render(<FilterChip label="Honda" onPress={onPress} />);
    const alvo = getByRole('button');
    const estilo = StyleSheet.flatten(alvo.props.style);
    const visual = StyleSheet.flatten(alvo.children[0].props.style);

    expect(alvo.props.hitSlop).toBeUndefined();
    expect(visual.height + 2 * estilo.paddingVertical).toBeGreaterThanOrEqual(44);
    expect(visual.height + 2 * (estilo.paddingVertical + estilo.marginVertical)).toBe(38);

    fireEvent.press(alvo);
    expect(onPress).toHaveBeenCalled();
  });
});
