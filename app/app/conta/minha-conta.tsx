/** Minha conta — identidade real do Cliente logado, com edição in-place, troca de senha e exclusão. */
import React, { useCallback, useEffect, useState } from 'react';
import { BackHandler, Pressable, ScrollView, View } from 'react-native';
import { KeyboardAvoidingView } from 'react-native-keyboard-controller';
import { router, useFocusEffect } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { setStatusBarStyle } from 'expo-status-bar';
import { colors, shadows } from '@/theme';
import { Header, Text, Button, AcctSection, AcctRow, Skeleton, Icon } from '@/components/ui';
import { UserSolid } from '@/components/ui';
import { useAuth } from '@/providers/AuthProvider';
import { useContaProfile } from '@/modules/conta';
import { ContaEditForm } from '@/modules/conta/components/ContaEditForm';
import { AlterarSenhaSheet } from '@/modules/conta/components/AlterarSenhaSheet';
import { ExcluirContaSheet } from '@/modules/conta/components/ExcluirContaSheet';
import { LegalLinks } from '@/modules/conta/components/LegalLinks';
import { OfertasSwitch } from '@/modules/notifications';
import { goBack } from '@/lib/navigation';

export default function MinhaContaScreen() {
  const insets = useSafeAreaInsets();
  const { status, cliente } = useAuth();
  const profile = useContaProfile();
  const loading = status === 'loading';

  const [editing, setEditing] = useState(false);
  const [senhaOpen, setSenhaOpen] = useState(false);
  const semSenha = cliente?.tem_senha === false;
  const [excluirOpen, setExcluirOpen] = useState(false);

  // Header escuro (scope) → status bar com elementos claros enquanto a tela está
  // em foco; restaura o padrão escuro ao sair (mesmo padrão de pedido/[id].tsx).
  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );

  // A edição é in-place (não é rota): o voltar do Android cancela a edição, como a
  // seta do header, em vez de sair da tela descartando o que foi digitado.
  useEffect(() => {
    if (!editing) return;
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      setEditing(false);
      return true;
    });
    return () => sub.remove();
  }, [editing]);

  // Guest (sem sessão): estado vazio convidando a entrar.
  if (!loading && profile.guest) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.bg }}>
        <Header title="Minha conta" variant="scope" showAccount={false} onBack={() => goBack()} />
        {/* Rola em tela baixa ou com fonte grande; cabendo, o `flexGrow` mantém o convite centralizado. */}
        <ScrollView contentContainerStyle={{ flexGrow: 1, paddingBottom: insets.bottom }}>
          <View testID="conta-guest" style={{ flexGrow: 1, alignItems: 'center', justifyContent: 'center', padding: 32, gap: 14 }}>
            <View style={{ width: 64, height: 64, borderRadius: 32, backgroundColor: colors.primarySubtle, alignItems: 'center', justifyContent: 'center' }}>
              <Icon name="user" size={30} color={colors.primary} />
            </View>
            <Text size="xl" weight="extrabold" style={{ textAlign: 'center' }}>
              Entre para ver sua conta
            </Text>
            <Text size="base" color={colors.fgMuted} style={{ textAlign: 'center' }}>
              Faça login para acessar seus dados cadastrais, contato e endereço.
            </Text>
            <Button label="Entrar" block height={48} onPress={() => router.replace('/login')} />
          </View>
          <View style={{ paddingHorizontal: 16 }}>
            <OfertasSwitch />
          </View>
          {/* Lojas exigem acesso à política de privacidade no app, inclusive sem login. */}
          <View style={{ padding: 16 }}>
            <LegalLinks />
          </View>
        </ScrollView>
      </View>
    );
  }

  // Modo edição: formulário in-place (perfil + contato + endereço + email).
  if (editing && !loading && !profile.guest && cliente) {
    return (
      <KeyboardAvoidingView behavior="padding" style={{ flex: 1, backgroundColor: colors.bg }}>
        <Header title="Editar conta" variant="scope" showAccount={false} onBack={() => setEditing(false)} />
        <ContaEditForm cliente={cliente} onCancel={() => setEditing(false)} onSaved={() => setEditing(false)} />
      </KeyboardAvoidingView>
    );
  }

  return (
    <KeyboardAvoidingView behavior="padding" style={{ flex: 1, backgroundColor: colors.bg }}>
      <Header title="Minha conta" variant="scope" showAccount={false} onBack={() => goBack()} />

      {/* Após o early-return de guest acima, `profile.guest` só é true junto de `loading`.
          Os checks `!profile.guest` que se seguem são redundantes em runtime, mas
          necessários: estreitam a união discriminada de `ContaProfile` para o TS liberar
          o acesso a `profile.identidade`/`profile.sections`. */}
      <ScrollView contentContainerStyle={{ padding: 16, gap: 16 }}>
        {/* Identidade */}
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
          <View style={{ width: 58, height: 58, borderRadius: 29, backgroundColor: colors.primary, alignItems: 'center', justifyContent: 'center' }}>
            <UserSolid size={28} color="#fff" />
          </View>
          <View style={{ flex: 1, gap: 6 }}>
            {loading || profile.guest ? (
              <>
                <Skeleton width={168} height={18} />
                <Skeleton width={120} height={22} radius={999} />
              </>
            ) : (
              <>
                <Text testID="conta-identidade-nome" size="xl" weight="extrabold" numberOfLines={1}>
                  {profile.identidade.nome}
                </Text>
                <Text testID="conta-identidade-email" size="sm" color={colors.fgMuted} numberOfLines={1}>
                  {profile.identidade.email}
                </Text>
                <View style={{ alignSelf: 'flex-start', backgroundColor: colors.primarySubtle, paddingVertical: 4, paddingHorizontal: 10, borderRadius: 999 }}>
                  <Text size="xs" weight="semibold" color={colors.primaryStrong}>
                    {profile.identidade.badge}
                  </Text>
                </View>
              </>
            )}
          </View>
        </View>

        {/* Seções */}
        {!loading && !profile.guest
          ? profile.sections.map((sec) => (
              <AcctSection key={sec.title} title={sec.title}>
                {sec.rows.map((row, i) => {
                  const isSenha = sec.title === 'Acesso' && row.label === 'Senha';
                  return (
                    <AcctRow
                      key={row.label}
                      label={row.label}
                      value={row.value}
                      last={i === sec.rows.length - 1}
                      action={isSenha ? (semSenha ? 'Criar' : 'Alterar') : undefined}
                      onAction={
                        isSenha
                          ? semSenha
                            ? () => router.push({ pathname: '/esqueci-senha', params: { email: cliente?.email } })
                            : () => setSenhaOpen(true)
                          : undefined
                      }
                    />
                  );
                })}
              </AcctSection>
            ))
          : null}

        {!loading ? <OfertasSwitch /> : null}

        <LegalLinks />

        {/* Exclusão de conta (exigência das lojas): discreta, no fim, em tom destrutivo. */}
        {!loading && !profile.guest ? (
          <Pressable
            testID="conta-excluir"
            accessibilityRole="button"
            onPress={() => setExcluirOpen(true)}
            style={{ alignSelf: 'center', paddingVertical: 10, paddingHorizontal: 16 }}
          >
            <Text size="md" weight="semibold" color={colors.danger}>
              Excluir conta
            </Text>
          </Pressable>
        ) : null}
      </ScrollView>

      {!loading && !profile.guest ? (
        <View style={[{ backgroundColor: colors.surface, padding: 16, paddingBottom: 16 + insets.bottom }, shadows.up]}>
          <Button label="Editar dados" block height={48} testID="conta-editar" onPress={() => setEditing(true)} />
        </View>
      ) : null}

      <AlterarSenhaSheet visible={senhaOpen} onClose={() => setSenhaOpen(false)} />
      <ExcluirContaSheet visible={excluirOpen} onClose={() => setExcluirOpen(false)} />
    </KeyboardAvoidingView>
  );
}
