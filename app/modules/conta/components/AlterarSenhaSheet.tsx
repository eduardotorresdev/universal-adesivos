/** Bottom sheet "Alterar senha" — senha atual + nova + confirmação. */
import React, { useCallback } from 'react';
import { View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors } from '@/theme';
import { BottomSheet, Button, FormField, PasswordInput, Text } from '@/components/ui';
import { hapticSuccess } from '@/components/ui';
import { useAlterarSenhaForm } from '@/modules/conta';

export function AlterarSenhaSheet({
  visible,
  onClose,
}: {
  visible: boolean;
  onClose: () => void;
}) {
  const insets = useSafeAreaInsets();

  const handleDone = useCallback(() => {
    hapticSuccess();
    onClose();
  }, [onClose]);

  const { state, errors, generalError, setField, submit, reset, isSubmitting } =
    useAlterarSenhaForm(handleDone);

  const close = useCallback(() => {
    reset();
    onClose();
  }, [reset, onClose]);

  return (
    <BottomSheet visible={visible} title="Alterar senha" onClose={close}>
      <View style={{ padding: 16, paddingBottom: 16 + insets.bottom, gap: 14 }}>
        <FormField label="Senha atual">
          <PasswordInput
            testID="senha-atual"
            placeholder="Sua senha atual"
            value={state.senha_atual}
            onChangeText={(v) => setField('senha_atual', v)}
          />
          {errors.senha_atual ? (
            <Text size="sm" color={colors.danger}>
              {errors.senha_atual}
            </Text>
          ) : null}
        </FormField>

        <FormField label="Nova senha">
          <PasswordInput
            testID="senha-nova"
            placeholder="Ao menos 8 caracteres"
            value={state.senha}
            onChangeText={(v) => setField('senha', v)}
          />
          {errors.senha ? (
            <Text size="sm" color={colors.danger}>
              {errors.senha}
            </Text>
          ) : null}
        </FormField>

        <FormField label="Confirmar nova senha">
          <PasswordInput
            testID="senha-confirmacao"
            placeholder="Repita a nova senha"
            value={state.senha_confirmation}
            onChangeText={(v) => setField('senha_confirmation', v)}
          />
          {errors.senha_confirmation ? (
            <Text size="sm" color={colors.danger}>
              {errors.senha_confirmation}
            </Text>
          ) : null}
        </FormField>

        {generalError ? (
          <Text testID="senha-erro-geral" size="sm" color={colors.danger}>
            {generalError}
          </Text>
        ) : null}

        <Button
          testID="senha-salvar"
          label={isSubmitting ? 'Salvando…' : 'Salvar nova senha'}
          block
          height={48}
          disabled={isSubmitting}
          onPress={submit}
        />
      </View>
    </BottomSheet>
  );
}

export default AlterarSenhaSheet;
