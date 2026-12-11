/**
 * Formulário de edição in-place da Conta (perfil + contato + endereço + email).
 * Presenter fino: toda regra vem de `useContaForm` (puro); aqui só ligamos os
 * inputs, os dropdowns de estado/cidade (React Query) e o autofill de CEP.
 */
import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, ScrollView, View } from 'react-native';
import { colors, shadows } from '@/theme';
import {
  AcctSection,
  Button,
  FormField,
  Input,
  SegChips,
  Select,
  Text,
  hapticSuccess,
  hapticWarning,
} from '@/components/ui';
import { useAtualizarClienteMe } from '@/hooks/useCustomer';
import { useCep, useCidades, useEstados } from '@/hooks/useLocations';
import { useAuth } from '@/providers/AuthProvider';
import { ClienteProfile } from '@/types/customer';
import { PESSOA_JURIDICA, useContaForm } from '@/modules/conta';
import { OptionSheet, SheetOption } from './OptionSheet';
import { maskTelefone } from '@/lib/telefone';
import { maskCpfCnpj } from '@/lib/documento';
import { useFooterInset } from '@/lib/keyboard';

function FieldError({ message }: { message?: string }) {
  if (!message) return null;
  return (
    <Text size="sm" color={colors.danger}>
      {message}
    </Text>
  );
}

export function ContaEditForm({
  cliente,
  onCancel,
  onSaved,
}: {
  cliente: ClienteProfile;
  onCancel: () => void;
  onSaved: () => void;
}) {
  const footerInset = useFooterInset();
  const form = useContaForm(cliente);
  const { state, errors, setField, setEstado, setCidade, applyCep, validate, toUpdateInput } = form;
  const { updateCliente } = useAuth();
  const mutation = useAtualizarClienteMe();

  const estadosQuery = useEstados();
  const cidadesQuery = useCidades(state.estado_id);
  const cepDigits = state.cep.replace(/\D/g, '');

  const [sheet, setSheet] = useState<'estado' | 'cidade' | null>(null);
  // Só buscamos o CEP depois que o usuário edita o campo (D5: "ao completar o
  // CEP"). Sem isso, abrir o edit-mode com um CEP já salvo dispararia o autofill
  // e sobrescreveria silenciosamente logradouro/bairro/cidade customizados.
  const [cepTouched, setCepTouched] = useState(false);
  const cepQuery = useCep(cepTouched && cepDigits.length === 8 ? cepDigits : undefined);

  // Autofill: quando o CEP (editado pelo usuário) resolve, preenche endereço + casa estado/cidade.
  useEffect(() => {
    if (cepQuery.data) applyCep(cepQuery.data);
  }, [cepQuery.data, applyCep]);

  const estadoOptions: SheetOption[] = useMemo(
    () => (estadosQuery.data ?? []).map((e) => ({ id: e.id, label: `${e.nome} (${e.uf})` })),
    [estadosQuery.data],
  );
  const cidadeOptions: SheetOption[] = useMemo(
    () => (cidadesQuery.data ?? []).map((c) => ({ id: c.id, label: c.nome })),
    [cidadesQuery.data],
  );

  // Rótulo do trigger: prioriza a lista carregada; se o id selecionado ainda não
  // está nela, só cai no nome original quando o id é o mesmo do endereço salvo —
  // caso contrário mostra "Carregando…" para não exibir uma cidade/estado antigo
  // junto de um id já trocado (ex.: após autofill de CEP).
  const originalEstadoId = cliente.endereco?.cidade?.estado?.id ?? cliente.endereco?.cidade?.estado_id;
  const originalCidadeId = cliente.endereco?.cidade_id ?? cliente.endereco?.cidade?.id;

  const estadoLabel =
    estadoOptions.find((o) => o.id === state.estado_id)?.label ??
    (!state.estado_id
      ? 'Selecione o estado'
      : state.estado_id === originalEstadoId && cliente.endereco?.cidade?.estado
        ? `${cliente.endereco.cidade.estado.nome} (${cliente.endereco.cidade.estado.uf})`
        : 'Carregando…');
  const cidadeLabel =
    cidadeOptions.find((o) => o.id === state.cidade_id)?.label ??
    (!state.cidade_id
      ? 'Selecione a cidade'
      : state.cidade_id === originalCidadeId && cliente.endereco?.cidade?.nome
        ? cliente.endereco.cidade.nome
        : 'Carregando…');

  const isPJ = state.tipo_pessoa === PESSOA_JURIDICA;

  const onSave = useCallback(async () => {
    const localErrors = validate();
    if (Object.keys(localErrors).length > 0) {
      hapticWarning();
      return;
    }
    try {
      const profile = await mutation.mutateAsync(toUpdateInput());
      await updateCliente(profile);
      hapticSuccess();
      onSaved();
      Alert.alert('Pronto!', 'Seus dados foram atualizados.');
    } catch (e) {
      hapticWarning();
      const message = e instanceof Error ? e.message : 'Não foi possível salvar seus dados.';
      Alert.alert('Não foi possível salvar', message);
    }
  }, [validate, mutation, toUpdateInput, updateCliente, onSaved]);

  return (
    <>
      <ScrollView contentContainerStyle={{ padding: 16, gap: 16 }} keyboardShouldPersistTaps="handled">
        {/* Tipo de pessoa */}
        <AcctSection title="Tipo de cadastro">
          <View style={{ padding: 12 }}>
            <SegChips
              options={['Pessoa Física', 'Pessoa Jurídica']}
              active={isPJ ? 1 : 0}
              onSelect={(i) => setField('tipo_pessoa', i === 1 ? PESSOA_JURIDICA : 1)}
            />
          </View>
        </AcctSection>

        {/* Dados cadastrais */}
        <AcctSection title="Dados cadastrais">
          <View style={{ padding: 12, gap: 12 }}>
            <FormField label="Nome">
              <Input testID="conta-nome" value={state.nome} onChangeText={(v) => setField('nome', v)} placeholder="Seu nome" />
              <FieldError message={errors.nome} />
            </FormField>
            <FormField label={isPJ ? 'CNPJ' : 'CPF'}>
              <Input
                testID="conta-cpf-cnpj"
                value={state.cpf_cnpj}
                onChangeText={(v) => setField('cpf_cnpj', maskCpfCnpj(v, isPJ))}
                placeholder={isPJ ? '00.000.000/0000-00' : '000.000.000-00'}
                keyboardType="number-pad"
              />
              <FieldError message={errors.cpf_cnpj} />
            </FormField>
            <FormField label={isPJ ? 'Inscrição Estadual' : 'RG'}>
              <Input value={state.rg_ie} onChangeText={(v) => setField('rg_ie', v)} placeholder="Opcional" />
            </FormField>
            <FormField label="Pessoa de contato">
              <Input value={state.contato} onChangeText={(v) => setField('contato', v)} placeholder="Opcional" />
            </FormField>
          </View>
        </AcctSection>

        {/* Contato */}
        <AcctSection title="Contato">
          <View style={{ padding: 12, gap: 12 }}>
            <FormField label="Telefone">
              <Input
                value={state.telefone}
                onChangeText={(v) => setField('telefone', maskTelefone(v))}
                placeholder="(00) 0000-0000"
                keyboardType="phone-pad"
              />
            </FormField>
            <FormField label="WhatsApp">
              <Input
                value={state.whatsapp}
                onChangeText={(v) => setField('whatsapp', maskTelefone(v))}
                placeholder="(00) 00000-0000"
                keyboardType="phone-pad"
              />
            </FormField>
          </View>
        </AcctSection>

        {/* Endereço */}
        <AcctSection title="Endereço">
          <View style={{ padding: 12, gap: 12 }}>
            <FormField label="CEP">
              <Input
                testID="conta-cep"
                value={state.cep}
                onChangeText={(v) => {
                  setField('cep', v);
                  setCepTouched(true);
                }}
                placeholder="00000-000"
                keyboardType="number-pad"
              />
              {cepQuery.isFetching ? (
                <Text size="sm" color={colors.fgMuted}>
                  Buscando endereço…
                </Text>
              ) : null}
            </FormField>
            <FormField label="Logradouro">
              <Input value={state.logradouro} onChangeText={(v) => setField('logradouro', v)} placeholder="Rua, avenida…" />
              <FieldError message={errors.logradouro} />
            </FormField>
            <FormField label="Número">
              <Input value={state.numero} onChangeText={(v) => setField('numero', v)} placeholder="Nº" keyboardType="numbers-and-punctuation" />
            </FormField>
            <FormField label="Bairro">
              <Input value={state.bairro} onChangeText={(v) => setField('bairro', v)} placeholder="Bairro" />
              <FieldError message={errors.bairro} />
            </FormField>
            <FormField label="Complemento">
              <Input value={state.complemento} onChangeText={(v) => setField('complemento', v)} placeholder="Opcional" />
            </FormField>
            <FormField label="Estado">
              <Select label={estadoLabel} fullWidth onPress={() => setSheet('estado')} />
            </FormField>
            <FormField label="Cidade">
              <Select
                label={state.estado_id ? cidadeLabel : 'Selecione o estado primeiro'}
                fullWidth
                onPress={() => state.estado_id && setSheet('cidade')}
              />
              <FieldError message={errors.cidade_id} />
            </FormField>
          </View>
        </AcctSection>

        {/* Acesso */}
        <AcctSection title="Acesso">
          <View style={{ padding: 12, gap: 12 }}>
            <FormField label="E-mail">
              <Input
                testID="conta-email"
                value={state.email}
                onChangeText={(v) => setField('email', v)}
                placeholder="seu@email.com.br"
                keyboardType="email-address"
                autoCapitalize="none"
                autoCorrect={false}
              />
              <FieldError message={errors.email} />
            </FormField>
          </View>
        </AcctSection>
      </ScrollView>

      <View style={[{ backgroundColor: colors.surface, padding: 16, paddingBottom: 16 + footerInset, flexDirection: 'row', gap: 12 }, shadows.up]}>
        <Button label="Cancelar" variant="ghost" onPress={onCancel} height={48} style={{ flex: 1 }} disabled={mutation.isPending} />
        <Button
          testID="conta-salvar"
          label={mutation.isPending ? 'Salvando…' : 'Salvar'}
          onPress={onSave}
          height={48}
          style={{ flex: 1 }}
          disabled={mutation.isPending}
        />
      </View>

      <OptionSheet
        visible={sheet === 'estado'}
        title="Estado"
        options={estadoOptions}
        selectedId={state.estado_id}
        emptyLabel="Não foi possível carregar os estados."
        onSelect={setEstado}
        onClose={() => setSheet(null)}
      />
      <OptionSheet
        visible={sheet === 'cidade'}
        title="Cidade"
        options={cidadeOptions}
        selectedId={state.cidade_id}
        emptyLabel={cidadesQuery.isFetching ? 'Carregando cidades…' : 'Selecione um estado para ver as cidades.'}
        onSelect={setCidade}
        onClose={() => setSheet(null)}
      />
    </>
  );
}

export default ContaEditForm;
