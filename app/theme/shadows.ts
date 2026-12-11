/**
 * Sombras — portado de `ua.css` para o modelo do React Native.
 *   --ua-sh-card: 0 1px 3px  rgba(0,0,0,.06)
 *   --ua-sh-pop:  0 4px 20px rgba(0,0,0,.12)
 *   --ua-sh-up:   0 -2px 12px rgba(0,0,0,.06)
 */
import { ViewStyle } from 'react-native';

export const shadows = {
  card: {
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.06,
    shadowRadius: 3,
    elevation: 2,
  } as ViewStyle,
  pop: {
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.12,
    shadowRadius: 20,
    elevation: 8,
  } as ViewStyle,
  up: {
    shadowColor: '#000',
    shadowOffset: { width: 0, height: -2 },
    shadowOpacity: 0.06,
    shadowRadius: 12,
    elevation: 8,
  } as ViewStyle,
} as const;

export type ShadowToken = keyof typeof shadows;
