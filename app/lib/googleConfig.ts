/**
 * Client ids OAuth do Google (projeto GCP `universal-adesivos`). São públicos — vão
 * dentro do app de qualquer jeito. O `webClientId` é o `aud` do ID token nas duas
 * plataformas e precisa bater com `GOOGLE_CLIENT_IDS` da API (ADR 0005).
 */
export const GOOGLE_WEB_CLIENT_ID =
  process.env.EXPO_PUBLIC_GOOGLE_WEB_CLIENT_ID ?? '985900862530-p76ln9uvrdecnkljk26ma8tdm5ifsh1n.apps.googleusercontent.com';

export const GOOGLE_IOS_CLIENT_ID =
  process.env.EXPO_PUBLIC_GOOGLE_IOS_CLIENT_ID ?? '985900862530-0dlahko32aglb06a1oefgeigo0eng35n.apps.googleusercontent.com';
