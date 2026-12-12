/** Esqueci a senha — pede o link ao e-mail; a nova senha é definida na página web do site
 *  (`/recuperar-conta`). A resposta é a mesma exista ou não a conta (#160). */
import React, { useCallback, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useFocusEffect, useLocalSearchParams } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { setStatusBarStyle } from 'expo-status-bar';
import { colors } from '@/theme';
import { Button, FormField, Header, Input, Text } from '@/components/ui';
import { useRecuperarSenha } from '@/hooks/useAuth';
import { extractApiError } from '@/modules/auth/logic/apiError';
import { goBack } from '@/lib/navigation';

export default function EsqueciSenhaScreen() {
  const insets = useSafeAreaInsets();
  const params = useLocalSearchParams<{ email?: string }>();
  const [email, setEmail] = useState(params.email ?? '');
  const recuperar = useRecuperarSenha();

  // Header escuro (scope): status bar clara enquanto a tela está em foco.
  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );

  const enviar = () => {
    if (!email.trim() || recuperar.isPending) return;
    recuperar.mutate({ email: email.trim() });
  };

  const voltar = () => goBack('/login');

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Header title="Esqueci a senha" variant="scope" showAccount={false} onBack={voltar} />

      <ScrollView contentContainerStyle={{ padding: 24, paddingBottom: 24 + insets.bottom, gap: 18 }}>
        {recuperar.isSuccess ? (
          <>
            <Text testID="esqueci-sucesso" size="base" color={colors.infoStrong}>
              Se houver uma conta com {recuperar.variables?.email}, enviamos um link para redefinir a senha.
            </Text>
            <Text size="md" color={colors.fgMuted}>
              Abra o link do e-mail para criar uma senha nova e depois entre no app com ela. Não chegou? Confira o
              spam.
            </Text>
            <Button testID="esqueci-voltar" label="Voltar ao login" block height={48} onPress={voltar} />
          </>
        ) : (
          <>
            <Text size="base" color={colors.fgMuted}>
              Informe o e-mail da sua conta. Vamos enviar um link para você criar uma senha nova.
            </Text>
            <FormField label="E-mail">
              <Input
                testID="esqueci-email"
                icon="mail"
                placeholder="seu@email.com.br"
                value={email}
                onChangeText={setEmail}
                keyboardType="email-address"
                autoComplete="email"
                textContentType="emailAddress"
                autoCapitalize="none"
                autoCorrect={false}
                returnKeyType="send"
                onSubmitEditing={enviar}
              />
            </FormField>
            {recuperar.isError ? (
              <Text testID="esqueci-erro" size="md" color={colors.danger}>
                {extractApiError(recuperar.error, 'Não foi possível enviar o link. Tente novamente.')}
              </Text>
            ) : null}
            <Button
              testID="esqueci-enviar"
              label={recuperar.isPending ? 'Enviando…' : 'Enviar link'}
              block
              height={48}
              loading={recuperar.isPending}
              disabled={!email.trim()}
              onPress={enviar}
            />
          </>
        )}
      </ScrollView>
    </View>
  );
}
