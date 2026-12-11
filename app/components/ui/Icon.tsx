/**
 * Ícone Lucide (line) renderizado via react-native-svg a partir do mapa
 * `iconPaths`. Equivale ao componente <Icon> do handoff (ui.jsx):
 * viewBox 0 0 24 24, fill none, stroke currentColor, linecap/linejoin round.
 */
import React, { useMemo } from 'react';
import { SvgXml } from 'react-native-svg';
import { iconPaths, IconName } from './icons';

export type IconProps = {
  name: IconName;
  size?: number;
  stroke?: number;
  color?: string;
  /** Preenche o ícone (ícones como heart/zap quando ativos). */
  fill?: string;
};

export function Icon({ name, size = 24, stroke = 2, color = '#000', fill = 'none' }: IconProps) {
  const xml = useMemo(() => {
    const inner = iconPaths[name];
    return `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="0 0 24 24" fill="${fill}" stroke="${color}" stroke-width="${stroke}" stroke-linecap="round" stroke-linejoin="round">${inner}</svg>`;
  }, [name, size, stroke, color, fill]);

  // `color` resolve eventuais fill="currentColor" internos (ex.: tag).
  return <SvgXml xml={xml} width={size} height={size} color={color} />;
}

export default Icon;
