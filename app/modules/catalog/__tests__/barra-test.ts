import { contarFiltrosDoDrawer, escolherNaBarra, semBarra } from '@/modules/catalog/logic/barra';

describe('barra Marca › Modelo › Ano', () => {
  const f = { tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['biz'], cilindrada: ['125'], ano: ['ate-2017'], cor: ['preto'] };

  it('trocar a marca limpa modelo, cilindrada e ano; cor e tipo ficam', () => {
    expect(escolherNaBarra(f, 'marca_moto', 'yamaha')).toEqual({ tipo_produto: ['protetores'], cor: ['preto'], marca_moto: ['yamaha'] });
  });

  it('trocar o modelo limpa cilindrada e ano; "Todos" (null) tira o nível', () => {
    expect(escolherNaBarra(f, 'modelo_moto', 'pop')).toEqual({ tipo_produto: ['protetores'], marca_moto: ['honda'], cor: ['preto'], modelo_moto: ['pop'] });
    expect(escolherNaBarra(f, 'ano', null)).toEqual({ tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['biz'], cilindrada: ['125'], cor: ['preto'] });
  });

  it('trocar de tipo zera a barra; o badge do Filtros não conta marca, modelo nem ano', () => {
    expect(semBarra(f)).toEqual({ tipo_produto: ['protetores'], cor: ['preto'] });
    expect(contarFiltrosDoDrawer(f)).toBe(2); // cilindrada e cor (o tipo único está na barra de categorias)
    expect(contarFiltrosDoDrawer({ tipo_produto: ['protetores', 'kits'] })).toBe(2); // vários tipos vêm do drawer
  });
});
