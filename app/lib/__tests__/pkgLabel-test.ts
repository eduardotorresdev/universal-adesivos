import { pkgLabel } from '@/lib/pkgLabel';

describe('pkgLabel', () => {
  it('sobe só a primeira letra do template da API', () => {
    expect(pkgLabel('unidade')).toBe('Unidade');
    expect(pkgLabel('cartela com 40 unidades')).toBe('Cartela com 40 unidades');
  });

  it('normaliza espaços e tolera vazio', () => {
    expect(pkgLabel('  embalagem  com 10 pares ')).toBe('Embalagem com 10 pares');
    expect(pkgLabel('')).toBe('');
  });
});
