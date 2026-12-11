import { Link, Stack } from 'expo-router';
import { View } from 'react-native';

import { colors } from '@/theme';
import { Text } from '@/components/ui';

export default function NotFoundScreen() {
  return (
    <>
      <Stack.Screen options={{ title: 'Oops!' }} />
      <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', padding: 20, backgroundColor: colors.bg }}>
        <Text size="xl" weight="bold">
          Esta tela não existe.
        </Text>
        <Link href="/" style={{ marginTop: 15, paddingVertical: 15 }}>
          <Text size="md" color={colors.primary} weight="semibold">
            Ir para o início
          </Text>
        </Link>
      </View>
    </>
  );
}
