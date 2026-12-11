# Plano de testes E2E — Admin de Brindes (`/admin`)

Casos end-to-end para a área de Brindes (compre-e-ganhe) do CMS. Rodam contra o
stack de dev real (`yarn test:e2e` → build + Playwright na porta de `api/.env`),
autenticando com `admin@local.test` / `password` e usando produtos/categorias do
seed baseline. Cada caso que cria dados remove ao final.

## Automatizados (`admin-brindes.spec.ts`)

| # | Caso | Verifica |
|---|------|----------|
| 1 | Cria brinde por valor total, alterna ativo e reabre a edição | Fluxo completo: cadastro guiado (card de condição default, nome, valor mínimo, `ProdutoAutocomplete` do brinde), criação, resumo `Carrinho ≥ R$ 250,00` na listagem, toggle ativo inline (PUT sem reload), edição repovoada (nome, valor e chip do produto) |
| 2 | Edição de brinde por categoria pré-seleciona a categoria salva | Regressão do `<select>` async não-controlado: com categorias chegando por fetch depois do `reset()`, o select ainda reflete a categoria salva |
| 3 | Listagem ajusta a prioridade pelo stepper e persiste via PUT | Stepper ↑/↓ (sem input livre) dispara PUT; valor persiste no backend; tabela recarrega ordenada por prioridade desc |
| 4 | Cadastro valida condição obrigatória e alterna variações de condição | Submit sem condição mostra erro do yup; trocar tipo (Valor do carrinho/Valor por categoria/Produto gatilho) troca o campo alvo (valor → valor+select → autocomplete+quantidade) |
| 5 | O campo de limite acompanha o público escolhido | Público `ambos` mostra "Limite total"; trocar para `logado` troca para "Limite por cliente" (adaptação Q2/ADR §6) |

## Propostos (cobertura adicional — ainda não automatizados)

- **Delete** pela listagem some com a linha (o soft-delete some do `index`).
- **Brinde = produto gatilho**: cadastro `produto_gatilho` cujo brinde é o mesmo
  produto do gatilho é aceito (linha aditiva, ADR §8).
- **Validade**: preencher a data e conferir que o brinde deixa de valer após ela
  (depende do motor de derive, coberto no backend #88).
- **Permissões**: usuário sem `view brindes` não vê o item na navbar; sem
  `create` não vê "Novo brinde".
- **Prioridade no piso**: stepper `↓` desabilitado quando prioridade = 0.

## Notas de manutenção

- Seletores estáveis usados pelos specs: `.produto-autocomplete__input`,
  `.produto-autocomplete__lista`, `.produto-autocomplete__chip-nome`,
  `.brindes__prioridade-valor`, `.brindes__prioridade` (botões por `aria-label`),
  `.table__row`, `.switch`.
- A listagem não expõe o id na UI; os specs resolvem a linha pelo `href` do link
  de edição (`a[href$="/brindes/cadastro/{id}"]`) para evitar colisão de nome.
- Campos do form são alcançados por `getByLabel` (Nome do brinde, Valor mínimo
  (R$), Quantidade gatilho, Limite total, Limite por cliente); público e
  categoria por `select[name="…"]`.
