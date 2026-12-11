import { useKeyboardState } from 'react-native-keyboard-controller';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

/**
 * Respiro inferior de um rodapé fixo: o inset da barra de gestos/home indicator,
 * zerado enquanto o teclado está aberto (aí o rodapé encosta no teclado, que já
 * cobre essa área — senão sobra uma faixa vazia entre os dois).
 *
 * O estado do teclado vem do `react-native-keyboard-controller`, o mesmo que move
 * as telas (`KeyboardAvoidingView`): uma fonte só, para o inset não ficar zerado
 * com o teclado já fechado e o botão do rodapé sumir atrás da barra de navegação.
 */
export function useFooterInset(): number {
  const { bottom } = useSafeAreaInsets();
  const keyboardVisible = useKeyboardState((state) => state.isVisible);
  return keyboardVisible ? 0 : bottom;
}
