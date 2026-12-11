/**
 * Feedback tátil + diálogos de confirmação.
 * O expo-haptics é carregado via require lazy com try/catch — se o módulo não
 * estiver disponível (ex.: Metro não reiniciado), cai no Vibration do RN e nunca
 * quebra a renderização.
 */
import { Alert, Vibration } from 'react-native';

type HapticsModule = typeof import('expo-haptics');
let Haptics: HapticsModule | null | undefined;

function getHaptics(): HapticsModule | null {
  if (Haptics === undefined) {
    try {
      Haptics = require('expo-haptics') as HapticsModule;
    } catch {
      Haptics = null;
    }
  }
  return Haptics;
}

export function hapticLight() {
  const H = getHaptics();
  if (H) H.impactAsync(H.ImpactFeedbackStyle.Light).catch(() => {});
  else Vibration.vibrate(10);
}

export function hapticMedium() {
  const H = getHaptics();
  if (H) H.impactAsync(H.ImpactFeedbackStyle.Medium).catch(() => {});
  else Vibration.vibrate(15);
}

export function hapticSuccess() {
  const H = getHaptics();
  if (H) H.notificationAsync(H.NotificationFeedbackType.Success).catch(() => {});
  else Vibration.vibrate(20);
}

export function hapticWarning() {
  const H = getHaptics();
  if (H) H.notificationAsync(H.NotificationFeedbackType.Warning).catch(() => {});
  else Vibration.vibrate(25);
}

/** Confirma remoção do item do carrinho (ao apertar "-" com quantidade 1). */
export function confirmRemoveFromCart(onConfirm: () => void) {
  hapticWarning();
  Alert.alert('Remover do carrinho?', 'Este item será removido do carrinho.', [
    { text: 'Cancelar', style: 'cancel' },
    { text: 'Remover', style: 'destructive', onPress: onConfirm },
  ]);
}

/** Confirma a remoção de um produto dos favoritos. */
export function confirmRemoveFromFavorites(onConfirm: () => void) {
  hapticWarning();
  Alert.alert('Remover dos favoritos?', 'Este produto será removido dos seus favoritos.', [
    { text: 'Cancelar', style: 'cancel' },
    { text: 'Remover', style: 'destructive', onPress: onConfirm },
  ]);
}

/** Confirma limpeza total do carrinho. */
export function confirmClearCart(onConfirm: () => void) {
  hapticWarning();
  Alert.alert('Limpar o carrinho?', 'Todos os itens serão removidos do carrinho.', [
    { text: 'Cancelar', style: 'cancel' },
    { text: 'Limpar', style: 'destructive', onPress: onConfirm },
  ]);
}

/** Confirma troca de embalagem que reinicia a quantidade para 1. */
export function confirmPkgChangeResetQty(onConfirm: () => void) {
  hapticWarning();
  Alert.alert(
    'Trocar tipo de quantidade?',
    'Este item já está no carrinho. Trocar o tipo de quantidade vai reiniciar a quantidade para 1.',
    [
      { text: 'Cancelar', style: 'cancel' },
      { text: 'Sim, eu confirmo', style: 'destructive', onPress: onConfirm },
    ],
  );
}
