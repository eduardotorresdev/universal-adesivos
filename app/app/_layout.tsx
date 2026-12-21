import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { GestureHandlerRootView } from 'react-native-gesture-handler';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { KeyboardProvider } from 'react-native-keyboard-controller';
import 'react-native-reanimated';

import { QueryProvider } from '@/providers/QueryProvider';
import { AuthProvider } from '@/providers/AuthProvider';
import { PushNotificationsRegistrar } from '@/providers/PushNotificationsRegistrar';

export {
  // Catch any errors thrown by the Layout component.
  ErrorBoundary,
} from 'expo-router';

export const unstable_settings = {
  initialRouteName: 'index',
};

export default function RootLayout() {
  return (
    <GestureHandlerRootView style={{ flex: 1 }}>
      <QueryProvider>
        <SafeAreaProvider>
          {/* Teclado em edge-to-edge (Android 15+): o KeyboardAvoidingView do RN não
              acompanha o teclado de forma confiável — telas e sheets usam o da lib. */}
          <KeyboardProvider>
            <AuthProvider>
              <PushNotificationsRegistrar />
              <StatusBar style="dark" />
              <Stack screenOptions={{ headerShown: false }}>
                <Stack.Screen name="index" />
                <Stack.Screen name="login" />
                <Stack.Screen name="esqueci-senha" />
                <Stack.Screen name="cadastro" />
                <Stack.Screen name="cadastro-enviado" options={{ gestureEnabled: false }} />
                <Stack.Screen name="onboarding" options={{ gestureEnabled: false }} />
                <Stack.Screen name="(tabs)" />
                <Stack.Screen name="produto/[id]" />
                <Stack.Screen name="revisao" />
                <Stack.Screen name="sucesso" />
                <Stack.Screen name="pedido/[id]" />
                <Stack.Screen name="conta/atendimento" />
                <Stack.Screen name="conta/minha-conta" />
              </Stack>
            </AuthProvider>
          </KeyboardProvider>
        </SafeAreaProvider>
      </QueryProvider>
    </GestureHandlerRootView>
  );
}
