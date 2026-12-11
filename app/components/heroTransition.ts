/**
 * Transição "hero" (shared-element) entre a imagem de um card de produto e a
 * Lightbox. Encapsula os shared values compartilhados e os estilos animados do
 * card, evitando manipular shared values soltos espalhados pelos componentes.
 *
 * - `useHeroTransition()` cria o controlador (usar uma vez, na tela que tem a
 *   grade de cards + a Lightbox) e passa para ambos.
 * - `useHeroCardStyle(hero, id)` devolve os estilos animados da imagem e das
 *   pills de um card; quando `hero.cardId === id`, eles seguem as opacidades
 *   controladas pela Lightbox durante o morph.
 *
 * A Lightbox escreve nesses shared values **na UI thread** (via `runOnUI`), nunca
 * durante o render — por isso não há "Writing to value during component render".
 */
import { useMemo } from 'react';
import { useSharedValue, useAnimatedStyle, SharedValue } from 'react-native-reanimated';

export type ImageRect = { x: number; y: number; width: number; height: number };

export interface HeroController {
  /** id do card atualmente em transição (`null` = nenhum). */
  cardId: SharedValue<number | null>;
  /** opacity da imagem do card de origem (0 enquanto a Lightbox a "assume"). */
  cardImg: SharedValue<number>;
  /** opacity das pills (badge/favorito) do card de origem. */
  cardPills: SharedValue<number>;
}

export function useHeroTransition(): HeroController {
  const cardId = useSharedValue<number | null>(null);
  const cardImg = useSharedValue(1);
  const cardPills = useSharedValue(1);
  // Estável: shared values não trocam de identidade entre renders.
  return useMemo(() => ({ cardId, cardImg, cardPills }), [cardId, cardImg, cardPills]);
}

/** Estilos animados da imagem e das pills de um card participante da transição. */
export function useHeroCardStyle(hero: HeroController | undefined, productId: number) {
  const has = !!hero;
  const imageStyle = useAnimatedStyle(() =>
    has && hero!.cardId.value === productId ? { opacity: hero!.cardImg.value } : { opacity: 1 },
  );
  const pillsStyle = useAnimatedStyle(() =>
    has && hero!.cardId.value === productId ? { opacity: hero!.cardPills.value } : { opacity: 1 },
  );
  return { imageStyle, pillsStyle };
}
