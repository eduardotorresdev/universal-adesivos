# Plano de testes E2E — Admin de Recomendações (`/admin`)

Casos end-to-end para a área de Recomendações (sugestão de compra) do CMS.
Rodam contra o stack de dev real (`yarn test:e2e` → build + Playwright na porta
de `api/.env`), autenticando com `admin@local.test` / `password` e usando
produtos/categorias do seed baseline. Cada caso que cria dados remove ao final.

## Automatizados (`admin-recomendacoes.spec.ts`)

| # | Caso | Verifica |
|---|------|----------|
| 1 | Cria regra pela busca inline, alterna ativo e vê métricas | Fluxo completo: cadastro guiado com `ProdutoAutocomplete` (gatilho + recomendado), prévia da regra, criação, toggle ativo inline na listagem (PUT sem reload), cabeçalho de identidade no detalhe (`gatilho → produto · status`), estado vazio de métricas, aba Dados repovoada na edição |
| 2 | Edição de regra por categoria pré-seleciona a categoria salva | Regressão do bug de `<select>` não-controlado: com categorias chegando por fetch async após o `reset()`, o select ainda reflete a categoria salva |
| 3 | Listagem ajusta a prioridade pelo stepper e persiste via PUT | Stepper ↑/↓ (sem input livre) dispara PUT; valor persiste no backend; tabela recarrega ordenada por prioridade desc |
| 4 | Cadastro valida gatilho obrigatório e alterna variações de gatilho | Submit sem gatilho mostra erro; trocar tipo (Produto/Categoria/Global) troca o campo alvo (autocomplete → select → nota) |

## Propostos (cobertura adicional — ainda não automatizados)

- **Presets de período** no dashboard e no detalhe (7/30/90/Tudo) refazem o
  fetch e atualizam funil, KPI headline e gráfico de tendência.
- **Estado vazio do dashboard** (sem eventos no período) mostra a chamada
  "Criar recomendação" em vez do funil.
- **Permissões**: usuário sem `view recomendacoes` não vê o card na home nem o
  item na navbar; sem `create` não vê "Nova recomendação".
- **Prioridade no piso**: stepper `↓` desabilitado quando prioridade = 0.
- **Autocomplete — exclusão mútua**: o produto já escolhido como gatilho não
  aparece na lista do recomendado (e vice-versa).
- **Tabela da série diária**: datas em DD/MM/AAAA e coluna Conv./Vista com
  travessão quando não houve vista no dia.
- **Regra global**: cadastro sem alvo cria regra `global` e o detalhe a
  identifica como "Global → produto".
- **Delete** pela listagem some com a linha e a métrica correspondente para de
  aparecer no dashboard.

## Notas de manutenção

- Seletores estáveis usados pelos specs: `.produto-autocomplete__input`,
  `.produto-autocomplete__lista`, `.produto-autocomplete__chip-nome`,
  `.recomendacoes__toggle`, `.recomendacoes__prioridade-valor`,
  `.recomendacoes__prioridade` (botões por `aria-label`), `.recomendacoes__preview`,
  `.recomendacoes__detalhe-regra`, `.recomendacoes__tab--active`.
- A listagem não expõe o id na UI; os specs resolvem a linha pelo `href` do link
  de edição (`a[href$="/recomendacoes/cadastro/{id}"]`) para evitar colisão de
  título de produto.
