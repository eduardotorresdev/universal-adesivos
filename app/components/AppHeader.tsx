/**
 * Header único das abas (início / favoritos / pedidos / carrinho). É o mesmo
 * cabeçalho — só muda o conteúdo: título OU logo, variante de cor e os slots
 * laterais (avatar do usuário logado + menu de conta, CTA de ajuda, ou um link
 * textual como "Limpar" no carrinho).
 *
 * Concentra o wiring de conta (estado do dropdown, ref do avatar, login/logout)
 * que antes vivia só no catálogo, p/ todas as abas terem o mesmo avatar coerente
 * com a sessão. As telas só dizem o título e os slots — não repetem a lógica.
 */
import React, { useCallback, useRef, useState } from 'react';
import { View } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { setStatusBarStyle } from 'expo-status-bar';

import { CompressController } from '@/components/scrollCompress';
import { Header, AccountMenu, MenuItem } from '@/components/ui';
import { useAuth } from '@/providers/AuthProvider';

export function AppHeader({
  title,
  // Logo só na home (fundo laranja, único em que o asset contrasta); as demais
  // abas usam o header escuro (scope) com título centralizado. Laranja = família
  // catálogo (home, produto); escuro = compra/conta (carrinho, revisão, pedidos, conta).
  logo = false,
  variant = 'scope',
  rightLabel,
  onRightLabel,
  showAccount = true,
  onBack,
  compress,
  children,
}: {
  title?: string;
  /** Seta de voltar (telas empilhadas fora das abas, ex.: produto). */
  onBack?: () => void;
  logo?: boolean;
  variant?: 'primary' | 'scope';
  rightLabel?: string;
  onRightLabel?: () => void;
  showAccount?: boolean;
  compress?: CompressController;
  children?: React.ReactNode;
}) {
  const { cliente, logout, isAuthenticated } = useAuth();
  const [accountOpen, setAccountOpen] = useState(false);
  const avatarRef = useRef<View>(null);

  // Header escuro (scope) → status bar com elementos claros enquanto a aba está
  // em foco; restaura o padrão escuro ao sair. Variante clara (catálogo) não mexe.
  useFocusEffect(
    useCallback(() => {
      if (variant !== 'scope') return;
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, [variant]),
  );

  const go = (path: string) => {
    setAccountOpen(false);
    router.push(path as never);
  };

  // Visitante → vai direto ao login (sem dropdown); logado → abre o menu de conta.
  const onAvatar = () => {
    if (isAuthenticated) setAccountOpen(true);
    else go('/login');
  };

  // Dropdown só existe logado: "Minha Conta" + "Sair da Conta" (logout real).
  const menuItems: MenuItem[] = [
    { icon: 'user', label: 'Minha Conta', testID: 'conta-minha-conta', onPress: () => go('/conta/minha-conta') },
    {
      icon: 'logout',
      label: 'Sair da Conta',
      destructive: true,
      sep: true,
      testID: 'conta-logout',
      onPress: async () => {
        setAccountOpen(false);
        // Captura o nome antes de limpar a sessão para a saudação de despedida.
        const nome = cliente?.nome_curto;
        try {
          await logout();
        } finally {
          router.replace(`/login?variant=logout${nome ? `&nome=${encodeURIComponent(nome)}` : ''}`);
        }
      },
    },
  ];

  return (
    <>
      <Header
        title={title}
        logo={logo}
        variant={variant}
        onBack={onBack}
        compress={compress}
        account={isAuthenticated ? 'in' : 'out'}
        avatarRef={avatarRef}
        onAvatar={onAvatar}
        // Atendimento acompanha sempre o avatar de conta (mesmo cluster lateral).
        onHelp={showAccount ? () => go('/conta/atendimento') : undefined}
        rightLabel={rightLabel}
        onRightLabel={onRightLabel}
        showAccount={showAccount}
      >
        {children}
      </Header>
      {showAccount ? (
        <AccountMenu visible={accountOpen} onClose={() => setAccountOpen(false)} items={menuItems} anchorRef={avatarRef} />
      ) : null}
    </>
  );
}

export default AppHeader;
