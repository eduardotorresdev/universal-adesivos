import {
  countSelected,
  dependsOnMap,
  pruneCascade,
  toggleOpcao,
  visibleSections,
} from '@/modules/catalog/logic/filtros';
import type { FiltroCatalogo } from '@/types/catalog';

const def = (slug: string, dependsOn: string | null = null): FiltroCatalogo => ({
  id: 0,
  slug,
  label: slug,
  tipo: 'moto',
  parent_slug: dependsOn,
  depends_on: dependsOn,
  render_type: 'default',
  options: [],
  groups: [],
});

const defs = [
  def('marca_moto'),
  def('modelo_moto', 'marca_moto'),
  def('cilindrada', 'modelo_moto'),
  def('ano', 'cilindrada'),
  def('cor'),
];
const depMap = dependsOnMap(defs);

describe('cascata depends_on', () => {
  it('esconde dependentes até o pai ter seleção', () => {
    const visible = visibleSections(defs, {}).map((f) => f.slug);
    expect(visible).toEqual(['marca_moto', 'cor']);
  });

  it('revela só o filho imediato quando o pai é selecionado', () => {
    const visible = visibleSections(defs, { marca_moto: ['honda'] }).map((f) => f.slug);
    expect(visible).toContain('modelo_moto');
    expect(visible).not.toContain('cilindrada');
  });

  it('limpar o pai limpa os descendentes (mas não filtros independentes)', () => {
    const draft = {
      marca_moto: ['honda'],
      modelo_moto: ['biz'],
      cilindrada: ['125'],
      ano: ['2018-2022'],
      cor: ['vermelho'],
    };
    const pruned = pruneCascade({ ...draft, marca_moto: [] }, depMap);
    expect(pruned.modelo_moto).toBeUndefined();
    expect(pruned.cilindrada).toBeUndefined();
    expect(pruned.ano).toBeUndefined();
    expect(pruned.cor).toEqual(['vermelho']);
  });
});

describe('toggleOpcao / countSelected', () => {
  it('liga/desliga opções (OR dentro do filtro) e remove vazios', () => {
    let draft = toggleOpcao({}, 'cor', 'vermelho');
    expect(draft.cor).toEqual(['vermelho']);
    draft = toggleOpcao(draft, 'cor', 'azul');
    expect(draft.cor).toEqual(['vermelho', 'azul']);
    draft = toggleOpcao(draft, 'cor', 'vermelho');
    expect(draft.cor).toEqual(['azul']);
    draft = toggleOpcao(draft, 'cor', 'azul');
    expect(draft.cor).toBeUndefined();
  });

  it('conta o total de opções selecionadas', () => {
    expect(countSelected({ cor: ['a', 'b'], tipo_produto: ['x'] })).toBe(3);
  });
});
