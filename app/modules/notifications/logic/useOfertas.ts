/**
 * Interruptor "Ofertas por notificação". Desligado por padrão; ligar pede a permissão do
 * aparelho se faltar. Aparece ligado só com o aceite no backend E a permissão concedida.
 */
import { useCallback, useEffect, useState } from 'react';
import { AppState } from 'react-native';
import { useFocusEffect } from 'expo-router';

import { registerForPushNotifications } from '@/modules/notifications/logic/registerForPushNotifications';
import { readOfertas } from '@/modules/notifications/services/ofertasStorage';
import { requestPermission } from '@/modules/notifications/services/pushNotifications';

export type OfertasErro = 'permissao' | 'conta' | 'falha' | null;

async function estadoAtual(): Promise<boolean> {
  return (await readOfertas()) && (await requestPermission(false));
}

export function useOfertas() {
  const [ligado, setLigado] = useState(false);
  const [salvando, setSalvando] = useState(false);
  const [erro, setErro] = useState<OfertasErro>(null);

  const atualizar = useCallback(() => {
    estadoAtual().then(setLigado).catch(() => {});
  }, []);
  useFocusEffect(atualizar);
  // Voltando dos ajustes do aparelho a tela não perde o foco: relê ao reativar o app.
  useEffect(() => {
    const sub = AppState.addEventListener('change', (estado) => {
      if (estado === 'active') atualizar();
    });
    return () => sub.remove();
  }, [atualizar]);

  const alternar = useCallback(async (ofertas: boolean) => {
    setSalvando(true);
    setErro(null);
    setLigado(ofertas);
    let salvo = false;
    try {
      const token = await registerForPushNotifications({ prompt: ofertas, ofertas });
      salvo = Boolean(token);
      if (!token) setErro(ofertas && !(await requestPermission(false)) ? 'permissao' : 'falha');
    } catch {
      setErro('falha');
    }
    const estado = await estadoAtual().catch(() => false);
    // Salvou e mesmo assim não recebe: a conta dona do aparelho recusou, e só logado nela isso muda.
    if (salvo && ofertas && !estado) setErro('conta');
    setLigado(estado);
    setSalvando(false);
  }, []);

  return { ligado, salvando, erro, alternar };
}
