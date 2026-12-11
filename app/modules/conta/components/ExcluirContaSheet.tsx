/** Bottom sheet "Excluir conta" — explica o que é apagado/mantido e pede para digitar EXCLUIR. */
import React, { useCallback, useRef } from 'react';
import { ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors } from '@/theme';
import { BottomSheet, Button, FormField, Input, Text } from '@/components/ui';
import {
  CONFIRMACAO_EXCLUSAO,
  EXCLUSAO_APAGADO,
  EXCLUSAO_MANTIDO,
  useExcluirContaForm,
} from '@/modules/conta';

function Lista({ titulo, itens }: { titulo: string; itens: string[] }) {
  return (
    <View style={{ gap: 4 }}>
      <Text size="sm" weight="semibold">
        {titulo}
      </Text>
      {itens.map((item) => (
        <Text key={item} size="sm" color={colors.fgMuted}>
          {`•  ${item}`}
        </Text>
      ))}
    </View>
  );
}

export function ExcluirContaSheet({
  visible,
  onClose,
}: {
  visible: boolean;
  onClose: () => void;
}) {
  const insets = useSafeAreaInsets();
  const { confirmacao, setConfirmacao, podeExcluir, submit, reset, error, isSubmitting } =
    useExcluirContaForm();

  // O campo e o botão ficam no fim do sheet: quando o teclado encolhe o sheet,
  // rola até eles para o Cliente ver o que digita e conseguir confirmar.
  const scrollRef = useRef<ScrollView>(null);
  const focado = useRef(false);

  const close = useCallback(() => {
    if (isSubmitting) return;
    reset();
    onClose();
  }, [isSubmitting, reset, onClose]);

  return (
    <BottomSheet visible={visible} title="Excluir conta" onClose={close}>
      <ScrollView
        ref={scrollRef}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="on-drag"
        onLayout={() => {
          if (focado.current) scrollRef.current?.scrollToEnd({ animated: true });
        }}
        contentContainerStyle={{ padding: 16, paddingBottom: 16 + insets.bottom, gap: 14 }}
      >
        <Text size="base">
          A exclusão é permanente e não pode ser desfeita. Enviaremos uma confirmação para o seu e-mail.
        </Text>

        <Lista titulo="Será apagado" itens={EXCLUSAO_APAGADO} />
        <Lista titulo="Será mantido" itens={EXCLUSAO_MANTIDO} />

        <FormField label={`Digite ${CONFIRMACAO_EXCLUSAO} para confirmar`}>
          <Input
            testID="excluir-conta-confirmacao"
            placeholder={CONFIRMACAO_EXCLUSAO}
            autoCapitalize="characters"
            autoCorrect={false}
            editable={!isSubmitting}
            value={confirmacao}
            onChangeText={setConfirmacao}
            onFocus={() => {
              focado.current = true;
            }}
            onBlur={() => {
              focado.current = false;
            }}
            returnKeyType="done"
            onSubmitEditing={() => {
              if (podeExcluir) submit();
            }}
          />
        </FormField>

        {error ? (
          <Text testID="excluir-conta-erro" size="sm" color={colors.danger}>
            {error}
          </Text>
        ) : null}

        <Button
          testID="excluir-conta-confirmar"
          variant="danger"
          label={isSubmitting ? 'Excluindo…' : 'Excluir minha conta'}
          block
          height={48}
          disabled={!podeExcluir || isSubmitting}
          onPress={submit}
        />
      </ScrollView>
    </BottomSheet>
  );
}

export default ExcluirContaSheet;
