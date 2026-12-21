/** Login — variações: padrão (saudação pelo nome quando conhecido), first (primeiro acesso), logout, excluida (conta excluída).
 *  O app NÃO obriga login: há sempre "Ir para o catálogo". */
import React from 'react';
import { View, ScrollView, Image, Pressable } from 'react-native';
import * as AppleAuthentication from 'expo-apple-authentication';
import { router, useLocalSearchParams } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors, radius } from '@/theme';
import { Text, Button, FormField, Input, PasswordInput, SocialButton, Icon } from '@/components/ui';
import { useAppleLogin, useGoogleLogin, useLoginForm } from '@/modules/auth';
import { useAuth } from '@/providers/AuthProvider';
import { usePrecoVisivel } from '@/lib/precoVisivel';

export default function LoginScreen() {
  const { variant, nome: nomeParam } = useLocalSearchParams<{ variant?: string; nome?: string }>();
  const first = variant === 'first';
  const logout = variant === 'logout';
  const excluida = variant === 'excluida';

  const { cliente } = useAuth();
  const { email, senha, setEmail, setSenha, submit, isSubmitting, error, fieldErrors } =
    useLoginForm();
  const google = useGoogleLogin();
  const apple = useAppleLogin();

  const goCatalog = () => router.replace('/(tabs)');
  // Trava de preço ligada: quem ainda não tem conta se cadastra (a loja é atacado, com aprovação).
  const precoVisivel = usePrecoVisivel();

  // Saudação: nome do logout vem do param (capturado antes de limpar a sessão); no
  // default usamos o cliente já hidratado, se houver.
  const nome = nomeParam ?? cliente?.nome_curto;

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.bg }}>
      <ScrollView contentContainerStyle={{ padding: 24, gap: 18, flexGrow: 1 }}>
        <Image source={require('../assets/logo.png')} style={{ width: 150, height: 52, resizeMode: 'contain', marginTop: 12 }} />

        {/* Saudação */}
        {excluida ? (
          <View>
            <Text size="2xl" weight="bold">
              Conta excluída
            </Text>
            <Text testID="login-conta-excluida" size="base" color={colors.fgMuted} style={{ marginTop: 6 }}>
              Sua conta e seus dados pessoais foram apagados. Enviamos uma confirmação para o seu e-mail.
              Você pode seguir comprando pelo catálogo.
            </Text>
          </View>
        ) : logout ? (
          <View>
            <Text size="2xl" weight="bold">
              Até logo{nome ? `, ${nome}` : ''}!
            </Text>
            <Text size="base" color={colors.fgMuted} style={{ marginTop: 6 }}>
              Você saiu da sua conta. Entre novamente quando quiser ou siga comprando pelo catálogo.
            </Text>
          </View>
        ) : first ? (
          <Text size="2xl" weight="bold">
            Seja bem-vindo, lojista
          </Text>
        ) : nome ? (
          <Text size="2xl" weight="bold">
            Bem-vindo de volta, {nome}
          </Text>
        ) : (
          // Sem nome não dá para saber se a pessoa já entrou antes (o login também abre
          // pelo "Entrar" de Pedidos/avatar) — saudação neutra.
          <View>
            <Text size="2xl" weight="bold">
              Entre na sua conta
            </Text>
            <Text size="base" color={colors.fgMuted} style={{ marginTop: 6 }}>
              Acompanhe seus pedidos e repita compras em poucos toques.
            </Text>
          </View>
        )}

        {/* Campos */}
        <View style={{ gap: 14, marginTop: 4 }}>
          <FormField label="E-mail">
            <Input
              testID="login-email"
              icon="mail"
              placeholder="seu@email.com.br"
              value={email}
              onChangeText={setEmail}
              keyboardType="email-address"
              autoCapitalize="none"
              autoCorrect={false}
            />
            {fieldErrors.email ? (
              <Text size="sm" color={colors.danger}>
                {fieldErrors.email}
              </Text>
            ) : null}
          </FormField>
          <FormField label="Senha">
            <PasswordInput
              testID="login-senha"
              placeholder="Digite sua senha"
              value={senha}
              onChangeText={setSenha}
            />
            {fieldErrors.senha ? (
              <Text size="sm" color={colors.danger}>
                {fieldErrors.senha}
              </Text>
            ) : null}
          </FormField>
          <Pressable
            testID="login-esqueci-senha"
            accessibilityRole="link"
            style={{ alignSelf: 'flex-end' }}
            onPress={() => router.push({ pathname: '/esqueci-senha', params: { email } })}
          >
            <Text size="md" weight="semibold" color={colors.primary}>
              Esqueci a senha
            </Text>
          </Pressable>
        </View>

        {error ? (
          <Text testID="login-error" size="md" color={colors.danger}>
            {error}
          </Text>
        ) : null}

        <Button
          testID="login-submit"
          label={isSubmitting ? 'Entrando…' : logout ? 'Entrar novamente' : 'Entrar'}
          block
          height={48}
          loading={isSubmitting}
          onPress={submit}
        />

        {/* Divisor */}
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
          <View style={{ flex: 1, height: 1, backgroundColor: colors.border }} />
          <Text size="sm" color={colors.fgSubtle}>
            ou
          </Text>
          <View style={{ flex: 1, height: 1, backgroundColor: colors.border }} />
        </View>

        {/* Login social (ADR 0004/0005): só Cliente existente; 1º uso confirma por e-mail. */}
        <View style={{ gap: 10 }}>
          <SocialButton
            testID="login-google"
            provider="google"
            label={google.isLoading ? 'Entrando com Google…' : 'Continuar com Google'}
            disabled={google.isLoading}
            onPress={google.entrar}
          />
          {google.info ? (
            <Text testID="login-google-info" size="md" color={colors.infoStrong}>
              {google.info}
            </Text>
          ) : null}
          {google.error ? (
            <Text testID="login-google-error" size="md" color={colors.danger}>
              {google.error}
            </Text>
          ) : null}
          {/* Sign in with Apple (diretriz 4.8): botão nativo, só no iOS; texto localizado pela Apple. */}
          {apple.disponivel ? (
            <AppleAuthentication.AppleAuthenticationButton
              testID="login-apple"
              buttonType={AppleAuthentication.AppleAuthenticationButtonType.CONTINUE}
              buttonStyle={AppleAuthentication.AppleAuthenticationButtonStyle.BLACK}
              cornerRadius={radius.btn}
              style={{ height: 48, opacity: apple.isLoading ? 0.6 : 1 }}
              onPress={apple.entrar}
            />
          ) : null}
          {apple.info ? (
            <Text testID="login-apple-info" size="md" color={colors.infoStrong}>
              {apple.info}
            </Text>
          ) : null}
          {apple.error ? (
            <Text testID="login-apple-error" size="md" color={colors.danger}>
              {apple.error}
            </Text>
          ) : null}
        </View>

        {precoVisivel ? null : (
          <Pressable
            testID="login-cadastrar"
            accessibilityRole="link"
            onPress={() => router.push('/cadastro')}
            style={{ minHeight: 44, flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'center' }}
          >
            <Text size="md" color={colors.fgMuted}>
              Ainda não tem cadastro?{' '}
            </Text>
            <Text size="md" weight="semibold" color={colors.primaryStrong}>
              Cadastre a sua loja
            </Text>
          </Pressable>
        )}

        <View style={{ flex: 1 }} />

        {/* Escape para o catálogo (guest, sem sessão) */}
        <Pressable
          testID="login-guest"
          onPress={goCatalog}
          style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, paddingVertical: 12 }}
        >
          <Icon name="grid" size={18} color={colors.primary} />
          <Text size="base" weight="semibold">
            Ir para o catálogo
          </Text>
          <Icon name="chevRight" size={17} color={colors.fgSubtle} />
        </Pressable>
      </ScrollView>
    </SafeAreaView>
  );
}
