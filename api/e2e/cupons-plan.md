# Plano de testes E2E — Admin de Cupons (`/admin`)

Casos end-to-end para a área de Cupons (promoções/desconto) do CMS. Rodam
contra o stack de dev real (`yarn test:e2e` → build + Playwright na porta de
`api/.env`), autenticando com `admin@local.test` / `password`. Cada caso que
cria dados remove ao final (soft-delete via UI ou via API de fallback).

## Automatizados (`admin-cupons.spec.ts`)

| # | Caso | Verifica |
|---|------|----------|
| 1 | Admin cria cupom percent, alterna ativo/inativo, edita e remove via UI | CRUD completo: criação, toggle inline na listagem (PUT sem reload), edição de `valor`, soft-delete com confirmação (SweetAlert) — linha some da listagem |
| 2 | Cadastro valida percent acima de 100 e código com caractere inválido no client | Validação client (yup) barra o submit sem chamar a API; mensagens de `valor` e `codigo` aparecem juntas |
| 3 | Erro de código duplicado da API cai no campo código | 422 de `codigo` único mapeado para o campo certo via `setError`, não em toast genérico |
| 4 | Tipo alterna o sufixo do valor (% ↔ R$) e a regra de validação junto | Trocar `tipo` via `<select>` atualiza o label do campo `valor` reativamente (regressão do wrapper de `onChange` do componente `Select`) e a regra de validação segue o novo tipo |
| 5 | Aba Métricas na edição mostra estado vazio para cupom recém-criado | `GET cupons/{id}/usos` com cupom sem resgates renderiza "Nenhum resgate ainda" e KPIs zerados |

## Propostos (cobertura adicional — ainda não automatizados)

- **Permissões**: admin sem `view cupons` não vê o item de nav nem acessa as
  rotas `/cupons/*` (gate via `PermissionRoute`).
- **Aba Métricas populada**: resgates reais (via checkout com cupom) aparecem
  na tabela com cliente/convidado, contato, pedido e desconto — hoje coberto
  só no nível de feature test (`CuponsMetricasTest`), não em E2E, porque
  popular exige um checkout completo.
- **Limites (`usos_por_cliente`/`usos_totais`)**: placeholder "Ilimitado" some
  quando o cupom tem um limite salvo e volta a aparecer quando o campo é
  limpo.
- **Validade**: cupom expirado não é aceito no checkout (comportamento já
  coberto em `CupomCarrinhoCheckoutTest`, não em E2E).

## Notas de manutenção

- Seletores estáveis usados pelos specs: `.cupons__toggle`, `.cupons__tab`,
  `.cupons__tab--active`, `.cupons__kpi-valor`, `#valor` (campo de valor, para
  evitar colisão com `getByLabel(/Valor/)`, que também casa com "Valor mínimo
  do carrinho").
- O componente `Select` compartilhado sobrescreve o `onChange` do
  `register()` do react-hook-form — para reatividade (`watch`), é preciso
  passar `value` controlado + `onChange` manual chamando `setValue` (mesmo
  padrão usado por `RecomendacoesDadosTab` para `gatilho_categoria_id`).
- `valor`/`valor_minimo` chegam da API como string do cast decimal do model
  (ex. `"10.00"`) — o payload de toggle/edição precisa convertê-los para
  `number` antes de reenviar, senão a regra `integer` do `CupomRequest` para
  cupom percent rejeita o `.00` (bug encontrado e corrigido durante o #83).
