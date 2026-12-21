/** Cadastro da loja (cadastro com aprovação antes do preço). Só o que ajuda a decidir: loja, CPF/CNPJ, nome,
 *  WhatsApp, cidade, e-mail e senha; o endereço fica para o 1º pedido. Vindo do login social, o e-mail é o do
 *  Google/Apple e não há senha. */
import React, { useCallback, useMemo, useState } from 'react';
import { ScrollView, View, Pressable } from 'react-native';
import { router, useFocusEffect } from 'expo-router';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { setStatusBarStyle } from 'expo-status-bar';
import { colors } from '@/theme';
import { Button, FormField, Header, Input, PasswordInput, Select, Text } from '@/components/ui';
import { OptionSheet, type SheetOption } from '@/modules/conta/components/OptionSheet';
import { useCadastroForm } from '@/modules/auth';
import { useCidades, useEstados } from '@/hooks/useLocations';
import { maskCpfCnpj } from '@/lib/documento';
import { maskTelefone } from '@/lib/telefone';
import { goBack } from '@/lib/navigation';

function Erro({ message }: { message?: string }) {
  return message ? (
    <Text size="sm" color={colors.danger}>
      {message}
    </Text>
  ) : null;
}

export default function CadastroScreen() {
  const insets = useSafeAreaInsets();
  const { campos, setCampo, erros, erro, enviando, enviar, social, tokenVencido } = useCadastroForm();
  const [sheet, setSheet] = useState<'estado' | 'cidade' | null>(null);
  const estados = useEstados();
  const cidades = useCidades(campos.estado_id);

  useFocusEffect(
    useCallback(() => {
      setStatusBarStyle('light');
      return () => setStatusBarStyle('dark');
    }, []),
  );

  const estadoOpcoes: SheetOption[] = useMemo(
    () => (estados.data ?? []).map((e) => ({ id: e.id, label: `${e.nome} (${e.uf})` })),
    [estados.data],
  );
  const cidadeOpcoes: SheetOption[] = useMemo(
    () => (cidades.data ?? []).map((c) => ({ id: c.id, label: c.nome })),
    [cidades.data],
  );
  const doc = campos.cpf_cnpj.replace(/\D/g, '');

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      <Header title="Cadastro" variant="scope" showAccount={false} onBack={() => goBack('/(tabs)')} />

      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 24, paddingBottom: 24 + insets.bottom, gap: 14 }}>
        <View style={{ gap: 6 }}>
          <Text size="2xl" weight="bold">
            Cadastro de lojista
          </Text>
          <Text size="base" color={colors.fgMuted}>
            Vendemos no atacado. A gente confere os dados e libera os preços em até 1 dia útil.
          </Text>
        </View>

        <FormField label="Nome da loja">
          <Input testID="cadastro-loja" value={campos.nome_loja} onChangeText={(v) => setCampo('nome_loja', v)} placeholder="Ex.: Moto Peças Horizonte" />
          <Erro message={erros.nome_loja} />
        </FormField>
        <FormField label="CPF/CNPJ">
          <Input
            testID="cadastro-documento"
            value={campos.cpf_cnpj}
            // Um campo só: até 11 dígitos é CPF, passou disso vira CNPJ.
            onChangeText={(v) => setCampo('cpf_cnpj', maskCpfCnpj(v, v.replace(/\D/g, '').length > 11))}
            placeholder="Somente números"
            keyboardType="number-pad"
            maxLength={18}
            accessibilityLabel={doc.length > 11 ? 'CNPJ' : 'CPF ou CNPJ'}
          />
          <Erro message={erros.cpf_cnpj} />
        </FormField>
        <FormField label="Seu nome">
          <Input testID="cadastro-nome" value={campos.nome} onChangeText={(v) => setCampo('nome', v)} placeholder="Nome e sobrenome" autoComplete="name" />
          <Erro message={erros.nome} />
        </FormField>
        <FormField label="WhatsApp">
          <Input
            testID="cadastro-whatsapp"
            value={campos.whatsapp}
            onChangeText={(v) => setCampo('whatsapp', maskTelefone(v))}
            placeholder="(00) 00000-0000"
            keyboardType="phone-pad"
          />
          <Erro message={erros.whatsapp} />
        </FormField>
        <FormField label="Estado">
          <Select
            label={estadoOpcoes.find((o) => o.id === campos.estado_id)?.label ?? 'Selecione o estado'}
            fullWidth
            onPress={() => setSheet('estado')}
          />
        </FormField>
        <FormField label="Cidade">
          <Select
            label={
              cidadeOpcoes.find((o) => o.id === campos.cidade_id)?.label ??
              (campos.estado_id ? 'Selecione a cidade' : 'Selecione o estado primeiro')
            }
            fullWidth
            onPress={() => campos.estado_id && setSheet('cidade')}
          />
          <Erro message={erros.cidade_id} />
        </FormField>
        <FormField label="E-mail">
          <Input
            testID="cadastro-email"
            icon="mail"
            value={campos.email}
            onChangeText={(v) => setCampo('email', v)}
            placeholder="seu@email.com.br"
            keyboardType="email-address"
            autoCapitalize="none"
            autoCorrect={false}
            // Pelo login social o e-mail é o confirmado pelo Google/Apple.
            editable={!social}
          />
          {social ? (
            <Text size="sm" color={colors.fgMuted}>
              Você entra com {social.provedor === 'apple' ? 'a Apple' : 'o Google'}, sem senha.
            </Text>
          ) : null}
          <Erro message={erros.email} />
        </FormField>
        {social ? null : (
          <FormField label="Senha">
            <PasswordInput testID="cadastro-senha" value={campos.senha} onChangeText={(v) => setCampo('senha', v)} placeholder="Ao menos 6 caracteres" />
            <Erro message={erros.senha} />
          </FormField>
        )}

        {erro ? (
          <Text testID="cadastro-erro" size="md" color={colors.danger}>
            {erro}
          </Text>
        ) : null}
        {tokenVencido ? (
          <Button testID="cadastro-entrar-de-novo" label="Entrar de novo" variant="ghost" block height={48} onPress={() => router.replace('/login')} />
        ) : (
          <Button testID="cadastro-enviar" label={enviando ? 'Enviando…' : 'Enviar cadastro'} block height={48} loading={enviando} onPress={enviar} />
        )}

        <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center' }}>
          <Text size="md" color={colors.fgMuted}>
            Endereço de entrega fica para o primeiro pedido. Já tem cadastro?{' '}
          </Text>
          <Pressable accessibilityRole="link" hitSlop={8} onPress={() => router.replace('/login')} style={{ minHeight: 44, justifyContent: 'center' }}>
            <Text size="md" weight="semibold" color={colors.primaryStrong}>
              Entrar
            </Text>
          </Pressable>
        </View>
      </ScrollView>

      <OptionSheet
        visible={sheet === 'estado'}
        title="Estado"
        options={estadoOpcoes}
        selectedId={campos.estado_id}
        emptyLabel="Não foi possível carregar os estados."
        onSelect={(id) => setCampo('estado_id', id)}
        onClose={() => setSheet(null)}
      />
      <OptionSheet
        visible={sheet === 'cidade'}
        title="Cidade"
        options={cidadeOpcoes}
        selectedId={campos.cidade_id}
        emptyLabel={cidades.isFetching ? 'Carregando cidades…' : 'Selecione um estado para ver as cidades.'}
        onSelect={(id) => setCampo('cidade_id', id)}
        onClose={() => setSheet(null)}
      />
    </View>
  );
}
