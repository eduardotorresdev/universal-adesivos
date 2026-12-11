import AsyncStorage from '@react-native-async-storage/async-storage';

import { readOnboarding } from '@/lib/onboardingStorage';
import { concluirOnboarding, needsOnboarding } from '@/modules/onboarding';
import { enviarPreferencias } from '@/modules/onboarding/services/preferencias';

jest.mock('@/lib/deviceId', () => ({ getDeviceId: jest.fn(async () => 'device-test') }));
jest.mock('@/modules/onboarding/services/preferencias', () => ({
  enviarPreferencias: jest.fn(async () => undefined),
}));

const prefs = { interesses: ['capas'], optinWhatsapp: true };

beforeEach(async () => {
  await AsyncStorage.clear();
  jest.mocked(enviarPreferencias).mockClear();
});

describe('needsOnboarding', () => {
  it('aparelho novo precisa; aparelho concluído não', () => {
    expect(needsOnboarding({ concluidos: [], preferencias: null }, null)).toBe(true);
    expect(needsOnboarding({ concluidos: ['device'], preferencias: null }, null)).toBe(false);
  });

  it('conta nova precisa mesmo com o aparelho já onboardado', () => {
    expect(needsOnboarding({ concluidos: ['device'], preferencias: null }, 7)).toBe(true);
    expect(needsOnboarding({ concluidos: ['device', 'cliente:7'], preferencias: null }, 7)).toBe(false);
  });
});

describe('concluirOnboarding', () => {
  it('convidado: grava local e envia as preferências com o dispositivo_id', async () => {
    await concluirOnboarding(null, prefs);
    const state = await readOnboarding();
    expect(state.concluidos).toEqual(['device']);
    expect(state.preferencias?.optinWhatsapp).toBe(true);
    expect(state.pendente).toBeUndefined();
    expect(enviarPreferencias).toHaveBeenCalledWith(
      expect.objectContaining({
        dispositivo_id: 'device-test',
        interesses: ['capas'],
        optin_whatsapp: true,
        origem: 'onboarding',
      }),
    );
  });

  it('logado: conclui a identidade do Cliente', async () => {
    await concluirOnboarding(7, { ...prefs, optinWhatsapp: false });
    expect(enviarPreferencias).toHaveBeenCalledWith(expect.objectContaining({ optin_whatsapp: false }));
    expect((await readOnboarding()).concluidos).toContain('cliente:7');
  });

  it('falha da API não prende o usuário e deixa o payload pendente', async () => {
    jest.mocked(enviarPreferencias).mockRejectedValueOnce(new Error('rede'));
    await expect(concluirOnboarding(9, prefs)).resolves.toBeUndefined();
    const state = await readOnboarding();
    expect(state.concluidos).toContain('cliente:9');
    expect(state.pendente).toEqual(expect.objectContaining({ interesses: ['capas'] }));
  });
});
