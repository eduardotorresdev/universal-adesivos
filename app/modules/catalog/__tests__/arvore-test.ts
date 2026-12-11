import { caminhoDe, escolherMarca, escolherModelo, listagemDe, semMarcaEModelo } from '@/modules/catalog/logic/arvore';
import type { ArvoreTipo } from '@/types/catalog';

const arvore: ArvoreTipo[] = [
  {
    id: 67, slug: 'protetores', title: 'Protetores', produtos: 7,
    marcas: [
      { id: 1, slug: 'honda', title: 'Honda', produtos: 7, modelos: [
        { id: 51, slug: 'biz', title: 'Biz', produtos: 5 },
        { id: 61, slug: 'pop', title: 'Pop', produtos: 2 },
      ] },
    ],
  },
  { id: 68, slug: 'kit-tank', title: 'Kit tank', produtos: 9, marcas: [] },
];

describe('navegação pela árvore', () => {
  it('resolve o caminho Tipo › Marca › Modelo pelos slugs do filtro', () => {
    const c = caminhoDe({ tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['biz'] }, arvore);
    expect([c.tipo?.id, c.marca?.id, c.modelo?.id]).toEqual([67, 1, 51]);
  });

  it('marca de outro tipo ou seleção múltipla não resolve', () => {
    expect(caminhoDe({ tipo_produto: ['kit-tank'], marca_moto: ['honda'] }, arvore).marca).toBeUndefined();
    expect(caminhoDe({ tipo_produto: ['protetores', 'kit-tank'] }, arvore).tipo).toBeUndefined();
  });

  it('listagem por nó: o mais fundo do caminho, com tipo_id quando é marca/modelo', () => {
    expect(listagemDe({ tipo_produto: ['protetores'] }, arvore)).toEqual({ kind: 'no', id: 67 });
    expect(listagemDe({ tipo_produto: ['protetores'], marca_moto: ['honda'] }, arvore)).toEqual({ kind: 'no', id: 1, tipoId: 67 });
    expect(listagemDe({ tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['pop'] }, arvore)).toEqual({ kind: 'no', id: 61, tipoId: 67 });
  });

  it('cai nos filtros legados: sem árvore, sem tipo, com filtro plano, ordenação por lançamentos ou caminho inválido', () => {
    expect(listagemDe({ tipo_produto: ['protetores'] }, null)).toEqual({ kind: 'filtros' });
    expect(listagemDe({}, arvore)).toEqual({ kind: 'filtros' });
    expect(listagemDe({ tipo_produto: ['protetores'], cilindrada: ['125'] }, arvore)).toEqual({ kind: 'filtros' });
    expect(listagemDe({ tipo_produto: ['protetores'] }, arvore, { lancamentos: true })).toEqual({ kind: 'filtros' });
    expect(listagemDe({ tipo_produto: ['protetores'], marca_moto: ['yamaha'] }, arvore)).toEqual({ kind: 'filtros' });
  });

  it('trocar de marca zera o modelo; limpar a marca limpa os dois; os planos ficam', () => {
    const f = { tipo_produto: ['protetores'], marca_moto: ['honda'], modelo_moto: ['biz'], cilindrada: ['125'] };
    expect(escolherMarca(f, 'yamaha')).toEqual({ tipo_produto: ['protetores'], cilindrada: ['125'], marca_moto: ['yamaha'] });
    expect(escolherMarca(f, null)).toEqual({ tipo_produto: ['protetores'], cilindrada: ['125'] });
    expect(escolherModelo(f, 'pop').modelo_moto).toEqual(['pop']);
    expect(semMarcaEModelo(f)).toEqual({ tipo_produto: ['protetores'], cilindrada: ['125'] });
  });
});
