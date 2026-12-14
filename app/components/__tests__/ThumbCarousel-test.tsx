import React from 'react';
import { ScrollView } from 'react-native';
import { render, fireEvent } from '@testing-library/react-native';
import { ThumbCarousel } from '@/components/ui/ThumbCarousel';

// Geometria padrão do carrossel (defaults do componente).
const SIZE = 68;
const GAP = 10;
const PAD = 24;
const STRIDE = SIZE + GAP;
const SEIS = Array.from({ length: 6 }, (_, i) => ({ uri: `https://example.com/${i}.jpg` }));

describe('ThumbCarousel — auto-scroll', () => {
  let scrollTo: jest.SpyInstance;

  beforeEach(() => {
    scrollTo = jest.spyOn(ScrollView.prototype, 'scrollTo').mockImplementation(() => {});
  });
  afterEach(() => scrollTo.mockRestore());

  /** Renderiza e informa a largura da viewport via onLayout. */
  function setup(width = 300) {
    const utils = render(<ThumbCarousel sources={SEIS} active={0} padLeft={PAD} padRight={PAD} />);
    fireEvent(utils.getByTestId('thumb-carousel'), 'layout', {
      nativeEvent: { layout: { width, x: 0, y: 0, height: SIZE } },
    });
    return utils;
  }

  it('rola para trazer à vista uma thumb fora da viewport (à direita)', () => {
    const { rerender } = setup(300);
    scrollTo.mockClear();

    rerender(<ThumbCarousel sources={SEIS} active={5} padLeft={PAD} padRight={PAD} />);

    // item 5: start=24+5*78=414, end=482; viewport 0..300 → encosta na direita
    // com respiro EDGE=gap: x = end + EDGE - viewport = 482 + 10 - 300 = 192.
    const expectedX = PAD + 5 * STRIDE + SIZE + GAP - 300;
    expect(scrollTo).toHaveBeenCalledWith({ x: expectedX, animated: true });
  });

  it('não rola quando a thumb ativa já está visível', () => {
    const { rerender } = setup(300);
    scrollTo.mockClear();

    // item 1: start=102, end=170 — totalmente dentro de 0..300.
    rerender(<ThumbCarousel sources={SEIS} active={1} padLeft={PAD} padRight={PAD} />);

    expect(scrollTo).not.toHaveBeenCalled();
  });

  it('não rola antes de conhecer a largura da viewport (sem onLayout)', () => {
    const { rerender } = render(<ThumbCarousel sources={SEIS} active={0} padLeft={PAD} padRight={PAD} />);
    scrollTo.mockClear();

    rerender(<ThumbCarousel sources={SEIS} active={5} padLeft={PAD} padRight={PAD} />);

    expect(scrollTo).not.toHaveBeenCalled();
  });
});

describe('ThumbCarousel — galeria real (sources)', () => {
  it('renderiza uma thumb por foto e despacha o índice tocado', () => {
    const onSelect = jest.fn();
    const sources = [{ uri: 'a.png' }, { uri: 'b.png' }, { uri: 'c.png' }];
    const { getByTestId, queryByTestId } = render(
      <ThumbCarousel sources={sources} active={0} onSelect={onSelect} />,
    );

    // Uma thumb por foto — não os 6 do modo legado (índice 5 não existe).
    expect(getByTestId('thumb-0')).toBeTruthy();
    expect(getByTestId('thumb-2')).toBeTruthy();
    expect(queryByTestId('thumb-3')).toBeNull();
    expect(queryByTestId('thumb-5')).toBeNull();

    fireEvent.press(getByTestId('thumb-2'));
    expect(onSelect).toHaveBeenCalledWith(2);
  });
});
