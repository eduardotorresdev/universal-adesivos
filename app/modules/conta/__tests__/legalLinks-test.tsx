import React from 'react';
import { fireEvent, render, waitFor } from '@testing-library/react-native';
import * as WebBrowser from 'expo-web-browser';

import { LEGAL_LINKS, legalUrl } from '@/modules/conta';
import { LegalLinks } from '@/modules/conta/components/LegalLinks';

jest.mock('expo-web-browser', () => ({
  openBrowserAsync: jest.fn(async () => ({ type: 'opened' })),
}));

describe('legalUrl', () => {
  it('monta a URL pública da página no site', () => {
    expect(legalUrl('privacidade', 'https://universaladesivos.com.br')).toBe(
      'https://universaladesivos.com.br/privacidade',
    );
    expect(legalUrl('termos', 'https://universaladesivos.com.br')).toBe('https://universaladesivos.com.br/termos');
  });

  it('não duplica a barra quando a base termina com /', () => {
    expect(legalUrl('termos', 'https://universaladesivos.com.br/')).toBe('https://universaladesivos.com.br/termos');
  });

  it('cobre política de privacidade e termos de uso', () => {
    expect(LEGAL_LINKS.map((l) => l.doc)).toEqual(['privacidade', 'termos']);
  });
});

describe('LegalLinks', () => {
  it('abre a política de privacidade no navegador in-app', async () => {
    const { getByText } = render(<LegalLinks />);

    fireEvent.press(getByText('Política de privacidade'));

    await waitFor(() => expect(WebBrowser.openBrowserAsync).toHaveBeenCalledWith(legalUrl('privacidade')));
  });

  it('abre os termos de uso no navegador in-app', async () => {
    const { getByText } = render(<LegalLinks />);

    fireEvent.press(getByText('Termos de uso'));

    await waitFor(() => expect(WebBrowser.openBrowserAsync).toHaveBeenCalledWith(legalUrl('termos')));
  });
});
