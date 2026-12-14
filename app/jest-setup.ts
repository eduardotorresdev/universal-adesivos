// react-native-gesture-handler exige este setup para funcionar sob jest:
// instala os mocks dos módulos nativos (GestureHandlerRootView, GestureDetector
// etc.), evitando o throw de `install()` quando não há código nativo.
import 'react-native-gesture-handler/jestSetup';
import { QueryClient, QueryClientConfig } from '@tanstack/react-query';

// AsyncStorage não tem módulo nativo sob jest. Qualquer teste que importe o
// client axios (`services/api` → `lib/session`) o puxa transitivamente; o mock
// oficial resolve para toda a suíte.
jest.mock('@react-native-async-storage/async-storage', () =>
  require('@react-native-async-storage/async-storage/jest/async-storage-mock'),
);

// Google Sign-In é módulo nativo (TurboModule) e quebra no import sob jest. Quem
// importa `services/googleSignIn` transitivamente (ex.: via `@/modules/auth`) só
// precisa que o import funcione; a lógica é testada mockando `services/googleSignIn`.
jest.mock('@react-native-google-signin/google-signin', () => ({
  GoogleSignin: {
    configure: jest.fn(),
    hasPlayServices: jest.fn(async () => true),
    signIn: jest.fn(),
    signOut: jest.fn(async () => null),
  },
  isErrorWithCode: (e: unknown) => typeof e === 'object' && e !== null && 'code' in e,
  isSuccessResponse: (r: { type: string }) => r.type === 'success',
  statusCodes: { SIGN_IN_CANCELLED: 'SIGN_IN_CANCELLED', IN_PROGRESS: 'IN_PROGRESS' },
}));

// expo-apple-authentication é módulo nativo: mock com o que o app usa; a lógica é
// testada em services/__tests__/appleSignIn-test.ts controlando `signInAsync`.
jest.mock('expo-apple-authentication', () => ({
  isAvailableAsync: jest.fn(async () => true),
  signInAsync: jest.fn(),
  AppleAuthenticationScope: { FULL_NAME: 0, EMAIL: 1 },
  AppleAuthenticationButtonType: { SIGN_IN: 0, CONTINUE: 1 },
  AppleAuthenticationButtonStyle: { WHITE: 0, WHITE_OUTLINE: 1, BLACK: 2 },
  AppleAuthenticationButton: () => null,
}));

// expo-secure-store não traz mock oficial; usamos um store in-memory. Os testes que
// inspecionam tokens limpam-no via `globalThis.clearSecureStoreMock()` no beforeEach.
const secureStoreMockData: Record<string, string> = {};

jest.mock('expo-secure-store', () => ({
  getItemAsync: jest.fn(async (key: string) =>
    Object.prototype.hasOwnProperty.call(secureStoreMockData, key) ? secureStoreMockData[key] : null,
  ),
  setItemAsync: jest.fn(async (key: string, value: string) => {
    secureStoreMockData[key] = value;
  }),
  deleteItemAsync: jest.fn(async (key: string) => {
    delete secureStoreMockData[key];
  }),
}));

(globalThis as { clearSecureStoreMock?: () => void }).clearSecureStoreMock = () => {
  for (const key of Object.keys(secureStoreMockData)) {
    delete secureStoreMockData[key];
  }
};

// react-native-keyboard-controller é módulo nativo; o mock oficial cobre o
// KeyboardProvider/KeyboardAvoidingView usados pelas telas e pelo BottomSheet.
jest.mock('react-native-keyboard-controller', () =>
  require('react-native-keyboard-controller/jest'),
);

// QueryClient das suítes (#91): sem retry e com gcTime Infinity em queries e mutations.
// O gcTime padrão (5 min) agenda timers que seguravam o worker vivo ("Jest did not exit").
declare global {
  function criarQueryClientDeTeste(config?: QueryClientConfig): QueryClient;
}

globalThis.criarQueryClientDeTeste = (config: QueryClientConfig = {}) => {
  const { queries, mutations } = config.defaultOptions ?? {};
  return new QueryClient({
    ...config,
    defaultOptions: {
      ...config.defaultOptions,
      queries: { retry: false, gcTime: Infinity, ...queries },
      mutations: { retry: false, gcTime: Infinity, ...mutations },
    },
  });
};
