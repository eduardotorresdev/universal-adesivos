/** Seção "Legal" de Minha conta: Política de privacidade e Termos de uso no navegador in-app. */
import React from 'react';
import { Alert } from 'react-native';
import * as WebBrowser from 'expo-web-browser';
import { colors } from '@/theme';
import { AcctSection, ChannelRow, hapticLight } from '@/components/ui';
import { LEGAL_LINKS, LegalLink, legalUrl } from '../logic/legalLinks';

async function abrir(link: LegalLink) {
  const url = legalUrl(link.doc);
  hapticLight();
  try {
    await WebBrowser.openBrowserAsync(url);
  } catch {
    Alert.alert('Não foi possível abrir', `Acesse ${url} no navegador.`);
  }
}

export function LegalLinks() {
  return (
    <AcctSection title="Legal">
      {LEGAL_LINKS.map((link, i) => (
        <ChannelRow
          key={link.doc}
          icon={link.icon}
          tileBg={colors.surfaceMuted}
          tileColor={colors.fg}
          label={link.label}
          value={link.descricao}
          onPress={() => abrir(link)}
          last={i === LEGAL_LINKS.length - 1}
        />
      ))}
    </AcctSection>
  );
}
