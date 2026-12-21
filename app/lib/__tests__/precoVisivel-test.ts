import { getPrecoVisivel, lerHeaderPreco, onPrecoVisivelChange, setPrecoVisivel } from '../precoVisivel';

describe('precoVisivel', () => {
  beforeEach(() => setPrecoVisivel(true));

  it('segue o header X-Preco-Visivel e ignora resposta sem ele (servidor antigo)', () => {
    lerHeaderPreco({ 'x-preco-visivel': '0' });
    expect(getPrecoVisivel()).toBe(false);
    lerHeaderPreco({});
    expect(getPrecoVisivel()).toBe(false);
    lerHeaderPreco({ 'x-preco-visivel': '1' });
    expect(getPrecoVisivel()).toBe(true);
  });

  it('avisa só quando muda', () => {
    const ouvinte = jest.fn();
    const sair = onPrecoVisivelChange(ouvinte);
    lerHeaderPreco({ 'x-preco-visivel': '1' });
    lerHeaderPreco({ 'x-preco-visivel': '0' });
    lerHeaderPreco({ 'x-preco-visivel': '0' });
    sair();
    lerHeaderPreco({ 'x-preco-visivel': '1' });
    expect(ouvinte).toHaveBeenCalledTimes(1);
  });
});
