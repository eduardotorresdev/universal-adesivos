/**
 * Cores do design system Universal Adesivos — portado 1:1 de `ua.css`.
 * Rampas primitivas + tokens semânticos (role-based).
 */

// ── Rampas primitivas ───────────────────────────────────────────────
export const orange = {
  50: '#FDEEE2',
  100: '#FBD9C0',
  200: '#F7BC91',
  300: '#F49E61',
  400: '#F28B40',
  500: '#F07C22', // marca
  600: '#D96A10',
  700: '#B5560C',
  800: '#8A4209',
  900: '#5E2D06',
} as const;

export const neutral = {
  0: '#FFFFFF',
  50: '#F5F5F5',
  100: '#F0F0F0',
  200: '#E8E8E8',
  300: '#E0E0E0',
  400: '#CFCFCF',
  500: '#AAAAAA',
  600: '#888888',
  700: '#5C5C5E',
  800: '#2B2B2F',
  900: '#1C1C1E',
  950: '#161618',
  1000: '#111111',
} as const;

export const green = {
  50: '#E7F5EC',
  100: '#C6E9D2',
  200: '#95D5AD',
  300: '#5FBE83',
  400: '#38AE63',
  500: '#23A24D',
  600: '#1C843F',
  700: '#166831',
} as const;

export const red = {
  50: '#FFECEB',
  100: '#FFD3D0',
  200: '#FFAAA4',
  300: '#FF7E76',
  400: '#FF564B',
  500: '#FF3B30',
  600: '#E01F13',
  700: '#B2170E',
} as const;

export const amber = {
  50: '#FFF6E2',
  100: '#FCE7B4',
  200: '#F8D277',
  300: '#F2BB3C',
  400: '#EAA413',
  500: '#D78F00',
  600: '#A96E00',
  700: '#7E5200',
} as const;

export const blue = {
  50: '#EAF2FF',
  100: '#CFE0FF',
  200: '#A1C5FF',
  300: '#6BA0FB',
  400: '#3D82F5',
  500: '#1E6BF0',
  600: '#1556C7',
  700: '#11418F',
} as const;

// ── Tokens semânticos ───────────────────────────────────────────────
export const colors = {
  // Primary (ação da marca)
  primarySubtle: orange[50],
  primarySoft: orange[100],
  primary: orange[500],
  primaryStrong: orange[600],
  primaryStronger: orange[700],
  onPrimary: '#FFFFFF',

  // Secondary / scope (acento escuro, barra de categoria, headers internos)
  secondarySubtle: neutral[100],
  secondary: neutral[900],
  secondaryStrong: neutral[1000],
  onSecondary: '#FFFFFF',

  // Success (positivo / brinde / entregue)
  successSubtle: green[50],
  success: green[500],
  successStrong: green[600],
  onSuccess: '#FFFFFF',

  // Danger (destrutivo / erro / badge)
  dangerSubtle: red[50],
  danger: red[500],
  dangerStrong: red[600],
  onDanger: '#FFFFFF',

  // Warning (atenção / pendente)
  warningSubtle: amber[50],
  warning: amber[500],
  warningStrong: amber[700],
  onWarning: '#FFFFFF',

  // Info (informativo / em andamento)
  infoSubtle: blue[50],
  info: blue[500],
  infoStrong: blue[600],
  onInfo: '#FFFFFF',

  // Premium (exclusividade — dourado saturado, distinto do warning âmbar[500]).
  // `premium` (amber[600]) é o acento decorativo (moldura do card); `premiumStrong`
  // (amber[700]) é o tom sobre o qual texto/ícone branco (`onPremium`) fica — o
  // badge Exclusivo usa o Strong para garantir contraste (6.79:1, WCAG AA texto
  // pequeno). Branco sobre amber[600] fica só 4.27:1, então não recebe texto.
  premiumSubtle: amber[50],
  premium: amber[600],
  premiumStrong: amber[700],
  onPremium: '#FFFFFF',

  // Background (camadas do canvas)
  bg: neutral[50],
  bgSubtle: neutral[100],
  bgInverse: neutral[950],

  // Surface (containers elevados sobre o background)
  surface: neutral[0],
  surfaceSunken: neutral[50],
  surfaceMuted: neutral[100],
  surfaceInverse: neutral[950],
  surfaceInverseMuted: neutral[800],

  // Foreground (conteúdo: texto/ícone sobre surface)
  fg: neutral[1000],
  fgMuted: neutral[600],
  fgSubtle: neutral[500],
  fgOnInverse: '#FFFFFF',

  // Border
  borderStrong: neutral[400],
  border: neutral[300],
  borderSubtle: neutral[200],
  separator: neutral[100],

  // Auxiliares
  skeleton: neutral[200],
  scrim: 'rgba(20,18,16,0.45)',
} as const;

export type ColorToken = keyof typeof colors;
